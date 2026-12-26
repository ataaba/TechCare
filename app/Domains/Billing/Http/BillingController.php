<?php

namespace App\Domains\Billing\Http;

use App\Domains\Billing\Actions\Balance;
use App\Domains\Billing\Actions\CashRegister;
use App\Domains\Billing\Actions\IssueCreditNote;
use App\Domains\Billing\Actions\IssueInvoice;
use App\Domains\Billing\Actions\RecordPayment;
use App\Domains\Billing\Enums\PaymentMethod;
use App\Domains\Billing\Models\CashSession;
use App\Domains\Billing\Models\CreditNote;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Models\Payment;
use App\Domains\Billing\Support\CreditNotePdf;
use App\Domains\Billing\Support\InvoicePdf;
use App\Domains\Billing\Support\ReceiptPdf;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Identity\Enums\Role;
use App\Domains\Support\Money;
use App\Domains\Support\Spreadsheet;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Notifications\TicketNotifier;
use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BillingController extends Controller
{
    public function show(Request $request, Ticket $ticket, Balance $balance): InertiaResponse
    {
        $this->authorizeBilling($request, $ticket);

        return Inertia::render('billing/ticket', [
            'ticket' => $ticket,
            'balance' => $totals = $balance->of($ticket->id),
            // Facturable : bon statut, et aucune facture encore en vigueur.
            'canInvoice' => IssueInvoice::accepts($ticket) && $totals['invoiced'] - $totals['credited'] <= 0,
            'invoices' => Invoice::where('ticket_id', $ticket->id)->with(['lines', 'creditNotes'])->get(),
            'payments' => Payment::where('ticket_id', $ticket->id)->orderBy('id')->get(),
        ]);
    }

    public function invoice(Request $request, Ticket $ticket, IssueInvoice $issue): RedirectResponse
    {
        $this->authorizeBilling($request, $ticket, Permission::IssueInvoices);

        $data = $request->validate(BillingRules::invoice());

        $issue->handle($ticket, $request->user(), BillingRules::lines($data['lines'] ?? []));

        return back();
    }

    public function creditNote(Request $request, Invoice $invoice, IssueCreditNote $issue): RedirectResponse
    {
        $this->subjectOf($request, $invoice, Permission::RefundPayments);

        $data = $request->validate(['amount' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:500']]);
        $issue->handle($invoice, (int) $data['amount'], $data['reason'], $request->user());

        return back();
    }

    public function pay(Request $request, Ticket $ticket, RecordPayment $record): RedirectResponse
    {
        $refund = $request->boolean('refund');
        $this->authorizeBilling($request, $ticket, $refund ? Permission::RefundPayments : Permission::RecordPayments);

        $data = $request->validate(BillingRules::payment($refund));

        $record->handle(
            $ticket, $request->user(), (int) $data['amount'], PaymentMethod::from($data['method']),
            $data['idempotency_key'], $data['external_reference'] ?? null, $refund, $data['note'] ?? null,
        );

        return back();
    }

    public function remind(Request $request, Ticket $ticket, Balance $balance, TicketNotifier $notifier): RedirectResponse
    {
        $this->authorizeBilling($request, $ticket, Permission::IssueInvoices);
        $due = $balance->of($ticket->id)['due'];
        abort_if($due <= 0, 409, 'Aucun solde à régler.');

        DB::transaction(fn () => $notifier->send($ticket, 'balance', 'Solde : '.Money::format($due)));

        return back();
    }

    public function invoicePdf(Request $request, Invoice $invoice): Response
    {
        return InvoicePdf::stream($invoice, $this->subjectOf($request, $invoice));
    }

    public function receipt(Request $request, Payment $payment): Response
    {
        return ReceiptPdf::stream($payment, $this->subjectOf($request, $payment));
    }

    public function creditNotePdf(Request $request, CreditNote $creditNote): Response
    {
        $invoice = Invoice::whereKey($creditNote->getAttribute('invoice_id'))->firstOrFail();
        $this->subjectOf($request, $invoice);

        return CreditNotePdf::stream($creditNote, $invoice);
    }

    public function register(Request $request): InertiaResponse
    {
        Gate::authorize(Permission::RecordPayments->value);
        $session = CashSession::where('user_id', $request->user()->id)->whereNull('closed_at')->first();

        return Inertia::render('billing/register', [
            'session' => $session,
            'payments' => $session ? Payment::where('cash_session_id', $session->id)->orderBy('id')->get() : [],
            // Totaux par mode, pour le rapprochement.
            'totals' => $session ? Payment::where('cash_session_id', $session->id)->toBase()
                ->selectRaw('method, sum(amount) as total')->groupBy('method')->pluck('total', 'method')->map(fn ($v) => (int) $v) : [],
            'agencies' => $this->registerAgencies($request)->orderBy('name')->get(['id', 'name']),
            // Le responsable suit les caisses de tous.
            'sessions' => $request->user()->can(Permission::RefundPayments->value)
                ? CashSession::latest('id')->limit(50)->get() : [],
            'agents' => $request->user()->can(Permission::RefundPayments->value)
                ? User::forCurrentTenant()->pluck('name', 'id') : [],
        ]);
    }

    public function openRegister(Request $request, CashRegister $register): RedirectResponse
    {
        Gate::authorize(Permission::RecordPayments->value);

        $data = $request->validate([
            'agency_id' => ['required', Rule::in($this->registerAgencies($request)->pluck('id')->all())],
            'opening_float' => ['required', 'integer', 'min:0'],
        ]);
        $register->open($request->user(), $data['agency_id'], (int) $data['opening_float']);

        return back();
    }

    public function closeRegister(Request $request, CashSession $session, CashRegister $register): RedirectResponse
    {
        Gate::authorize(Permission::RecordPayments->value);
        // Chacun clôture sa caisse ; l'administrateur peut clôturer celle d'un autre.
        abort_unless($session->user_id === $request->user()->id || $request->user()->can(Permission::RefundPayments->value), 403);

        $data = $request->validate(['counted_cash' => ['required', 'integer', 'min:0'], 'justification' => ['nullable', 'string', 'max:500']]);
        $register->close($session, (int) $data['counted_cash'], $data['justification'] ?? null);

        return back();
    }

    /** Journal des encaissements. */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize(Permission::RecordPayments->value);
        [$tenant, $period] = $this->period($request, 'payments_exported');

        $payments = Payment::whereBetween('created_at', $period)->where($this->visibleSubjects($request))->orderBy('id')->get();
        $contracts = Contract::whereIn('id', $payments->pluck('contract_id')->filter())->pluck('reference', 'id');
        $tickets = Ticket::whereIn('id', $payments->pluck('ticket_id'))->pluck('reference', 'id');
        $agents = User::forCurrentTenant()->pluck('name', 'id');

        return Spreadsheet::download($request->string('format')->toString(), 'journal-caisse', ['Date', 'Reçu', 'Dossier', 'Agent', 'Mode', 'Montant', 'Référence', 'Note'],
            $payments->map(fn (Payment $p) => [
                $tenant->localTime($p->created_at), $p->reference, $tickets[$p->ticket_id ?? ''] ?? $contracts[$p->contract_id ?? ''] ?? '', $agents[$p->getAttribute('recorded_by_id')] ?? '',
                $p->method, $p->amount, $p->external_reference, $p->getAttribute('note'),
            ]));
    }

    /** Journal des ventes : factures et avoirs, ces derniers en négatif. */
    public function exportInvoices(Request $request): StreamedResponse
    {
        abort_unless($request->user()->can(Permission::IssueInvoices->value) || $request->user()->can(Permission::RecordPayments->value), 403);
        [$tenant, $period] = $this->period($request, 'invoices_exported');
        $visible = Invoice::where($this->visibleSubjects($request));

        $invoices = (clone $visible)->whereBetween('created_at', $period)->get();
        $credits = CreditNote::whereIn('invoice_id', (clone $visible)->select('id'))->whereBetween('created_at', $period)->get();
        $all = (clone $visible)->get()->keyBy('id');

        $rows = $invoices->map(fn (Invoice $i) => [
            $i->created_at, 'Facture', $i->reference, $i->customer['name'], $i->subtotal, $i->tax_total, $i->total, '',
        ])->concat($credits->map(function (CreditNote $c) use ($all) {
            $invoice = $all[$c->getAttribute('invoice_id')];

            // Un avoir porte sur un montant TTC : la taxe est répartie comme sur la facture.
            $tax = (int) round($c->amount * $invoice->tax_total / max(1, $invoice->total));

            return [$c->getAttribute('created_at'), 'Avoir', $c->reference, $invoice->customer['name'], -($c->amount - $tax), -$tax, -$c->amount, $invoice->reference];
        }))->sortBy(fn (array $row) => $row[0])->values();

        return Spreadsheet::download($request->string('format')->toString(), 'journal-ventes', ['Date', 'Type', 'Numéro', 'Client', 'HT', 'Taxes', 'TTC', 'Facture corrigée'],
            $rows->map(fn (array $row) => [$tenant->localTime($row[0]), ...array_slice($row, 1)]));
    }

    /**
     * Jours entiers dans le fuseau de l'entreprise ; chaque export est tracé.
     *
     * @return array{Tenant, array{Carbon, Carbon}}
     */
    private function period(Request $request, string $event): array
    {
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'], 'format' => ['nullable', 'in:csv,xlsx']]);
        $tenant = Tenant::findOrFail($request->user()->tenant_id);
        activity()->withProperties($data)->log($event);

        return [$tenant, [
            Carbon::parse($data['from'], $tenant->timezone)->startOfDay()->utc(),
            Carbon::parse($data['to'], $tenant->timezone)->endOfDay()->utc(),
        ]];
    }

    /** @return Builder<Ticket> */
    private function visibleTickets(Request $request): Builder
    {
        return Ticket::visibleTo($request->user())->select('id');
    }

    /** Écritures des dossiers et des contrats que la personne peut voir. */
    private function visibleSubjects(Request $request): Closure
    {
        $user = $request->user();

        return fn (Builder $query) => $query->whereIn('ticket_id', $this->visibleTickets($request))
            ->orWhereIn('contract_id', Contract::query()->when(! $user->hasRole(Role::Admin->value),
                fn ($q) => $q->whereIn('agency_id', $user->agencies()->pluck('agencies.id')))->select('id'));
    }

    /** Dossier ou contrat d'une écriture, après contrôle des droits. */
    private function subjectOf(Request $request, Invoice|Payment $entry, ?Permission $permission = null): Ticket|Contract
    {
        if ($entry->ticket_id !== null) {
            $ticket = Ticket::whereKey($entry->ticket_id)->firstOrFail();
            $this->authorizeBilling($request, $ticket, $permission);

            return $ticket;
        }

        $contract = Contract::whereKey($entry->contract_id)->firstOrFail();
        $this->authorizeContract($request, $contract, $permission);

        return $contract;
    }

    private function authorizeContract(Request $request, Contract $contract, ?Permission $permission = null): void
    {
        $user = $request->user();
        abort_unless($user->hasRole(Role::Admin->value) || $user->agencies()->whereKey($contract->agency_id)->exists(), 404);
        abort_unless($permission ? $user->can($permission->value)
            : $user->can(Permission::IssueInvoices->value) || $user->can(Permission::RecordPayments->value), 403);
    }

    /** Règlement d'une facture de contrat : mêmes règles que pour un dossier. */
    public function payContract(Request $request, Contract $contract, RecordPayment $record): RedirectResponse
    {
        $refund = $request->boolean('refund');
        $this->authorizeContract($request, $contract, $refund ? Permission::RefundPayments : Permission::RecordPayments);
        $data = $request->validate(BillingRules::payment($refund));

        $record->handle(
            $contract, $request->user(), (int) $data['amount'], PaymentMethod::from($data['method']),
            $data['idempotency_key'], $data['external_reference'] ?? null, $refund, $data['note'] ?? null,
        );

        return back();
    }

    /** @return Builder<Agency> */
    private function registerAgencies(Request $request): Builder
    {
        $query = Agency::where('is_active', true);

        return $request->user()->hasRole(Role::Admin->value)
            ? $query : $query->whereIn('id', $request->user()->agencies()->pluck('agencies.id'));
    }

    private function authorizeBilling(Request $request, Ticket $ticket, ?Permission $permission = null): void
    {
        Gate::authorize('view', $ticket);

        $allowed = $permission
            ? $request->user()->can($permission->value)
            : $request->user()->can(Permission::IssueInvoices->value) || $request->user()->can(Permission::RecordPayments->value);

        abort_unless($allowed, 403);
    }
}
