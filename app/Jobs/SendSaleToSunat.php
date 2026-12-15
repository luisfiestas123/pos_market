<?php

namespace App\Jobs;

use App\Enums\SunatStatus;
use App\Models\Sale;
use App\Services\SunatService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Str;
use Throwable;

/**
 * Un solo intento por trabajo: los reintentos los decide únicamente sunat:send-pending (programador),
 * para que cola y programador no gasten intentos a la vez.
 */
class SendSaleToSunat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80; // menor que retry_after (90) de config/queue.php

    public function __construct(public int $saleId) {}

    /** @return array<int,object> */
    public function middleware(): array
    {
        // Nunca dos envíos del mismo comprobante a la vez: el segundo se descarta
        return [(new WithoutOverlapping("sunat-sale-{$this->saleId}"))->dontRelease()->expireAfter(180)];
    }

    public function handle(SunatService $sunat): void
    {
        $sale = Sale::find($this->saleId);

        if (! $sale || $sale->status !== 'completed'
            || ! in_array($sale->sunat_status, [SunatStatus::Pending, SunatStatus::Error], true)) {
            return; // ya aceptado, rechazado, anulado o inexistente
        }

        try {
            // Vencido el plazo no se reenvía algo que quizá ya llegó (podría figurar como rechazado): solo se consulta
            if ($sale->isPastSunatDeadline() && $sale->send_attempts > 0) {
                $sunat->recover($sale) ?? $sale->touch();

                return;
            }

            $sunat->send($sale);
        } catch (Throwable $e) {
            report($e);

            $sale->refresh();
            $sale->sunat_message = Str::limit($e->getMessage(), 500, '');
            if ($sale->sunat_status === SunatStatus::Pending && $sale->send_attempts > 0) {
                $sale->sunat_status = SunatStatus::Error; // se interrumpió a mitad del envío
            }
            $sale->save();
        }
    }
}
