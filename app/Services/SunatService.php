<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Enums\SunatStatus;
use App\Models\Company as CompanyModel;
use App\Models\Sale;
use App\Support\AmountInWords;
use DateTime;
use DOMDocument;
use Greenter\Model\Client\Client;
use Greenter\Model\Company\Address;
use Greenter\Model\Company\Company;
use Greenter\Model\Sale\Charge;
use Greenter\Model\Sale\FormaPagos\FormaPagoContado;
use Greenter\Model\Sale\Invoice;
use Greenter\Model\Sale\Legend;
use Greenter\Model\Sale\SaleDetail;
use Greenter\See;
use Greenter\Ws\Services\ConsultCdrService;
use Greenter\Ws\Services\SoapClient;
use Greenter\Ws\Services\SunatEndpoints;
use Greenter\Ws\Services\WsdlProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Emisión electrónica directa con Greenter: genera el XML UBL 2.1, lo firma,
 * lo envía al servicio de SUNAT y procesa el CDR.
 */
class SunatService
{
    public function send(Sale $sale): SunatStatus
    {
        $type = $sale->document_type;
        if (! $type->requiresSunat() || ! in_array($type, [DocumentType::Boleta, DocumentType::Factura], true)) {
            throw new RuntimeException('Este tipo de documento no se envía por este flujo.');
        }

        $sale->loadMissing('items.product', 'customer', 'branch.company');
        $company = $sale->branch->company;

        $see = $this->makeSee($company);
        $invoice = $this->buildInvoice($sale, $company);

        // Reserva el intento con la venta bloqueada: si otro proceso la anuló o ya la resolvió, no se envía.
        // Desde aquí, con send_attempts > 0, tampoco se puede anular hasta conocer el resultado.
        $attempt = DB::transaction(function () use ($sale) {
            $row = Sale::whereKey($sale->getKey())->lockForUpdate()->first();
            if (! $row || $row->status !== 'completed'
                || ! in_array($row->sunat_status, [SunatStatus::Pending, SunatStatus::Error], true)) {
                return null;
            }
            $row->increment('send_attempts');

            return $row->send_attempts;
        });
        if ($attempt === null) {
            return $sale->fresh()->sunat_status;
        }
        $sale->forceFill(['send_attempts' => $attempt])->syncOriginalAttribute('send_attempts');
        $mayHaveArrived = $this->mayHaveReachedSunat($sale, $attempt - 1);

        $result = $see->send($invoice);

        $xml = $see->getFactory()->getLastXml();
        $name = $this->fileName($company, $sale);
        $xmlPath = "sunat/xml/{$name}.xml";
        Storage::disk('local')->put($xmlPath, $xml);

        $changes = [
            'xml_path' => $xmlPath,
            'hash' => $this->extractHash($xml),
            'sent_at' => now(),
        ];

        if ($result->isSuccess()) {
            $cdr = $result->getCdrResponse();
            $cdrPath = "sunat/cdr/R-{$name}.zip";
            Storage::disk('local')->put($cdrPath, $result->getCdrZip());

            $code = (int) $cdr->getCode();
            // 0 = aceptado, 4000+ = aceptado con observaciones, 2000-3999 = rechazado
            $status = ($code === 0 || $code >= 4000) ? SunatStatus::Accepted : SunatStatus::Rejected;
            $changes += [
                'cdr_path' => $cdrPath,
                'sunat_code' => (string) $cdr->getCode(),
                'sunat_message' => Str::limit($cdr->getDescription(), 500, ''),
            ];
        } else {
            $error = $result->getError();
            $code = (int) $error->getCode();
            // 2000-3999: SUNAT rechazó el comprobante (no reintentar). Otro: error de conexión/servicio (reintentar).
            $status = ($code >= 2000 && $code < 4000) ? SunatStatus::Rejected : SunatStatus::Error;
            $changes += [
                'sunat_code' => (string) $error->getCode(),
                'sunat_message' => Str::limit((string) $error->getMessage(), 500, ''),
            ];

            // 1033: SUNAT ya tiene un comprobante con esta serie y número
            if ($code === 1033 && $mayHaveArrived) {
                $changes['sunat_message'] = 'SUNAT ya tiene este comprobante: un envío anterior llegó, pero se perdió la respuesta. Falta confirmar su estado.';
            } elseif ($code === 1033) {
                // Ningún envío nuestro pudo llegar: el número lo usó otro sistema. Reintentar no sirve.
                $status = SunatStatus::Rejected;
                $changes['sunat_message'] = 'El número ya fue usado en SUNAT por otro comprobante. Corrige la serie o el correlativo, anula esta venta y emítela de nuevo.';
            }
        }

        $sale->update($changes + ['sunat_status' => $status]);
        $sale->sunatLogs()->create([
            'action' => 'send',
            'code' => $changes['sunat_code'],
            'message' => $changes['sunat_message'],
            'success' => $status === SunatStatus::Accepted,
        ]);

        if ($code === 1033 && $status === SunatStatus::Error) {
            return $this->recover($sale) ?? $status;
        }

        return $status;
    }

