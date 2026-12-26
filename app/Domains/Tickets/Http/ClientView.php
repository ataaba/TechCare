<?php

namespace App\Domains\Tickets\Http;

use App\Domains\Billing\Actions\Balance;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Models\Payment;
use App\Domains\Media\Models\Media;
use App\Domains\Quotes\Models\Quote;
use App\Domains\Reporting\Models\SatisfactionResponse;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Warranty\Models\Warranty;

/** Liste blanche des données visibles par le client : jamais de note interne. */
class ClientView
{
    /** @return array<string, mixed> */
    public static function of(Ticket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'reference' => $ticket->reference,
            'status' => $ticket->status->value,
            'status_label' => $ticket->status->label(),
            'appointment_at' => $ticket->appointment_at?->toIso8601String(),
            'description' => $ticket->getAttribute('description'),
            'survey_open' => $ticket->status === TicketStatus::Closed && ! SatisfactionResponse::where('ticket_id', $ticket->id)->exists(),
            'quote' => self::quote($ticket),
            'invoices' => Invoice::where('ticket_id', $ticket->id)->with('creditNotes')->orderBy('id')->get()->map(fn (Invoice $i) => [
                'id' => $i->id, 'reference' => $i->reference, 'total' => $i->total, 'issued_at' => $i->created_at->toIso8601String(),
                'credit_notes' => $i->creditNotes->map->only(['id', 'reference', 'amount'])->all(),
            ])->all(),
            'payments' => Payment::where('ticket_id', $ticket->id)->orderBy('id')->get()->map(fn (Payment $p) => [
                'id' => $p->id, 'reference' => $p->reference, 'amount' => $p->amount, 'method' => $p->method,
                'paid_at' => $p->created_at->toIso8601String(),
            ])->all(),
            'warranties' => Warranty::where('ticket_id', $ticket->id)->orderBy('id')->get()->map(fn (Warranty $w) => [
                'label' => $w->label, 'starts_on' => $w->starts_on->toDateString(), 'ends_on' => $w->ends_on->toDateString(),
            ])->all(),
            // Reste à payer, avoirs et règlements déduits.
            'balance_due' => app(Balance::class)->of($ticket->id)['due'],
            // Nom et état seulement : « pending » (analyse), « clean » ou « rejected ».
            'files' => Media::where('ticket_id', $ticket->id)->where('stage', 'request')->orderBy('id')->get()
                ->map->only(['original_name', 'kind', 'status'])->all(),
            'history' => $ticket->statusEvents->map(fn ($e) => [
                'status' => $e->getAttribute('to_status'), 'at' => $e->getAttribute('created_at'),
            ])->all(),
            'messages' => $ticket->messages->where('is_internal', false)->map(fn ($m) => [
                'body' => $m->getAttribute('body'), 'at' => $m->getAttribute('created_at'),
                'from_customer' => $m->getAttribute('user_id') === null,
            ])->values()->all(),
        ];
    }

    /** Dernière version envoyée ; un brouillon n'est jamais montré.
     *
     * @return array<string, mixed>|null
     */
    private static function quote(Ticket $ticket): ?array
    {
        $quote = Quote::where('ticket_id', $ticket->id)->first();
        $version = $quote?->versions()->whereIn('status', ['sent', 'accepted', 'refused'])->with('lines')->get()->last();

        if ($version === null) {
            return null;
        }

        $timezone = Tenant::findOrFail($ticket->tenant_id)->timezone;
        $expired = $version->valid_until !== null && $version->valid_until->toDateString() < now($timezone)->toDateString();

        return [
            'id' => $version->id,
            'reference' => $quote->reference,
            'status' => $version->status,
            'subtotal' => $version->subtotal,
            'total' => $version->total,
            'tax_total' => $version->tax_total,
            'valid_until' => $version->valid_until?->toDateString(),
            'delay_days' => $version->getAttribute('delay_days'),
            'conditions' => $version->getAttribute('conditions'),
            // Un devis expiré peut encore être refusé, pas accepté.
            'expired' => $expired,
            'can_answer' => $version->status === 'sent'
                && ($ticket->status === TicketStatus::QuotePending || $ticket->isWaitingOnQuote()),
            'lines' => $version->lines->map->only(['description', 'quantity_milli', 'unit_price', 'discount_bps', 'net'])->all(),
        ];
    }
}
