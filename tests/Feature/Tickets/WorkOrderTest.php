<?php

namespace Tests\Feature\Tickets;

use App\Domains\Identity\Enums\Role;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\WorkOrders\Models\ChecklistItem;
use App\Domains\WorkOrders\Models\QualityCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class WorkOrderTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    public function test_checklist_report_and_quality_control(): void
    {
        $this->setUpTickets();
        $this->inTenant(fn () => $this->tenant->update(['settings' => ['checklists' => [$this->category->id => ['Tester', 'Nettoyer']]]]));
        $tech = $this->member(Role::Technician);
        $ops = $this->member(Role::Operations);
        $ticket = $this->ticket();
        $base = "/tickets/{$ticket->id}";
        $current = fn () => $this->inTenant(fn () => Ticket::findOrFail($ticket->id));
        $time = ['minutes' => 45, 'spent_on' => now()->toDateString()];

        $this->inTenant(fn () => Ticket::findOrFail($ticket->id)->forceFill(['technician_id' => $tech->id])->save());
        $this->actingAs($tech)->post("{$base}/work/time", $time)->assertSessionHasErrors('ticket');

        $this->inTenant(fn () => Ticket::findOrFail($ticket->id)->forceFill(['status' => TicketStatus::InProgress])->save());
        $this->actingAs($tech)->post("{$base}/work/time", $time)->assertSessionHasNoErrors();
        $this->actingAs($tech)->post("{$base}/work/consumables", ['label' => 'Câble', 'quantity_milli' => 2000])->assertSessionHasNoErrors();
        $this->actingAs($tech)->post("{$base}/work/complete", ['report' => 'Fait'])->assertSessionHasErrors('checklist');

        foreach ($this->inTenant(fn () => ChecklistItem::all()) as $item) {
            $this->actingAs($tech)->put("/work/checklist/{$item->id}", ['done' => true])->assertSessionHasNoErrors();
        }
        $this->actingAs($tech)->post("{$base}/work/complete", ['report' => 'Fait'])->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::QualityCheck, $current()->status);

        $this->actingAs($tech)->post("{$base}/quality", ['passed' => true])->assertForbidden();
        $this->actingAs($ops)->post("{$base}/quality", ['passed' => false])->assertSessionHasErrors('notes');
        $this->actingAs($ops)->post("{$base}/quality", ['passed' => false, 'notes' => 'Bruit anormal'])->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::InProgress, $current()->status);

        $this->actingAs($tech)->post("{$base}/work/complete", ['report' => 'Corrigé'])->assertSessionHasNoErrors();
        $this->actingAs($ops)->post("{$base}/quality", ['passed' => true])->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::Ready, $current()->status);
        $this->inTenant(fn () => $this->assertSame(2, QualityCheck::count()));
        $this->actingAs($tech)->get("{$base}/work")->assertOk();
    }
}
