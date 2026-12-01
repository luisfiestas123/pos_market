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
use Greenter\Model\Sale\FormaPagos\FormaPagoContado;
use Greenter\Model\Sale\Invoice;
use Greenter\Model\Sale\Legend;
use Greenter\Model\Sale\SaleDetail;
use Greenter\See;
use Greenter\Ws\Services\SunatEndpoints;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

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

        $sale->increment('send_attempts');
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
                'sunat_message' => Str::limit($error->getMessage(), 500, ''),
            ];
        }

        $sale->update($changes + ['sunat_status' => $status]);
        $sale->sunatLogs()->create([
            'action' => 'send',
            'code' => $changes['sunat_code'],
            'message' => $changes['sunat_message'],
            'success' => $status === SunatStatus::Accepted,
        ]);

        return $status;
    }

    public function makeSee(CompanyModel $company): See
    {
        if (! $company->sol_user || ! $company->sol_password) {
            throw new RuntimeException('Faltan las credenciales SOL de la empresa.');
        }

        $see = new See();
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

            return (new SaleDetail())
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

    private function extractHash(string $xml): ?string
    {
        $dom = new DOMDocument();
        if (! @$dom->loadXML($xml)) {
            return null;
        }

        return $dom->getElementsByTagName('DigestValue')->item(0)?->nodeValue;
    }
}
