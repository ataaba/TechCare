<?php

namespace App\Domains\Quotes\Actions;

use App\Domains\Quotes\Models\Quote;
use App\Domains\Quotes\Models\QuoteVersion;
use App\Domains\Support\Money;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Actions\TransitionTicket;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Notifications\TicketNotifier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SendQuote
{
    public function __construct(private TransitionTicket $transition, private TicketNotifier $notifier) {}

    public function handle(QuoteVersion $version, User $actor): void
    {
        DB::transaction(function () use ($version, $actor): void {
            $quote = Quote::findOrFail($version->quote_id);
            $ticket = Ticket::whereKey($quote->ticket_id)->lockForUpdate()->firstOrFail();
            $version->refresh();

            if ($version->status !== 'draft' || ! $version->lines()->exists()) {
                throw ValidationException::withMessages(['quote' => 'Seul un brouillon avec au moins une ligne peut être envoyé.']);
            }

            // Une version précédente en attente ne peut plus être acceptée.
            $quote->versions()->where('status', 'sent')->get()->each->update(['status' => 'superseded']);
            // La validité court à partir de l'envoi, pas de la rédaction.
            $tenant = Tenant::findOrFail($ticket->tenant_id);
            $version->update([
                'status' => 'sent', 'sent_at' => now(),
                'valid_until' => now($tenant->timezone)->addDays((int) $tenant->setting('quote_validity_days', 30))->toDateString(),
            ]);

            if ($ticket->isWaitingOnQuote()) {
                $this->transition->handle($ticket, TicketStatus::QuotePending, $actor);
            }

            if ($ticket->status !== TicketStatus::QuotePending) {
                $this->transition->handle($ticket, TicketStatus::QuotePending, $actor);
            }

            $this->notifier->send($ticket, 'quote', 'Montant : '.Money::format($version->total));
        });
    }
}
