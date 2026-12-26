<?php

namespace Tests\Feature\Contracts;

use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Models\Payment;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Models\Equipment;
use App\Domains\Identity\Enums\Role;
use App\Domains\Tickets\Actions\QualifyTicket;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class ContractTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private User $admin;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        $this->admin = $this->member(Role::Admin);
        $this->customer = $this->inTenant(fn () => Customer::create([
            'type' => 'company', 'name' => 'Sahel SA', 'contact_name' => 'Awa', 'phone' => '+221338000000', 'email' => 'awa@sahel.sn',
        ]));
        $this->travelTo('2027-01-01 09:00:00');
    }

    /** @param  array<string, mixed>  $overrides */
    private function contract(array $overrides = []): Contract
    {
        $this->actingAs($this->admin)->post('/contracts', [
            'customer_id' => $this->customer->id, 'agency_id' => $this->agency->id, 'category_id' => $this->category->id,
            'starts_on' => '2027-01-01', 'duration_months' => 12, 'auto_renew' => false, 'visit_every_months' => 3,
            'billing_every_months' => 1, 'price' => 50000, 'sla_hours' => 6, 'max_interventions' => 1,
            'sites' => [['name' => 'Siège', 'address' => 'Plateau'], ['name' => 'Dépôt', 'address' => 'Rufisque']],
            ...$overrides,
        ])->assertSessionHasNoErrors();

        return $this->inTenant(fn () => Contract::orderByDesc('id')->firstOrFail());
    }

    public function test_the_daily_run_bills_each_period_once_and_creates_the_visits(): void
    {
        $contract = $this->contract();

        $this->artisan('contracts:run')->assertSuccessful();
        $this->artisan('contracts:run')->assertSuccessful();
        $this->inTenant(fn () => $this->assertSame([1, 0], [Invoice::count(), Ticket::count()]));

        // Planificateur arrêté deux mois : les échéances sont rattrapées, les visites anticipées.
        $this->travelTo('2027-03-20 09:00:00');
        $this->artisan('contracts:run')->assertSuccessful();
        $this->artisan('contracts:run')->assertSuccessful();

        $this->inTenant(function () use ($contract) {
            $this->assertSame([3, 150000], [Invoice::count(), (int) Invoice::sum('total')]);
            $this->assertSame(['contrat', 'contrat'], Ticket::where('contract_id', $contract->id)->pluck('channel')->all());
        });
    }

    public function test_a_contract_invoice_is_paid_and_printed_like_any_other(): void
    {
        $contract = $this->contract();
        $this->artisan('contracts:run');
        $invoice = $this->inTenant(fn () => Invoice::sole());
        $pay = ['amount' => 60000, 'method' => 'wave', 'external_reference' => 'W1', 'idempotency_key' => (string) Str::uuid()];

        $this->actingAs($this->admin)->post("/contracts/{$contract->id}/payments", $pay)->assertSessionHasErrors('amount');
        $this->actingAs($this->admin)->post("/contracts/{$contract->id}/payments", [...$pay, 'amount' => 50000])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get("/invoices/{$invoice->id}/pdf")->assertOk();
        $payment = $this->inTenant(fn () => Payment::sole());
        $this->actingAs($this->admin)->get("/payments/{$payment->id}/receipt")->assertOk();

        $page = $this->actingAs($this->admin)->get("/contracts/{$contract->id}")->assertOk()->viewData('page');
        $this->assertSame(0, $page['props']['balance']['due']);
        $export = $this->actingAs($this->admin)->get('/payments/export?from=2027-01-01&to=2027-01-02')->streamedContent();
        $this->assertStringContainsString($contract->reference, $export);
        $this->actingAs($this->admin)->post("/invoices/{$invoice->id}/credit-notes", ['amount' => 1000, 'reason' => 'geste'])->assertSessionHasNoErrors();
    }

    public function test_an_attached_ticket_uses_the_contract_deadline_within_its_limit(): void
    {
        $contract = $this->contract();
        $ticket = $this->ticket(['phone' => '33 800 00 00']);
        $second = $this->ticket(['phone' => '33 800 00 00']);
        $stranger = $this->ticket();

        $this->actingAs($this->admin)->post("/tickets/{$stranger->id}/contract", ['contract_id' => $contract->id])->assertSessionHasErrors('contract_id');
        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/contract", ['contract_id' => $contract->id])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/tickets/{$second->id}/contract", ['contract_id' => $contract->id])->assertSessionHasErrors('contract_id');

        $this->inTenant(function () use ($ticket) {
            app(QualifyTicket::class)->handle($ticket->refresh(), [
                'priority' => 'normale', 'category_id' => $this->category->id, 'agency_id' => $this->agency->id, 'service_mode' => 'atelier',
            ], $this->admin);
            $this->assertSame('2027-01-01 15:00', $ticket->refresh()->getAttribute('due_at')->format('Y-m-d H:i'));
        });
        $this->actingAs($this->admin)->get("/contracts/{$contract->id}/report?month=2027-01")->assertOk();
    }

    public function test_renewal_termination_and_rules(): void
    {
        $contract = $this->contract(['auto_renew' => true, 'visit_every_months' => null, 'billing_every_months' => null]);
        $this->travelTo('2028-02-01 09:00:00');
        $this->artisan('contracts:run');
        $this->inTenant(fn () => $this->assertSame('2028-12-31', $contract->refresh()->ends_on->toDateString()));

        $printer = $this->inTenant(fn () => Equipment::create(['customer_id' => $this->customer->id, 'brand' => 'HP']));
        $this->actingAs($this->admin)->post("/contracts/{$contract->id}/equipments", ['equipment_id' => $printer->id])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/contracts/{$contract->id}/equipments", ['equipment_id' => 'autre'])->assertSessionHasErrors('equipment_id');

        $this->actingAs($this->member(Role::Technician))->post("/contracts/{$contract->id}/terminate")->assertForbidden();
        $this->actingAs($this->member(Role::Sales))->post("/contracts/{$contract->id}/terminate")->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame('terminated', $contract->refresh()->status));
    }
}
