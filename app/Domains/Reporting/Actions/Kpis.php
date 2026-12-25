<?php

namespace App\Domains\Reporting\Actions;

use App\Domains\Billing\Models\CreditNote;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Models\Payment;
use App\Domains\Quotes\Models\Quote;
use App\Domains\Quotes\Models\QuoteVersion;
use App\Domains\Reporting\Models\SatisfactionResponse;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Models\TicketStatusEvent;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * KPI-01. Les filtres agence, technicien et service portent sur les dossiers ; la période porte sur
 * la date de chaque événement (création, fin, envoi, émission, encaissement).
 */
class Kpis
{
    /**
     * @param  array{agency_ids?: list<string>|null, technician_id?: string|null, category_id?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function get(CarbonInterface $from, CarbonInterface $to, array $filters = []): array
    {
        // null : toute l'entreprise ; liste vide : aucune agence, donc aucun dossier.
        $agencies = $filters['agency_ids'] ?? null;
        $tickets = fn (): Builder => Ticket::query()
            ->when($agencies !== null, fn ($q) => $q->whereIn('agency_id', $agencies))
            ->when($filters['technician_id'] ?? null, fn ($q, $v) => $q->where('technician_id', $v))
            ->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('category_id', $v));
        $ids = fn (): Builder => $tickets()->select('id');
        $period = [$from, $to];

        $created = fn () => $tickets()->whereBetween('created_at', $period);
        // Première fin d'intervention, lue dans l'historique : une réouverture ne réécrit pas le passé.
        $finished = TicketStatusEvent::where('to_status', TicketStatus::Ready->value)
            ->groupBy('ticket_id')->selectRaw('ticket_id, min(created_at) as done_at')->toBase();
        $completed = fn () => $tickets()->joinSub($finished, 'done', 'done.ticket_id', '=', 'tickets.id')
            ->whereBetween('done.done_at', $period)->where('tickets.status', '!=', TicketStatus::Cancelled->value);

        $median = $completed()->toBase()
            ->selectRaw('percentile_cont(0.5) within group (order by extract(epoch from (done.done_at - tickets.created_at))) as seconds')
            ->value('seconds');

        $quotesSent = Quote::whereIn('ticket_id', $ids())->whereIn('id', QuoteVersion::whereBetween('sent_at', $period)->select('quote_id'));
        $sent = (clone $quotesSent)->count();
        // Converti : le devis envoyé sur la période a aujourd'hui une version acceptée.
        $accepted = (clone $quotesSent)->whereIn('id', QuoteVersion::where('status', 'accepted')->select('quote_id'))->count();

        $invoiced = (int) Invoice::whereIn('ticket_id', $ids())->whereBetween('created_at', $period)->sum('total');
        $credited = (int) CreditNote::whereIn('invoice_id', Invoice::whereIn('ticket_id', $ids())->select('id'))->whereBetween('created_at', $period)->sum('amount');
        $collected = (int) Payment::whereIn('ticket_id', $ids())->whereBetween('created_at', $period)->sum('amount');

        $ratings = SatisfactionResponse::whereIn('ticket_id', $ids())->whereBetween('created_at', $period);

        return [
            'requests_by_channel' => $created()->toBase()->selectRaw('channel, count(*) as total')->groupBy('channel')->pluck('total', 'channel'),
            'requests_by_category' => $created()->toBase()->selectRaw('category_id, count(*) as total')->groupBy('category_id')->pluck('total', 'category_id'),
            // Le backlog est la situation actuelle, indépendante de la période.
            'backlog_by_status' => $tickets()->whereNotIn('status', [TicketStatus::Delivered->value, TicketStatus::Closed->value, TicketStatus::Cancelled->value])
                ->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'completed' => $completed()->count(),
            'median_hours' => $median === null ? null : round((float) $median / 3600, 1),
            'quotes_sent' => $sent,
            'quote_conversion' => $sent > 0 ? round($accepted / $sent, 3) : null,
            'invoiced' => $invoiced - $credited,
            'collected' => $collected,
            ...$this->unpaid($ids()),
            'satisfaction' => [
                'average' => ($avg = (clone $ratings)->avg('rating')) === null ? null : round((float) $avg, 2),
                'responses' => (clone $ratings)->count(),
                'comments' => (clone $ratings)->whereNotNull('comment')->latest('id')->limit(20)->get(['ticket_id', 'rating', 'comment', 'created_at']),
            ],
        ];
    }

    /**
     * Impayés à ce jour : somme des soldes positifs, avec les dossiers à relancer en premier.
     *
     * @param  Builder<Ticket>  $ids
     * @return array{unpaid: int, unpaid_tickets: list<array{id: string, reference: string, contact_name: string, due: int}>}
     */
    private function unpaid(Builder $ids): array
    {
        $due = [];

        foreach (Invoice::whereIn('ticket_id', $ids)->withSum('creditNotes', 'amount')->get() as $invoice) {
            $due[$invoice->ticket_id] = ($due[$invoice->ticket_id] ?? 0) + $invoice->total - (int) $invoice->getAttribute('credit_notes_sum_amount');
        }

        foreach (Payment::whereIn('ticket_id', array_keys($due))->toBase()->selectRaw('ticket_id, sum(amount) as total')->groupBy('ticket_id')->pluck('total', 'ticket_id') as $id => $paid) {
            $due[$id] -= (int) $paid;
        }

        $due = array_filter($due, fn (int $amount) => $amount > 0);
        arsort($due);
        $top = array_slice($due, 0, 50, true);
        $tickets = Ticket::whereIn('id', array_keys($top))->get()->keyBy('id');

        return [
            'unpaid' => (int) array_sum($due),
            'unpaid_tickets' => array_map(fn (string $id, int $amount) => [
                'id' => $id, 'reference' => $tickets[$id]->reference, 'contact_name' => $tickets[$id]->contact_name, 'due' => $amount,
            ], array_keys($top), $top),
        ];
    }
}
