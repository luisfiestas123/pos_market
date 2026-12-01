<?php

namespace App\Console\Commands;

use App\Jobs\ProcessSunatVoid;
use App\Models\SunatVoidRequest;
use Illuminate\Console\Command;

class CheckPendingVoids extends Command
{
    protected $signature = 'sunat:check-voids';

    protected $description = 'Retoma anulaciones ante SUNAT que quedaron pendientes, en proceso o con error';

    public function handle(): int
    {
        $ids = SunatVoidRequest::whereIn('status', ['pending', 'sent', 'error'])
            ->where('attempts', '<', 40)
            ->where('updated_at', '<', now()->subMinutes(5))
            ->pluck('id');

        foreach ($ids as $id) {
            ProcessSunatVoid::dispatch($id);
        }

        $this->info("{$ids->count()} anulación(es) encolada(s).");

        return self::SUCCESS;
    }
}