    /**
     * ¿Algún envío anterior pudo llegar a SUNAT aunque no tengamos su respuesta?
     * Un código de 4 dígitos es una respuesta de SUNAT (no lo registró). Cualquier otro valor fue un corte de conexión;
     * y si hay menos registros que intentos, el proceso se interrumpió a mitad del envío.
     */
    public function mayHaveReachedSunat(Sale $sale, ?int $attempts = null): bool
    {
        $codes = $sale->sunatLogs()->where('action', 'send')->pluck('code');

        return $codes->count() < ($attempts ?? $sale->send_attempts)
            || $codes->contains(fn ($code) => ! preg_match('/^\d{4}$/', (string) $code));
    }

    /**
     * Consulta en SUNAT un comprobante cuya respuesta se perdió y actualiza la venta.
     * El servicio solo existe en producción y solo admite facturas y notas con serie F: para boletas devuelve null
     * y un administrador debe confirmar el estado a mano.
     */
    public function recover(Sale $sale): ?SunatStatus
    {
        if (! $this->mayHaveReachedSunat($sale)) {
            return null;
        }

        $company = $sale->branch->company;
        $found = $this->lookup($company, $sale->document_type->sunatCode(), $sale->series, (int) $sale->number);
        if ($found === null) {
            return null;
        }

        $changes = ['sunat_code' => $found['code'], 'sunat_message' => $found['message'], 'sunat_status' => $found['status']];
        if ($found['zip']) {
            $changes['cdr_path'] = "sunat/cdr/R-{$this->fileName($company, $sale)}.zip";
            Storage::disk('local')->put($changes['cdr_path'], $found['zip']);
        }

        $sale->update($changes);
        $sale->sunatLogs()->create([
            'action' => 'status',
            'code' => $found['code'],
            'message' => $found['message'],
            'success' => $found['status'] === SunatStatus::Accepted,
        ]);

        return $found['status'];
    }

