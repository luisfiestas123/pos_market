<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Enums\SunatStatus;
use App\Exceptions\SaleException;
use App\Jobs\ProcessSunatVoid;
use App\Models\Sale;
use App\Models\SunatVoidRequest;
use App\Models\User;
use DateTime;
use Greenter\Model\Company\Company;
use Greenter\Model\Summary\Summary;
use Greenter\Model\Summary\SummaryDetail;
use Greenter\Model\Voided\Voided;
use Greenter\Model\Voided\VoidedDetail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Anulación de comprobantes ya aceptados por SUNAT.
 * Es asíncrona: se envía, SUNAT devuelve un ticket y luego se consulta su estado.
 */
class SunatVoidService
{
    /** Plazo habitual (días calendario) para dar de baja; verifica la norma vigente. */
    private const MAX_DAYS = 7;

    public function __construct(private SunatService $sunat, private SaleService $sales) {}

    public function request(Sale $sale, User $user, string $reason): SunatVoidRequest
    {
        if ($sale->status !== 'completed') {
            throw new SaleException('La venta ya está anulada.');
        }
        if ($sale->sunat_status !== SunatStatus::Accepted
            || ! in_array($sale->document_type, [DocumentType::Boleta, DocumentType::Factura], true)) {
            throw new SaleException('Solo se pueden dar de baja facturas y boletas aceptadas por SUNAT.');
        }
        if ($sale->voidRequests()->whereIn('status', ['pending', 'sent', 'error'])->exists()) {
            throw new SaleException('Ya hay una anulación en proceso para este comprobante.');
        }
        if ($sale->creditNotes()->where('status', '!=', 'rejected')->exists()) {
            throw new SaleException('Este comprobante ya tiene una nota de crédito.');
        }
        if (abs($sale->issue_date->diffInDays(today())) > self::MAX_DAYS) {
            throw new SaleException('Pasó el plazo para dar de baja este comprobante; corresponde emitir una nota de crédito.');
        }

        $kind = $sale->document_type === DocumentType::Factura ? 'voided' : 'summary';

        $request = DB::transaction(function () use ($sale, $user, $reason, $kind) {
            $sendDate = today();
            $next = (int) SunatVoidRequest::where('kind', $kind)
                ->whereDate('send_date', $sendDate)->lockForUpdate()->max('correlative') + 1;

            return SunatVoidRequest::create([
                'sale_id' => $sale->id,
                'user_id' => $user->id,
                'kind' => $kind,
                'identifier' => sprintf('%s-%s-%d', $kind === 'voided' ? 'RA' : 'RC', $sendDate->format('Ymd'), $next),
                'send_date' => $sendDate,
                'correlative' => $next,
                'reason' => $reason,
            ]);
        });

        ProcessSunatVoid::dispatch($request->id);

        return $request;
    }

    /** Paso 1: envía el XML y guarda el ticket. */
    public function send(SunatVoidRequest $req): void
    {
        $sale = $req->sale->load('branch.company', 'customer');
        $company = $sale->branch->company;
        $see = $this->sunat->makeSee($company);
        $emitter = $this->sunat->buildEmitter($company, $sale->branch->code);

        $issued = new DateTime($sale->issue_date->format('Y-m-d'));
        $sent = new DateTime($req->send_date->format('Y-m-d'));

        if ($req->kind === 'voided') {
            $detail = (new VoidedDetail())
                ->setTipoDoc($sale->document_type->sunatCode())
                ->setSerie($sale->series)
                ->setCorrelativo((string) $sale->number)
                ->setDesMotivoBaja($req->reason);

            $document = (new Voided())
                ->setCorrelativo((string) $req->correlative)
                ->setFecGeneracion($issued)
                ->setFecComunicacion($sent)
                ->setCompany($emitter)
                ->setDetails([$detail]);
        } else {
            $document = $this->buildSummary($sale, $req, $emitter);
        }

        $req->increment('attempts');
        $result = $see->send($document);

        $xmlPath = "sunat/void/{$company->ruc}-{$req->identifier}.xml";
        Storage::disk('local')->put($xmlPath, $see->getFactory()->getLastXml());

        if ($result->isSuccess()) {
            $req->update(['status' => 'sent', 'ticket' => $result->getTicket(), 'xml_path' => $xmlPath, 'message' => null]);
            $this->log($sale, null, 'Anulación enviada, ticket '.$result->getTicket(), true);

            return;
        }

        $error = $result->getError();
        $code = (int) $error->getCode();
        $req->update([
            'status' => ($code >= 2000 && $code < 4000) ? 'rejected' : 'error',
            'xml_path' => $xmlPath,
            'code' => (string) $error->getCode(),
            'message' => Str::limit($error->getMessage(), 500, ''),
        ]);
        $this->log($sale, (string) $error->getCode(), $error->getMessage(), false);
    }

