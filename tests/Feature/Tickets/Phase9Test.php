<?php

namespace Tests\Feature\Tickets;

use App\Domains\Billing\Actions\IssueInvoice;
use App\Domains\Identity\Enums\Role;
use App\Domains\Reporting\Models\SatisfactionResponse;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** Phase 9 : périmètre, journées, historique, impayés et satisfaction. */
class Phase9Test extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        Notification::fake();
    }

    public function test_an_operations_manager_sees_all_their_agencies_and_no_other(): void
    {
        [$second, $third] = $this->inTenant(fn () => Agency::factory()->count(2)->create()->all());
        $manager = $this->member(Role::Operations);
        $this->inTenant(fn () => $manager->agencies()->attach($second->id, ['tenant_id' => $this->tenant->id]));

        foreach ([$this->agency->id, $second->id, $third->id] as $i => $agency) {
            $this->ticket(['phone' => "7700000{$i}0", 'agency_id' => $agency]);
        }

        $this->actingAs($manager)->get('/reports')->assertInertia(fn ($page) => $page
            ->where('kpis.requests_by_channel.web', 2)->has('agencies', 2)->has('categories', 1));
        $this->actingAs($manager)->get("/reports?agency_id={$third->id}")->assertForbidden();
        $this->actingAs($this->member(Role::Admin))->get('/reports')->assertInertia(fn ($page) => $page->where('kpis.requests_by_channel.web', 3));
    }

    public function test_days_are_those_of_the_company(): void
    {
        $this->travelTo(now('UTC')->setTime(23, 30));
        $this->tenant->update(['timezone' => 'Europe/Paris']);
        $this->ticket();
        $admin = $this->member(Role::Admin);
        $day = now('Europe/Paris')->toDateString();

        $this->actingAs($admin)->get("/reports?from={$day}&to={$day}")->assertInertia(fn ($page) => $page->where('kpis.requests_by_channel.web', 1));
    }

    public function test_a_reopening_keeps_the_completed_intervention(): void
    {
        $ticket = $this->ticket();
        $this->inTenant(function () use ($ticket) {
            $file = Ticket::findOrFail($ticket->id);
            $file->statusEvents()->create(['to_status' => TicketStatus::Ready->value]);
            $file->forceFill(['status' => TicketStatus::Reopened, 'completed_at' => null])->save();
        });

        $this->actingAs($this->member(Role::Admin))->get('/reports')->assertInertia(fn ($page) => $page->where('kpis.completed', 1));
    }

    public function test_unpaid_files_are_listed_and_comments_are_readable(): void
    {
        $admin = $this->member(Role::Admin);
        $ticket = $this->ticket();
        $this->inTenant(function () use ($ticket, $admin) {
            $file = Ticket::findOrFail($ticket->id);
            $file->forceFill(['status' => TicketStatus::Unrepairable])->save();
            app(IssueInvoice::class)->handle($file, $admin, [['description' => 'Diagnostic', 'quantity_milli' => 1000, 'unit_price' => 3000]]);
            SatisfactionResponse::create(['ticket_id' => $ticket->id, 'rating' => 2, 'comment' => 'Trop long']);
        });

        $this->actingAs($admin)->get('/reports')->assertInertia(fn ($page) => $page
            ->where('kpis.unpaid', 3000)
            ->where('kpis.unpaid_tickets.0.reference', $ticket->reference)
            ->where('kpis.satisfaction.comments.0.comment', 'Trop long'));
        $this->actingAs($admin)->get("/tickets/{$ticket->id}")->assertInertia(fn ($page) => $page->where('satisfaction.rating', 2));
    }
}