    /**
     * Pregunta a SUNAT por un comprobante ya enviado. Solo producción y series F (facturas y sus notas).
     *
     * @return array{status:SunatStatus,code:string,message:string,zip:?string}|null null si no hay una respuesta definitiva
     */
    public function lookup(CompanyModel $company, string $docType, string $series, int $number): ?array
    {
        if ($company->sunat_env !== 'production' || ! str_starts_with($series, 'F')) {
            return null;
        }

        try {
            $service = $this->consultService($company);
            $result = $service->getStatusCdr($company->ruc, $docType, $series, $number);
            $cdr = $result->getCdrZip() ? $result->getCdrResponse() : null;

            if ($cdr) {
                $code = (int) $cdr->getCode();
                $status = match (true) {
                    $code === 0, $code >= 4000 => SunatStatus::Accepted,
                    $code >= 2000 => SunatStatus::Rejected,
                    default => null,
                };

                return $status === null ? null : [
                    'status' => $status, 'code' => (string) $cdr->getCode(),
                    'message' => Str::limit((string) $cdr->getDescription(), 500, ''), 'zip' => $result->getCdrZip(),
                ];
            }

            $result = $service->getStatus($company->ruc, $docType, $series, $number);
            $status = match ($result->getCode()) {
                '0001' => SunatStatus::Accepted,
                '0002' => SunatStatus::Rejected,
                default => null,
            };

            return $status === null ? null : [
                'status' => $status, 'code' => (string) $result->getCode(),
                'message' => Str::limit((string) $result->getMessage(), 450, '').' (consultado en SUNAT, sin CDR)', 'zip' => null,
            ];
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Cliente SOAP que comprueba la identidad del servidor de SUNAT: por esta conexión viaja la clave SOL. */
    private function soapClient(string $wsdl): SoapClient
    {
        return config('casamarket.sunat_verify_tls', true) ? SoapClient::createSecure($wsdl) : new SoapClient($wsdl);
    }

    protected function consultService(CompanyModel $company): ConsultCdrService
    {
        $client = $this->soapClient(WsdlProvider::getConsultPath());
        $client->setService(SunatEndpoints::FE_CONSULTA_CDR);
        $client->setCredentials($company->ruc.$company->sol_user, $company->sol_password);

        return (new ConsultCdrService())->setClient($client);
    }

    public function makeSee(CompanyModel $company): See
    {
        if (! $company->sol_user || ! $company->sol_password) {
            throw new RuntimeException('Faltan las credenciales SOL de la empresa.');
        }

        $see = new See($this->soapClient(WsdlProvider::getBillPath()));
        $see->setCertificate($this->pem($company));
        $see->setService($company->sunat_env === 'production' ? SunatEndpoints::FE_PRODUCCION : SunatEndpoints::FE_BETA);
        $see->setClaveSOL($company->ruc, $company->sol_user, $company->sol_password);

        return $see;
    }

    /** Acepta .pem (cert + clave) o .pfx/.p12 con contraseña. */
    private function pem(CompanyModel $company): string
    {
        if (! $company->certificate_path || ! Storage::disk('local')->exists($company->certificate_path)) {
            throw new RuntimeException('No se encontró el certificado digital de la empresa.');
        }

        $content = Storage::disk('local')->get($company->certificate_path);
        if (str_contains($content, 'BEGIN CERTIFICATE')) {
            return $content;
        }

        if (! openssl_pkcs12_read($content, $certs, (string) $company->certificate_password)) {
            throw new RuntimeException('No se pudo leer el certificado .pfx (contraseña incorrecta o formato no soportado).');
        }

        return $certs['cert'].$certs['pkey'];
    }

    private function buildInvoice(Sale $sale, CompanyModel $company): Invoice
    {
        $customer = $sale->customer;

        $client = (new Client())
            ->setTipoDoc($customer->doc_type)
            ->setNumDoc($customer->doc_number ?: '-')
            ->setRznSocial($customer->name);

        $emitter = $this->buildEmitter($company, $sale->branch->code);

        $igvRate = (float) $company->igv_rate;

        $details = $sale->items->map(function ($item) use ($igvRate) {
            $taxed = $item->igv_affectation === '10';

            // Descuento de la línea (código 00: afecta la base imponible del IGV). La base es el valor de venta antes del descuento.
            $discount = (float) $item->discount;
            $baseBefore = round((float) $item->taxable_base + $discount, 2);
            $charges = $discount > 0
                ? [(new Charge())->setCodTipo('00')->setMontoBase($baseBefore)->setFactor(round($discount / $baseBefore, 5))->setMonto($discount)]
                : [];

            $detail = (new SaleDetail())
                ->setCodProducto($item->product?->code ?? 'P'.$item->id)
                ->setUnidad($item->unit_code)
                ->setCantidad((float) $item->quantity)
                ->setDescripcion($item->description)
                ->setMtoValorUnitario((float) $item->unit_value)
                ->setMtoBaseIgv((float) $item->taxable_base)
                ->setPorcentajeIgv($taxed ? $igvRate : 0)
                ->setIgv((float) $item->igv)
                ->setTipAfeIgv($item->igv_affectation === '10' ? '10' : $item->igv_affectation)
                ->setTotalImpuestos((float) $item->igv)
                ->setMtoValorVenta((float) $item->taxable_base)
                ->setMtoPrecioUnitario((float) $item->unit_price);

            if ($charges) {
                $detail->setDescuentos($charges);
            }

            return $detail;
        })->all();

        $netValue = (float) $sale->taxable_amount + (float) $sale->exonerated_amount + (float) $sale->unaffected_amount;

        return (new Invoice())
            ->setUblVersion('2.1')
            ->setTipoOperacion('0101')
            ->setTipoDoc($sale->document_type->sunatCode())
            ->setSerie($sale->series)
            ->setCorrelativo((string) $sale->number)
            ->setFechaEmision(new DateTime($sale->issue_date->format('Y-m-d').' '.$sale->issue_time))
            ->setFormaPago(new FormaPagoContado())
            ->setTipoMoneda($sale->currency)
            ->setCompany($emitter)
            ->setClient($client)
            ->setMtoOperGravadas((float) $sale->taxable_amount)
            ->setMtoOperExoneradas((float) $sale->exonerated_amount)
            ->setMtoOperInafectas((float) $sale->unaffected_amount)
            ->setMtoIGV((float) $sale->igv_amount)
            ->setTotalImpuestos((float) $sale->igv_amount)
            ->setValorVenta($netValue)
            ->setSubTotal((float) $sale->total)
            ->setMtoImpVenta((float) $sale->total)
            ->setDetails($details)
            ->setLegends([
                (new Legend())->setCode('1000')->setValue(AmountInWords::soles((float) $sale->total)),
            ]);
    }

    public function buildEmitter(CompanyModel $company, string $branchCode): Company
    {
        $address = (new Address())
            ->setUbigueo($company->ubigeo)
            ->setDepartamento($company->department ?? '-')
            ->setProvincia($company->province ?? '-')
            ->setDistrito($company->district ?? '-')
            ->setUrbanizacion('-')
            ->setDireccion($company->address)
            ->setCodLocal($branchCode);

        return (new Company())
            ->setRuc($company->ruc)
            ->setRazonSocial($company->legal_name)
            ->setNombreComercial($company->trade_name ?: $company->legal_name)
            ->setAddress($address);
    }

    private function fileName(CompanyModel $company, Sale $sale): string
    {
        return sprintf('%s-%s-%s-%d', $company->ruc, $sale->document_type->sunatCode(), $sale->series, $sale->number);
    }

    public function extractHash(string $xml): ?string
    {
        $dom = new DOMDocument();
        if (! @$dom->loadXML($xml)) {
            return null;
        }

        return $dom->getElementsByTagName('DigestValue')->item(0)?->nodeValue;
    }
}