    /** Resumen diario que da de baja (estado 3) una boleta. Incluye la tasa del IGV por línea (regla SUNAT 2992). */
    public function buildSummary(Sale $sale, SunatVoidRequest $req, Company $emitter): Summary
    {
        $c = $sale->customer;
        $issued = new DateTime($sale->issue_date->format('Y-m-d'));
        $sent = new DateTime($req->send_date->format('Y-m-d'));

        $detail = (new SummaryDetail())
            ->setTipoDoc($sale->document_type->sunatCode())
            ->setSerieNro($sale->series.'-'.$sale->number)
            ->setEstado('3') // 1 = adicionar, 2 = modificar, 3 = anular
            ->setClienteTipo($c->doc_type)
            ->setClienteNro($c->doc_number ?: '-')
            ->setTotal((float) $sale->total)
            ->setMtoOperGravadas((float) $sale->taxable_amount)
            ->setMtoOperExoneradas((float) $sale->exonerated_amount)
            ->setMtoOperInafectas((float) $sale->unaffected_amount)
            ->setMtoIGV((float) $sale->igv_amount)
            ->setPorcentajeIgv((float) $sale->branch->company->igv_rate);

        return (new Summary())
            ->setFecGeneracion($issued)
            ->setFecResumen($sent)
            ->setCorrelativo((string) $req->correlative)
            ->setCompany($emitter)
            ->setDetails([$detail]);
    }

    /** Paso 2: consulta el ticket. Si SUNAT acepta, se anula la venta y se devuelve el stock. */
    public function checkStatus(SunatVoidRequest $req): string
    {
        $sale = $req->sale->load('branch.company');
        $see = $this->sunat->makeSee($sale->branch->company);

        $req->increment('attempts');
        $res = $see->getStatus($req->ticket);

        if ($res->getCode() === '98') {
            return 'sent'; // SUNAT sigue procesando
        }

        if ($res->isSuccess()) {
            $cdr = $res->getCdrResponse();
            $cdrPath = "sunat/void/R-{$sale->branch->company->ruc}-{$req->identifier}.zip";
            Storage::disk('local')->put($cdrPath, $res->getCdrZip());

            $code = (int) $cdr->getCode();
            $accepted = $code === 0 || $code >= 4000;
            $req->update([
                'status' => $accepted ? 'accepted' : 'rejected',
                'cdr_path' => $cdrPath,
                'code' => (string) $cdr->getCode(),
                'message' => Str::limit($cdr->getDescription(), 500, ''),
            ]);

            if ($accepted) {
                $this->sales->applyVoid($sale, $req->user_id, $req->reason);
            }
            $this->log($sale, (string) $cdr->getCode(), $cdr->getDescription(), $accepted);

            return $req->status;
        }

        $error = $res->getError();
        $code = (int) $error->getCode();
        $req->update([
            'status' => ($code >= 2000 && $code < 4000) ? 'rejected' : 'error',
            'code' => (string) $error->getCode(),
            'message' => Str::limit($error->getMessage(), 500, ''),
        ]);
        $this->log($sale, (string) $error->getCode(), $error->getMessage(), false);

        return $req->status;
    }

    private function log(Sale $sale, ?string $code, ?string $message, bool $success): void
    {
        $sale->sunatLogs()->create(['action' => 'void', 'code' => $code, 'message' => $message, 'success' => $success]);
    }
}