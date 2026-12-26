<?php

namespace App\Domains\Reporting\Actions;

use App\Domains\Billing\Models\CreditNote;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Models\TicketStatusEvent;
use App\Domains\Warranty\Models\WarrantyClaim;
use App\Domains\WorkOrders\Models\Consumable;
use App\Domains\WorkOrders\Models\TimeEntry;
use App\Domains\WorkOrders\Models\WorkOrder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * KPI-02. Population : dossiers terminés pour la première fois dans la période, annulés exclus.
 * Marge = facturé HT (avoirs déduits) − pièces au prix d'achat − temps au coût horaire − frais de garantie.
 */
class AdvancedKpis
{
    public function __construct(private TenantContext $context) {}

    /**
     * @param  list<string>|null  $agencies  null : toute l'entreprise
     * @return array<string, mixed>
     */
    public function get(CarbonInterface $from, CarbonInterface $to, ?array $agencies = null): array
    {
        $hourly = (int) Tenant::whereKey($this->context->requireId())->firstOrFail()->setting('labor_hourly_cost', 0);

        $done = TicketStatusEvent::where('to_status', TicketStatus::Ready->value)
            ->groupBy('ticket_id')->havingRaw('min(created_at) between ? and ?', [$from, $to])
            ->selectRaw('ticket_id, min(created_at) as done_at')->toBase()->pluck('done_at', 'ticket_id');

        $tickets = Ticket::whereIn('id', $done->keys())->where('status', '!=', TicketStatus::Cancelled->value)
            ->when($agencies !== null, fn ($q) => $q->whereIn('agency_id', $agencies))->get()->keyBy('id');
        $ids = $tickets->keys();

        $revenue = $this->revenue($ids);
        $orders = WorkOrder::whereIn('ticket_id', $ids)->pluck('ticket_id', 'id');
        $entries = TimeEntry::whereIn('work_order_id', $orders->keys())->get();
        $parts = Consumable::whereIn('work_order_id', $orders->keys())->get()
            ->groupBy(fn (Consumable $c): string => $orders[$c->getAttribute('work_order_id')])
            ->map(fn (Collection $g) => (int) $g->sum(fn (Consumable $c) => intdiv($c->getAttribute('unit_cost') * $c->getAttribute('quantity_milli'), 1000)));
        $labor = $entries->groupBy(fn (TimeEntry $e): string => $orders[$e->getAttribute('work_order_id')])
            ->map(fn (Collection $g) => (int) round($g->sum('minutes') * $hourly / 60));
        $claims = WarrantyClaim::whereIn('ticket_id', $ids)->where('decision', 'accepted')->get();
        $extra = $claims->groupBy('ticket_id')->map(fn (Collection $g) => (int) $g->sum('extra_cost'));
        $cost = fn (string $id): int => $parts->get($id, 0) + $labor->get($id, 0) + $extra->get($id, 0);

        // Délai tenu : seuls les dossiers qui avaient un délai comptent.
        $timed = $tickets->filter(fn (Ticket $t) => $t->getAttribute('due_at') !== null);
        $onTime = $timed->filter(fn (Ticket $t) => Carbon::parse($done[$t->id]) <= $t->getAttribute('due_at'))->count();
        $count = $tickets->count();

        return [
            'completed' => $count,
            'by_category' => $tickets->groupBy(fn (Ticket $t): string => $t->getAttribute('category_id'))->map(function (Collection $group) use ($revenue, $cost) {
                $sales = (int) $group->sum(fn (Ticket $t) => $revenue->get($t->id, 0));
                $costs = (int) $group->sum(fn (Ticket $t) => $cost($t->id));

                return ['tickets' => $group->count(), 'revenue' => $sales, 'cost' => $costs, 'margin' => $sales - $costs];
            }),
            'average_cost' => $count > 0 ? (int) round($ids->sum(fn (string $id) => $cost($id)) / $count) : null,
            'warranty_return_rate' => $count > 0 ? round($claims->unique('ticket_id')->count() / $count, 3) : null,
            'sla_compliance' => $timed->count() > 0 ? round($onTime / $timed->count(), 3) : null,
            'productivity' => $this->productivity($tickets, $from, $to),
            'contract_revenue' => (int) Invoice::whereNotNull('contract_id')->whereBetween('created_at', [$from, $to])
                ->when($agencies !== null, fn ($q) => $q->whereIn('contract_id', Contract::whereIn('agency_id', $agencies)->select('id')))
                ->sum('subtotal'),
            // Revenu mensuel attendu des contrats en cours, HT.
            'monthly_recurring_revenue' => (int) Contract::where('status', 'active')->whereNotNull('billing_every_months')
                ->where('ends_on', '>=', now()->toDateString())
                ->when($agencies !== null, fn ($q) => $q->whereIn('agency_id', $agencies))
                ->get()->sum(fn (Contract $c) => (int) round($c->price / $c->billing_every_months)),
        ];
    }

    /**
     * @param  Collection<int, string>  $ids
     * @return Collection<string, int> chiffre d'affaires HT par dossier
     */
    private function revenue(Collection $ids): Collection
    {
        $invoices = Invoice::whereIn('ticket_id', $ids)->get();
        $credits = CreditNote::whereIn('invoice_id', $invoices->pluck('id'))->get()->groupBy('invoice_id');

        return $invoices->groupBy('ticket_id')->map(fn (Collection $group) => (int) $group->sum(function (Invoice $invoice) use ($credits) {
            // Un avoir porte sur un montant TTC : la part hors taxe est au prorata.
            $credited = (int) ($credits->get($invoice->id)?->sum('amount') ?? 0);

            return (int) round($invoice->subtotal * ($invoice->total - $credited) / max(1, $invoice->total));
        }));
    }

    /**
     * @param  Collection<string, Ticket>  $tickets
     * @return Collection<string, array{completed: int, minutes: int}>
     */
    private function productivity(Collection $tickets, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $minutes = TimeEntry::whereBetween('spent_on', [$from->toDateString(), $to->toDateString()])
            ->whereIn('work_order_id', WorkOrder::whereIn('ticket_id', Ticket::query()->select('id'))->select('id'))
            ->get()->groupBy('user_id')->map(fn (Collection $g) => (int) $g->sum('minutes'));
        $completed = $tickets->whereNotNull('technician_id')->countBy(fn (Ticket $t) => $t->getAttribute('technician_id'));

        return $minutes->keys()->merge($completed->keys())->unique()->mapWithKeys(fn (string $id) => [
            $id => ['completed' => (int) $completed->get($id, 0), 'minutes' => (int) $minutes->get($id, 0)],
        ]);
    }
}
