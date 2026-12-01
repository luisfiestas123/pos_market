<?php

namespace App\Jobs;

use App\Models\SunatVoidRequest;
use App\Services\SunatVoidService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class ProcessSunatVoid implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    private const MAX_POLLS = 20;

    public function __construct(public int $requestId) {}

    /** @return array<int,int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(SunatVoidService $svc): void
    {
        $req = SunatVoidRequest::find($this->requestId);
        if (! $req || $req->isFinished() || $req->attempts >= 40) {
            return;
        }

        if (! $req->ticket) {
            $svc->send($req->fresh());
            $req->refresh();
        }

        if ($req->status === 'sent' && $req->ticket) {
            $svc->checkStatus($req);
            $req->refresh();
        }

        if ($req->status === 'error') {
            throw new RuntimeException('SUNAT: '.$req->message); // reintento con backoff
        }

        if ($req->status === 'sent' && $req->attempts < self::MAX_POLLS) {
            static::dispatch($req->id)->delay(now()->addSeconds(60)); // sigue en proceso: volver a consultar
        }
    }
}
