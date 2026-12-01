<?php

namespace App\Jobs;

use App\Enums\SunatStatus;
use App\Models\Sale;
use App\Services\SunatService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class SendSaleToSunat implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $saleId) {}

    /** @return array<int,int> segundos entre reintentos */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(SunatService $sunat): void
    {
        $sale = Sale::find($this->saleId);

        if (! $sale || $sale->status !== 'completed'
            || ! in_array($sale->sunat_status, [SunatStatus::Pending, SunatStatus::Error], true)) {
            return; // ya aceptado, rechazado, anulado o inexistente
        }

        $status = $sunat->send($sale);

        // Error de conexión/servicio: lanzar para que la cola reintente con backoff
        if ($status === SunatStatus::Error) {
            throw new RuntimeException('SUNAT: '.$sale->fresh()->sunat_message);
        }
    }
}
