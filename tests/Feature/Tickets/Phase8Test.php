<?php

namespace Tests\Feature\Tickets;

use App\Domains\Billing\Models\CashSession;
use App\Domains\Billing\Models\CreditNote;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Models\Payment;
use App\Domains\Identity\Enums\Role;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** Phase 8 : avoirs, reçus, journaux et contrôles de caisse. */
class Phase8Test extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private User $admin;

    private User $cashier;

    private Ticket $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        Notification::fake();
        $this->admin = $this->member(Role::Admin);
        $this->cashier = $this->member(Role::Cashier);
        $this->file = $this->ticket();
        $this->force(TicketStatus::Unrepairable);
    }

    private function force(TicketStatus $status): void
    {
        $this->inTenant(fn () => Ticket::findOrFail($this->file->id)->forceFill(['status' => $status])->save());
    }

    private function invoice(): Invoice
    {
        $this->actingAs($this->cashier)->post("/tickets/{$this->file->id}/invoices", [
            'lines' => [['description' => 'Diagnostic', 'quantity_milli' => 1000, 'unit_price' => 5000]],
        ])->assertSessionHasNoErrors();

        return $this->inTenant(fn () => Invoice::sole());
    }

    /** @param  array<string, mixed>  $extra */
    private function pay(int $amount, array $extra = [], ?User $user = null)
    {
        return $this->actingAs($user ?? $this->cashier)->post("/tickets/{$this->file->id}/payments", [
            'amount' => $amount, 'method' => 'wave', 'external_reference' => Str::random(12),
            'idempotency_key' => (string) Str::uuid(), ...$extra,
        ]);
    }

    private function openRegister(User $user, int $float = 0): void
    {
        $this->actingAs($user)->post('/cash-register', ['agency_id' => $this->agency->id, 'opening_float' => $float])
            ->assertSessionHasNoErrors();
    }

    public function test_credit_notes_and_receipts_have_documents_for_staff_and_client(): void
    {
        $invoice = $this->invoice();
        $this->pay(5000)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/invoices/{$invoice->id}/credit-notes", ['amount' => 1000, 'reason' => 'Geste'])
            ->assertSessionHasNoErrors();
        [$credit, $payment] = $this->inTenant(fn () => [CreditNote::sole(), Payment::sole()]);

        foreach (["/credit-notes/{$credit->id}/pdf", "/invoices/{$invoice->id}/pdf", "/payments/{$payment->id}/receipt"] as $url) {
            $this->assertStringStartsWith('%PDF', $this->actingAs($this->cashier)->get($url)->assertOk()->getContent());
        }

        auth()->logout();
        $base = "/{$this->tenant->slug}/suivi/dossiers/{$this->file->id}";
        $this->get("{$base}/recus/{$payment->id}/pdf")->assertNotFound();
        $this->withSession(["client_tickets.{$this->file->id}" => now()->addHour()->getTimestamp()]);
        $this->get($base)->assertInertia(fn ($page) => $page
            ->where('ticket.invoices.0.credit_notes.0.reference', $credit->reference)->where('ticket.payments.0.amount', 5000));
        $this->get("{$base}/avoirs/{$credit->id}/pdf")->assertOk();
        $this->get("{$base}/recus/{$payment->id}/pdf")->assertOk();
    }

    public function test_the_sales_journal_lists_invoices_and_credit_notes_in_company_days(): void
    {
        $this->travelTo(now('UTC')->setTime(23, 30));
        $this->tenant->update(['timezone' => 'Europe/Paris']);
        $invoice = $this->invoice();
        $this->actingAs($this->admin)->post("/invoices/{$invoice->id}/credit-notes", ['amount' => 1000, 'reason' => 'x']);

        // 23 h 30 UTC : déjà le lendemain à Paris.
        $day = now('Europe/Paris')->toDateString();
        $csv = $this->actingAs($this->cashier)->get("/invoices/export?from={$day}&to={$day}")->assertOk()->streamedContent();

        $this->assertStringContainsString($invoice->reference, $csv);
        $this->assertStringContainsString(';-1000;', $csv);
        $this->actingAs($this->member(Role::Technician))->get("/invoices/export?from={$day}&to={$day}")->assertForbidden();
    }

    public function test_a_cash_refund_cannot_exceed_the_drawer(): void
    {
        $invoice = $this->invoice();
        $this->pay(5000)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/invoices/{$invoice->id}/credit-notes", ['amount' => 5000, 'reason' => 'x']);
        $this->openRegister($this->admin, 1000);

        $refund = ['refund' => true, 'note' => 'x', 'method' => 'especes', 'external_reference' => null];
        $this->pay(5000, $refund, $this->admin)->assertSessionHasErrors('amount');
        $this->pay(1000, $refund, $this->admin)->assertSessionHasNoErrors();
    }

    public function test_no_deposit_on_a_cancelled_file(): void
    {
        $this->force(TicketStatus::Cancelled);

        $this->pay(1000)->assertSessionHasErrors('amount');
    }

    public function test_a_register_opens_only_in_ones_own_agency_and_the_manager_sees_all(): void
    {
        $other = $this->inTenant(fn () => Agency::factory()->create());

        $this->actingAs($this->cashier)->post('/cash-register', ['agency_id' => $other->id, 'opening_float' => 0])
            ->assertSessionHasErrors('agency_id');
        $this->openRegister($this->cashier);

        $this->actingAs($this->admin)->get('/cash-register')->assertInertia(fn ($page) => $page->has('sessions', 1));
        $this->actingAs($this->cashier)->get('/cash-register')->assertInertia(fn ($page) => $page->has('sessions', 0)->has('agencies', 1));
        $this->inTenant(fn () => $this->assertSame(1, CashSession::count()));
    }
}
