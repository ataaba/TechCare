<?php

namespace Tests\Feature\Crm;

use App\Domains\Billing\Actions\RecordPayment;
use App\Domains\Billing\Enums\PaymentMethod;
use App\Domains\Crm\Models\Commission;
use App\Domains\Crm\Models\Prospect;
use App\Domains\Customers\Models\Customer;
use App\Domains\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class CrmTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private const PROSPECT = ['type' => 'company', 'name' => 'Sahel SA', 'phone' => '33 800 00 00', 'stage' => 'nouveau'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
    }

    public function test_each_salesperson_keeps_their_own_prospects(): void
    {
        $sales = $this->member(Role::Sales);
        $other = $this->member(Role::Sales);
        $this->actingAs($sales)->post('/prospects', [...self::PROSPECT, 'owner_id' => $other->id])->assertSessionHasNoErrors();
        $prospect = $this->inTenant(fn () => Prospect::sole());
        $this->assertSame($sales->id, $prospect->owner_id);

        $this->actingAs($other)->put("/prospects/{$prospect->id}", self::PROSPECT)->assertNotFound();
        $this->actingAs($sales)->put("/prospects/{$prospect->id}", [...self::PROSPECT, 'stage' => 'gagne'])->assertSessionHasErrors('stage');
        $this->actingAs($sales)->put("/prospects/{$prospect->id}", [...self::PROSPECT, 'stage' => 'perdu'])->assertSessionHasErrors('lost_reason');
        $this->actingAs($sales)->post("/prospects/{$prospect->id}/notes", ['body' => 'Rappeler lundi'])->assertSessionHasNoErrors();
        $this->actingAs($this->member(Role::Technician))->get('/prospects')->assertForbidden();
    }

    public function test_commissions_follow_net_collections_and_are_validated_before_payment(): void
    {
        $this->travelTo('2027-03-10 10:00:00');
        $admin = $this->member(Role::Admin);
        $sales = $this->member(Role::Sales);
        $this->actingAs($sales)->post('/prospects', self::PROSPECT);
        $prospect = $this->inTenant(fn () => Prospect::sole());
        $this->actingAs($sales)->post("/prospects/{$prospect->id}/convert")->assertSessionHasErrors('email');
        $this->actingAs($sales)->put("/prospects/{$prospect->id}", [...self::PROSPECT, 'email' => 'awa@sahel.sn']);
        $this->actingAs($sales)->post("/prospects/{$prospect->id}/convert")->assertRedirect();
        $this->actingAs($sales)->post("/prospects/{$prospect->id}/convert")->assertSessionHasErrors('stage');
        $this->inTenant(fn () => $this->assertSame($sales->id, Customer::sole()->getAttribute('sales_owner_id')));

        $ticket = $this->ticket(['phone' => '33 800 00 00']);
        $pay = fn (int $amount, bool $refund = false) => $this->inTenant(fn () => app(RecordPayment::class)->handle(
            $ticket, $admin, $amount, PaymentMethod::Wave, (string) Str::uuid(), Str::random(8), $refund, $refund ? 'annulation' : null,
        ));
        $pay(100000);
        $pay(20000, true);

        $this->actingAs($admin)->post('/commissions', ['month' => '2027-03'])->assertSessionHasErrors('month');
        $this->tenant->update(['settings' => ['commission_rate_bps' => 500]]);
        $this->actingAs($sales)->post('/commissions', ['month' => '2027-03'])->assertForbidden();
        $this->actingAs($admin)->post('/commissions', ['month' => '2027-03'])->assertSessionHasNoErrors();
        $commission = $this->inTenant(fn () => Commission::sole());
        $this->assertSame([80000, 4000], [$commission->getAttribute('base'), $commission->amount]);

        $status = "/commissions/{$commission->id}/status";
        $this->actingAs($admin)->post($status, ['status' => 'paid'])->assertStatus(409);
        $this->actingAs($admin)->post($status, ['status' => 'validated'])->assertSessionHasNoErrors();

        // Une commission validée ne change plus, même si de l'argent rentre ensuite.
        $pay(50000);
        $this->actingAs($admin)->post('/commissions', ['month' => '2027-03']);
        $this->inTenant(fn () => $this->assertSame(4000, Commission::sole()->amount));
        $this->actingAs($admin)->post($status, ['status' => 'paid'])->assertSessionHasNoErrors();
    }
}
