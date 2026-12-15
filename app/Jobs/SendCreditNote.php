<?php

namespace App\Jobs;

use App\Models\CreditNote;
use App\Services\CreditNoteService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Str;
use Throwable;

/** Un intento por trabajo; los reintentos los decide sunat:send-pending. */
class SendCreditNote implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    public function __construct(public int $noteId) {}

    /** @return array<int,object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("sunat-credit-note-{$this->noteId}"))->dontRelease()->expireAfter(180)];
    }

    public function handle(CreditNoteService $service): void
    {
        $note = CreditNote::find($this->noteId);
        if (! $note || ! $note->isOpen()) {
            return;
        }

        try {
            // Vencido el plazo, si quizá ya llegó, solo se consulta
            if ($note->uncertain && $note->isPastDeadline()) {
                $service->recover($note) || $note->touch();

                return;
            }

            $service->send($note);
        } catch (Throwable $e) {
            report($e);

            $note->refresh();
            if ($note->isOpen()) {
                $note->update(['status' => 'error', 'message' => Str::limit($e->getMessage(), 500, '')]);
            }
        }
    }
}
