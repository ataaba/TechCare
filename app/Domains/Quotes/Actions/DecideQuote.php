<?php

namespace App\Domains\Quotes\Actions;

use App\Domains\Quotes\Models\Quote;
use App\Domains\Quotes\Models\QuoteVersion;
use App\Domains\Support\Signature;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Actions\TransitionTicket;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Acceptation ou refus, par le client (lien sécurisé) ou à l'accueil avec signature. */
class DecideQuote
{
    public function __construct(private TransitionTicket $transition) {}

    public function handle(QuoteVersion $version, bool $accept, ?User $staff = null, ?string $signature = null): void
    {
        DB::transaction(function () use ($version, $accept, $staff, $signature): void {
            $quote = Quote::findOrFail($version->quote_id);
            $ticket = Ticket::whereKey($quote->ticket_id)->lockForUpdate()->firstOrFail();
            $version->refresh();
            $today = now(Tenant::findOrFail($ticket->tenant_id)->timezone)->toDateString();

            // Mis en attente du client pendant le devis : sa réponse lève l'attente.
            $waiting = $ticket->isWaitingOnQuote();

            if ($version->status !== 'sent' || ($ticket->status !== TicketStatus::QuotePending && ! $waiting)) {
                $this->fail("Ce devis n'attend plus de réponse.");
            }

            if ($accept && $version->valid_until?->toDateString() < $today) {
                $this->fail('Ce devis a expiré.');
            }

            if ($accept) {
                $quote->versions()->where('status', 'accepted')->get()->each->update(['status' => 'superseded']);
            }

            $version->update([
                'status' => $accept ? 'accepted' : 'refused',
                'decided_at' => now(),
                'decided_via' => $staff ? 'counter' : 'client',
                'decided_by_id' => $staff?->id,
                'signature_path' => $signature ? Signature::store($signature, $ticket->tenant_id) : null,
            ]);

            if ($waiting) {
                $this->transition->handle($ticket, TicketStatus::QuotePending, $staff);
            }

            $this->transition->handle($ticket, $accept ? TicketStatus::QuoteAccepted : TicketStatus::QuoteRefused, $staff);
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['quote' => $message]);
    }
}
