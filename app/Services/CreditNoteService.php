<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Enums\SunatStatus;
use App\Exceptions\SaleException;
use App\Jobs\SendCreditNote;
use App\Models\CreditNote;
use App\Models\DocumentSeries;
use App\Models\Sale;
use App\Models\User;
use App\Support\AmountInWords;
use DateTime;
use Greenter\Model\Client\Client;
use Greenter\Model\Sale\Legend;
use Greenter\Model\Sale\Note;
use Greenter\Model\Sale\SaleDetail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Notas de crédito por el total de una boleta o factura aceptada.
 * Cuando SUNAT la acepta, la venta queda anulada y el stock se devuelve, igual que con una baja.
 */
class CreditNoteService
{
    public function __construct(private SunatService $sunat, private SaleService $sales) {}

    public function issue(Sale $sale, User $user, string $reasonCode, string $reason): CreditNote
    {
        $note = DB::transaction(function () use ($sale, $user, $reasonCode, $reason) {
            $sale = Sale::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if ($sale->status !== 'completed') {
                throw new SaleException('La venta ya está anulada.');
            }
            if ($sale->sunat_status !== SunatStatus::Accepted
                || ! in_array($sale->document_type, [DocumentType::Boleta, DocumentType::Factura], true)) {
                throw new SaleException('Solo se emite nota de crédito de boletas y facturas aceptadas por SUNAT.');
            }
            if ($reasonCode === '02' && $sale->document_type !== DocumentType::Factura) {
                throw new SaleException('El motivo «error en el RUC» solo aplica a facturas.');
            }
            if ($sale->voidRequests()->whereIn('status', ['pending', 'sent', 'error', 'accepted'])->exists()) {
                throw new SaleException('Este comprobante ya tiene una baja en proceso ante SUNAT.');
            }
            if ($sale->creditNotes()->where('status', '!=', 'rejected')->exists()) {
                throw new SaleException('Este comprobante ya tiene una nota de crédito.');
            }

            // La serie empieza con la misma letra que el comprobante que modifica: F para facturas, B para boletas
            $letter = $sale->document_type === DocumentType::Factura ? 'F' : 'B';
            $series = DocumentSeries::where('branch_id', $sale->branch_id)
                ->where('document_type', DocumentType::NotaCredito->value)
                ->where('series', 'like', $letter.'%')
                ->where('is_active', true)
                ->first() ?? throw new SaleException("Falta una serie de nota de crédito que empiece con {$letter} (por ejemplo {$letter}C01). Un administrador la crea en Ajustes > Series.");

            return CreditNote::create([
                'sale_id' => $sale->id,
                'user_id' => $user->id,
                'series' => $series->series,
                'number' => $series->nextNumber(),
                'issue_date' => now()->toDateString(),
                'issue_time' => now()->toTimeString(),
                'reason_code' => $reasonCode,
                'reason' => $reason,
                'status' => 'pending',
            ]);
        });

        SendCreditNote::dispatch($note->id);

        return $note;
    }

    public function send(CreditNote $note): void
    {
        $sale = $note->sale->loadMissing('items.product', 'customer', 'branch.company');
        $company = $sale->branch->company;
        $see = $this->sunat->makeSee($company);
        $document = $this->buildNote($note);

        // Reserva el intento y lo marca como incierto antes de enviar: si el proceso se corta, queda constancia
        $wasUncertain = DB::transaction(function () use ($note) {
            $row = CreditNote::whereKey($note->getKey())->lockForUpdate()->first();
            if (! $row || ! $row->isOpen()) {
                return null;
            }
            $before = $row->uncertain;
            $row->update(['attempts' => $row->attempts + 1, 'uncertain' => true]);

            return $before;
        });
        if ($wasUncertain === null) {
            return;
        }
        $note->refresh();

        $result = $see->send($document);

        $xml = $see->getFactory()->getLastXml();
        $name = $this->fileName($note, $company->ruc);
        Storage::disk('local')->put("sunat/nc/{$name}.xml", $xml);
        $changes = ['xml_path' => "sunat/nc/{$name}.xml", 'hash' => $this->sunat->extractHash($xml)];

        if ($result->isSuccess()) {
            $cdr = $result->getCdrResponse();
            $code = (int) $cdr->getCode();
            $this->finish($note, ($code === 0 || $code >= 4000) ? 'accepted' : 'rejected', $changes + [
                'code' => (string) $cdr->getCode(), 'message' => (string) $cdr->getDescription(), 'uncertain' => false,
            ], $result->getCdrZip());

            return;
        }

        $error = $result->getError();
        $code = (int) $error->getCode();
        $changes += ['code' => Str::limit((string) $error->getCode(), 10, ''), 'message' => (string) $error->getMessage()];

        if ($code === 1033 && $wasUncertain) {
            $this->finish($note, 'error', ['message' => 'SUNAT ya tiene esta nota: un envío anterior llegó, pero se perdió la respuesta. Falta confirmar su estado.', 'uncertain' => true] + $changes);
            $this->recover($note);
        } elseif ($code === 1033) {
            $this->finish($note, 'rejected', ['message' => 'El número ya fue usado en SUNAT por otra nota de crédito. Corrige el correlativo de la serie y emítela de nuevo.', 'uncertain' => false] + $changes);
        } elseif ($code >= 2000 && $code < 4000) {
            $this->finish($note, 'rejected', $changes + ['uncertain' => false]);
        } else {
            // Un código de 4 dígitos es una respuesta de SUNAT (no la registró); lo demás es un corte de conexión
            $answered = (bool) preg_match('/^\d{4}$/', (string) $error->getCode());
            $this->finish($note, 'error', $changes + ['uncertain' => $wasUncertain || ! $answered]);
        }
    }

