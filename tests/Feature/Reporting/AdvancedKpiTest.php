<?php

namespace Tests\Feature\Reporting;

use App\Domains\Billing\Actions\IssueInvoice;
use App\Domains\Identity\Enums\Role;
use App\Domains\Tickets\Actions\TransitionTicket;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Warranty\Models\WarrantyClaim;
use App\Domains\WorkOrders\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class AdvancedKpiTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    public function test_margin_cost_deadlines_and_returns(): void
    {
        $this->setUpTickets();
        $admin = $this->member(Role::Admin);
        $technician = $this->member(Role::Technician);
        $this->tenant->update(['settings' => ['labor_hourly_cost' => 3000]]);
        $late = $this->ticket(['phone' => '77 999 00 00']);
        $good = $this->ticket();

        $this->inTenant(function () use ($good, $late, $admin, $technician) {
            foreach ([[$good, now()->addDay()], [$late, now()->subDay()]] as [$ticket, $due]) {
                $ticket->forceFill(['status' => TicketStatus::QualityCheck, 'due_at' => $due, 'technician_id' => $technician->id])->save();
                app(TransitionTicket::class)->handle($ticket, TicketStatus::Ready, $admin);
            }

            $order = WorkOrder::create(['ticket_id' => $good->id]);
            $order->timeEntries()->create(['user_id' => $technician->id, 'minutes' => 120, 'spent_on' => now()->toDateString()]);
            $order->consumables()->create(['label' => 'Écran', 'quantity_milli' => 1000, 'unit_cost' => 8000]);
            app(IssueInvoice::class)->handle($good, $admin, [['description' => 'Réparation', 'quantity_milli' => 1000, 'unit_price' => 30000]]);
            WarrantyClaim::create(['ticket_id' => $good->id, 'recorded_by_id' => $admin->id, 'description' => 'x', 'decision' => 'accepted', 'extra_cost' => 1000]);
        });

        $page = $this->actingAs($admin)->get('/reports')->assertOk()->viewData('page');
        $kpis = $page['props']['advanced'];
        $category = collect($kpis['by_category'])->first();

        $this->assertSame(2, $kpis['completed']);
        // 8 000 de pièce + 2 h à 3 000 + 1 000 de frais.
        $this->assertSame([30000, 15000, 15000], [$category['revenue'], $category['cost'], $category['margin']]);
        $this->assertSame(7500, $kpis['average_cost']);
        $this->assertSame(0.5, $kpis['sla_compliance']);
        $this->assertSame(0.5, $kpis['warranty_return_rate']);
        $this->assertSame(['completed' => 2, 'minutes' => 120], collect($kpis['productivity'])[$technician->id]);

        $manager = $this->member(Role::Operations);
        $this->assertNull($this->actingAs($manager)->get('/reports')->assertOk()->viewData('page')['props']['advanced']);
    }
}
