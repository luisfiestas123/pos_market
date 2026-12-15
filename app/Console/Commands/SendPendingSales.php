<?php

namespace App\Console\Commands;

use App\Jobs\SendCreditNote;
use App\Jobs\SendSaleToSunat;
use App\Models\CreditNote;
use App\Models\Sale;
use Illuminate\Console\Command;

class SendPendingSales extends Command
{
    protected $signature = 'sunat:send-pending {--limit=50}';

    protected $description = 'Reintenta el envío a SUNAT de comprobantes pendientes o con error';

    public function handle(): int
    {
        // Cada 10 minutos la primera hora y luego cada hora, hasta que venza el plazo de SUNAT.
        // Después solo se consulta una vez al día si SUNAT lo recibió.
        $sales = Sale::pendingSunat()
            ->completed()
            ->where('issue_date', '>=', today()->subDays(30))
            ->where('created_at', '<', now()->subMinutes(5)) // evita chocar con el envío inicial
            ->where(fn ($q) => $q
                ->where('send_attempts', 0)
                ->orWhere(fn ($w) => $w->where('send_attempts', '<', 6)->where('updated_at', '<=', now()->subMinutes(9)))
                ->orWhere('updated_at', '<=', now()->subMinutes(59)))
            ->orderBy('updated_at')
            ->get(['id', 'document_type', 'issue_date', 'send_attempts', 'updated_at'])
            ->reject(fn (Sale $s) => $s->send_attempts > 0 && $s->isPastSunatDeadline() && $s->updated_at->gt(now()->subDay()))
            ->take((int) $this->option('limit'))
            ->pluck('id');

        foreach ($sales as $id) {
            SendSaleToSunat::dispatch($id);
        }

        // Notas de crédito: mismo ritmo de reintentos
        $notes = CreditNote::whereIn('status', ['pending', 'error'])
            ->where('issue_date', '>=', today()->subDays(30))
            ->where('created_at', '<', now()->subMinutes(5))
            ->where(fn ($q) => $q
                ->where('attempts', 0)
                ->orWhere(fn ($w) => $w->where('attempts', '<', 6)->where('updated_at', '<=', now()->subMinutes(9)))
                ->orWhere('updated_at', '<=', now()->subMinutes(59)))
            ->orderBy('updated_at')
            ->limit((int) $this->option('limit'))
            ->pluck('id');

        foreach ($notes as $id) {
            SendCreditNote::dispatch($id);
        }

        $this->info("{$sales->count()} comprobante(s) y {$notes->count()} nota(s) de crédito encolado(s).");

        return self::SUCCESS;
    }
}