    /** Consulta en SUNAT una nota cuya respuesta se perdió (solo producción y series F). */
    public function recover(CreditNote $note): bool
    {
        if (! $note->uncertain) {
            return false;
        }

        $company = $note->sale->branch->company;
        $found = $this->sunat->lookup($company, '07', $note->series, (int) $note->number);
        if ($found === null) {
            return false;
        }

        $this->finish($note, $found['status'] === SunatStatus::Accepted ? 'accepted' : 'rejected', [
            'code' => $found['code'], 'message' => $found['message'], 'uncertain' => false,
        ], $found['zip']);

        return true;
    }

    /** Un administrador registra lo que vio en SUNAT. */
    public function confirm(CreditNote $note, bool $accepted, User $user): void
    {
        DB::transaction(function () use ($note, $accepted, $user) {
            $row = CreditNote::whereKey($note->getKey())->lockForUpdate()->firstOrFail();
            if ($row->status !== 'error') {
                throw new SaleException('Esta nota de crédito ya no está en error: actualiza la página.');
            }
            $this->finish($row, $accepted ? 'accepted' : 'rejected', [
                'message' => sprintf('Verificado en SUNAT por %s: %s.', $user->name, $accepted ? 'figura aceptada' : 'no existe'),
                'uncertain' => false,
            ]);
        });
    }

    /** Guarda el resultado y, si fue aceptada, anula la venta y devuelve el stock en la misma transacción. */
    private function finish(CreditNote $note, string $status, array $changes, ?string $cdrZip = null): void
    {
        $sale = $note->sale;

        if ($cdrZip) {
            $changes['cdr_path'] = "sunat/nc/R-{$this->fileName($note, $sale->branch->company->ruc)}.zip";
            Storage::disk('local')->put($changes['cdr_path'], $cdrZip);
        }
        $changes['message'] = Str::limit((string) ($changes['message'] ?? ''), 500, '');

        DB::transaction(function () use ($note, $sale, $status, $changes) {
            $note->update($changes + ['status' => $status]);
            $sale->sunatLogs()->create([
                'action' => 'credit_note', 'code' => $note->code,
                'message' => "{$note->full_number}: {$note->message}", 'success' => $status === 'accepted',
            ]);

            if ($status === 'accepted') {
                $this->sales->applyVoid($sale, $note->user_id, "Nota de crédito {$note->full_number}: {$note->reason}");
            }
        });
    }

    public function buildNote(CreditNote $note): Note
    {
        $sale = $note->sale;
        $company = $sale->branch->company;
        $customer = $sale->customer;

        // Importes netos (ya con descuento): deben coincidir con los del comprobante que se anula
        $details = $sale->items->map(function ($item) use ($company) {
            $qty = (float) $item->quantity;

            return (new SaleDetail())
                ->setCodProducto($item->product?->code ?? 'P'.$item->id)
                ->setUnidad($item->unit_code)
                ->setCantidad($qty)
                ->setDescripcion($item->description)
                ->setMtoValorUnitario(round((float) $item->taxable_base / $qty, 10))
                ->setMtoBaseIgv((float) $item->taxable_base)
                ->setPorcentajeIgv($item->igv_affectation === '10' ? (float) $company->igv_rate : 0)
                ->setIgv((float) $item->igv)
                ->setTipAfeIgv($item->igv_affectation)
                ->setTotalImpuestos((float) $item->igv)
                ->setMtoValorVenta((float) $item->taxable_base)
                ->setMtoPrecioUnitario(round((float) $item->total / $qty, 10));
        })->all();

        $document = new Note();
        $document->setUblVersion('2.1')
            ->setTipoDoc('07')
            ->setSerie($note->series)
            ->setCorrelativo((string) $note->number)
            ->setFechaEmision(new DateTime($note->issue_date->format('Y-m-d').' '.$note->issue_time))
            ->setTipoMoneda($sale->currency)
            ->setCompany($this->sunat->buildEmitter($company, $sale->branch->code))
            ->setClient((new Client())
                ->setTipoDoc($customer->doc_type)
                ->setNumDoc($customer->doc_number ?: '-')
                ->setRznSocial($customer->name))
            ->setMtoOperGravadas((float) $sale->taxable_amount)
            ->setMtoOperExoneradas((float) $sale->exonerated_amount)
            ->setMtoOperInafectas((float) $sale->unaffected_amount)
            ->setMtoIGV((float) $sale->igv_amount)
            ->setTotalImpuestos((float) $sale->igv_amount)
            ->setMtoImpVenta((float) $sale->total)
            ->setDetails($details)
            ->setLegends([(new Legend())->setCode('1000')->setValue(AmountInWords::soles((float) $sale->total))]);

        return $document
            ->setCodMotivo($note->reason_code)
            ->setDesMotivo($note->reason)
            ->setTipDocAfectado($sale->document_type->sunatCode())
            ->setNumDocfectado($sale->series.'-'.$sale->number);
    }

    private function fileName(CreditNote $note, string $ruc): string
    {
        return sprintf('%s-07-%s-%d', $ruc, $note->series, $note->number);
    }
}
