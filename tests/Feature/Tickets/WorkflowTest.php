<?php

namespace Tests\Feature\Tickets;

use App\Domains\Identity\Enums\Role;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private User $ops;

    private User $tech;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        $this->ops = $this->member(Role::Operations);
        $this->tech = $this->member(Role::Technician);
        $this->ticket = $this->ticket();
    }

    private function fresh(): Ticket
    {
        return $this->inTenant(fn () => Ticket::findOrFail($this->ticket->id));
    }

    private function move(User $user, TicketStatus $to, ?string $reason = null)
    {
        return $this->actingAs($user)->post("/tickets/{$this->ticket->id}/transition", [
            'status' => $to->value, 'reason' => $reason, 'version' => $this->fresh()->version,
        ]);
    }

    private function qualifyAndAssign(): void
    {
        $this->actingAs($this->ops)->post("/tickets/{$this->ticket->id}/qualify", [
            'priority' => 'haute', 'category_id' => $this->category->id, 'agency_id' => $this->agency->id,
            'service_mode' => 'atelier', 'version' => 1,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->ops)->post("/tickets/{$this->ticket->id}/assign", [
            'technician_id' => $this->tech->id, 'version' => 2,
        ])->assertSessionHasNoErrors();
    }

    public function test_qualification_and_assignment(): void
    {
        $this->qualifyAndAssign();

        $ticket = $this->fresh();
        $this->assertSame(TicketStatus::Assigned, $ticket->status);
        $this->assertSame($this->tech->id, $ticket->technician_id);
        $this->assertNotNull($ticket->getAttribute('due_at'));
    }

    public function test_a_technician_only_sees_assigned_tickets(): void
    {
        $this->actingAs($this->tech)->get("/tickets/{$this->ticket->id}")->assertNotFound();
        $this->qualifyAndAssign();
        $this->actingAs($this->tech)->get("/tickets/{$this->ticket->id}")->assertOk();
        $this->actingAs($this->member(Role::Technician))->get("/tickets/{$this->ticket->id}")->assertNotFound();
    }

    public function test_steps_cannot_be_skipped_or_chosen_by_hand(): void
    {
        $this->move($this->ops, TicketStatus::Ready)->assertForbidden();
        $this->move($this->ops, TicketStatus::Qualified)->assertForbidden();
        $this->move($this->ops, TicketStatus::Closed)->assertSessionHasErrors('status');
        $this->move($this->ops, TicketStatus::Cancelled)->assertSessionHasErrors('reason');
    }

    public function test_work_without_an_accepted_quote_needs_a_manager_and_a_reason(): void
    {
        $this->qualifyAndAssign();
        $this->move($this->tech, TicketStatus::Diagnosis)->assertSessionHasNoErrors();
        $this->move($this->tech, TicketStatus::InProgress, 'urgent')->assertSessionHasErrors('reason');
        $this->move($this->ops, TicketStatus::InProgress)->assertSessionHasErrors('reason');
        $this->move($this->ops, TicketStatus::InProgress, 'Client prioritaire')->assertSessionHasNoErrors();

        $this->inTenant(fn () => $this->assertTrue($this->ticket->statusEvents()->get()->last()->getAttribute('is_exception')));
    }

    public function test_waiting_resumes_only_where_it_stopped(): void
    {
        $this->qualifyAndAssign();
        $this->move($this->tech, TicketStatus::Diagnosis);
        $this->move($this->tech, TicketStatus::WaitingParts)->assertSessionHasNoErrors();
        $this->move($this->ops, TicketStatus::InProgress, 'contournement')->assertSessionHasErrors('status');
        $this->move($this->tech, TicketStatus::Diagnosis)->assertSessionHasNoErrors();
    }

    public function test_a_stale_screen_cannot_overwrite(): void
    {
        $this->actingAs($this->ops)->post("/tickets/{$this->ticket->id}/transition", [
            'status' => 'annulee', 'reason' => 'x', 'version' => 9,
        ])->assertSessionHasErrors('status');
    }
}
