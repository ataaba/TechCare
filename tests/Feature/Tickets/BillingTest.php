<?php

namespace Tests\Feature\Tickets;

use App\Domains\Billing\Actions\Balance;
use App\Domains\Billing\Models\CashSession;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Models\Payment;
use App\Domains\Identity\Enums\Role;
use App\Domains\Quotes\Actions\SaveQuoteDraft;
use App\Domains\Support\Csv;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** REC-03 : acompte, solde, avoir, remboursement, doublon, caisse. */
class BillingTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private User $admin;

    private User $cashier;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        $this->admin = $this->member(Role::Admin);
        $this->cashier = $this->member(Role::Cashier);
        $this->ticket = $this->ticket();

        $this->inTenant(function () {
            $ticket = Ticket::findOrFail($this->ticket->id);
            $ticket->forceFill(['status' => TicketStatus::Diagnosis])->save();
            $version = app(SaveQuoteDraft::class)->handle($ticket, [['description' => 'Écran', 'quantity_milli' => 1000, 'unit_price' => 20000]], [], $this->admin);
            $version->update(['status' => 'accepted']);
        });
    }

    private function setTicketStatus(TicketStatus $status): void
    {
        $this->inTenant(fn () => Ticket::findOrFail($this->ticket->id)->forceFill(['status' => $status])->save());
    }

    /** @param  array<string, mixed>  $extra */
    private function pay(int $amount, array $extra = [], ?User $user = null)
    {
        return $this->actingAs($user ?? $this->cashier)->post("/tickets/{$this->ticket->id}/payments", [
            'amount' => $amount, 'method' => 'wave', 'external_reference' => Str::random(12),
            'idempotency_key' => (string) Str::uuid(), ...$extra,
        ]);
    }

    private function due(): int
    {
        return $this->inTenant(fn () => app(Balance::class)->of($this->ticket->id)['due']);
    }

    private function issue(): Invoice
    {
        $this->setTicketStatus(TicketStatus::Ready);
        $this->actingAs($this->cashier)->post("/tickets/{$this->ticket->id}/invoices")->assertSessionHasNoErrors();

        return $this->inTenant(fn () => Invoice::latest('id')->firstOrFail());
    }

    public function test_deposit_invoice_balance_credit_and_refund(): void
    {
        $this->pay(25000)->assertSessionHasErrors('amount');
        $this->pay(5000)->assertSessionHasNoErrors();

        $invoice = $this->issue();
        $this->assertSame(20000, $invoice->total);
        $this->assertSame(15000, $this->due());
        $this->actingAs($this->cashier)->post("/tickets/{$this->ticket->id}/invoices")->assertSessionHasErrors('invoice');

        $this->pay(15001)->assertSessionHasErrors('amount');
        $this->pay(15000)->assertSessionHasNoErrors();
        $this->assertSame(0, $this->due());

        $refund = ['refund' => true, 'note' => 'Geste commercial'];
        $this->pay(3000, $refund, $this->admin)->assertSessionHasErrors('amount');
        $this->pay(3000, $refund)->assertForbidden();
        $this->actingAs($this->cashier)->post("/invoices/{$invoice->id}/credit-notes", ['amount' => 1, 'reason' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->post("/invoices/{$invoice->id}/credit-notes", ['amount' => 20001, 'reason' => 'x'])->assertSessionHasErrors('amount');
        $this->actingAs($this->admin)->post("/invoices/{$invoice->id}/credit-notes", ['amount' => 3000, 'reason' => 'Geste'])->assertSessionHasNoErrors();
        $this->assertSame(-3000, $this->due());
        $this->pay(3000, $refund, $this->admin)->assertSessionHasNoErrors();
        $this->assertSame(0, $this->due());
    }

    public function test_a_repeated_request_is_recorded_once_and_references_are_unique(): void
    {
        $key = ['idempotency_key' => (string) Str::uuid(), 'external_reference' => 'WV-1'];
        $this->pay(1000, $key)->assertSessionHasNoErrors();
        $this->pay(1000, $key)->assertSessionHasNoErrors();
        $this->pay(1000, ['external_reference' => 'WV-1'])->assertSessionHasErrors('external_reference');
        $this->pay(1000, ['external_reference' => null])->assertSessionHasErrors('external_reference');

        $this->inTenant(fn () => $this->assertSame(1, Payment::count()));
    }

    public function test_cash_needs_an_open_register_and_a_justified_difference(): void
    {
        $cash = ['method' => 'especes', 'external_reference' => null];
        $this->pay(2000, $cash)->assertSessionHasErrors('method');

        $open = ['agency_id' => $this->agency->id, 'opening_float' => 10000];
        $this->actingAs($this->cashier)->post('/cash-register', $open)->assertSessionHasNoErrors();
        $this->actingAs($this->cashier)->post('/cash-register', $open)->assertSessionHasErrors('opening_float');
        $this->pay(2000, $cash)->assertSessionHasNoErrors();

        $session = $this->inTenant(fn () => CashSession::sole());
        $close = "/cash-register/{$session->id}/close";
        $this->actingAs($this->cashier)->post($close, ['counted_cash' => 11500])->assertSessionHasErrors('justification');
        $this->actingAs($this->cashier)->post($close, ['counted_cash' => 11500, 'justification' => 'Monnaie'])->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame(-500, CashSession::sole()->getAttribute('difference')));
    }

    public function test_issued_documents_cannot_be_changed_even_in_the_database(): void
    {
        $invoice = $this->issue();

        $this->expectException(QueryException::class);
        $this->inTenant(fn () => DB::table('invoices')->where('id', $invoice->id)->update(['total' => 1]));
    }

    public function test_the_invoice_cannot_exceed_the_accepted_quote(): void
    {
        $this->setTicketStatus(TicketStatus::Ready);

        $this->actingAs($this->admin)->post("/tickets/{$this->ticket->id}/invoices", [
            'lines' => [['description' => 'Supplément', 'quantity_milli' => 1000, 'unit_price' => 99999]],
        ])->assertSessionHasErrors('invoice');
    }

    public function test_an_unrepairable_device_is_not_billed_the_full_quote(): void
    {
        $this->inTenant(fn () => Ticket::findOrFail($this->ticket->id)->statusEvents()->create(['to_status' => 'non_reparable']));
        $this->setTicketStatus(TicketStatus::Ready);

        $this->actingAs($this->admin)->post("/tickets/{$this->ticket->id}/invoices", [
            'lines' => [['description' => 'Diagnostic', 'quantity_milli' => 1000, 'unit_price' => 2000]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(2000, $this->due());
    }

    public function test_documents_and_export_are_downloadable_and_safe(): void
    {
        $this->pay(1000, ['external_reference' => '=HYPERLINK("x")']);
        $invoice = $this->issue();
        $payment = $this->inTenant(fn () => Payment::sole());

        foreach (["/invoices/{$invoice->id}/pdf", "/payments/{$payment->id}/receipt"] as $url) {
            $this->assertStringStartsWith('%PDF', $this->actingAs($this->cashier)->get($url)->assertOk()->getContent());
        }

        $day = now()->toDateString();
        $csv = $this->actingAs($this->cashier)->get("/payments/export?from={$day}&to={$day}")->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertSame("'+1", Csv::safe('+1'));
        $this->assertSame(-5, Csv::safe(-5));
        $this->actingAs($this->member(Role::Technician))->get("/tickets/{$this->ticket->id}/billing")->assertNotFound();
    }
}
