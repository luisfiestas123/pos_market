<?php

namespace App\Console\Commands;

use App\Jobs\SendSaleToSunat;
use App\Models\Sale;
use Illuminate\Console\Command;

class SendPendingSales extends Command
{
    protected $signature = 'sunat:send-pending {--limit=50}';

    protected $description = 'Reintenta el envío a SUNAT de comprobantes pendientes o con error';

    public function handle(): int
    {
        $sales = Sale::pendingSunat()
            ->completed()
            ->where('send_attempts', '<', 10)
            ->where('created_at', '<', now()->subMinutes(5)) // evita chocar con el envío inicial
            ->orderBy('id')
            ->limit((int) $this->option('limit'))
            ->pluck('id');

        foreach ($sales as $id) {
            SendSaleToSunat::dispatch($id);
        }

        $this->info("{$sales->count()} comprobante(s) encolado(s).");

        return self::SUCCESS;
    }
}
