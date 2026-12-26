<?php

namespace Tests\Feature\Planning;

use App\Domains\Identity\Enums\Role;
use App\Domains\Planning\Models\PlannedSlot;
use App\Domains\Planning\Notifications\OverdueNotification;
use App\Domains\Planning\Support\BusinessTime;
use App\Domains\Tickets\Actions\QualifyTicket;
use App\Domains\Tickets\Actions\TransitionTicket;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class PlanningTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private const HOURS = ['lundi' => ['08:00', '18:00'], 'mardi' => ['08:00', '18:00'], 'vendredi' => ['08:00', '18:00']];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        $this->admin = $this->member(Role::Admin);
        // Un lundi.
        $this->travelTo('2027-03-01 16:00:00');
    }

    private function qualified(string $priority = 'normale'): Ticket
    {
        $ticket = $this->ticket();
        $this->inTenant(fn () => app(QualifyTicket::class)->handle($ticket, [
            'priority' => $priority, 'category_id' => $this->category->id, 'agency_id' => $this->agency->id, 'service_mode' => 'atelier',
        ], $this->admin));

        return $ticket;
    }

    private function due(Ticket $ticket): string
    {
        return $this->inTenant(fn () => $ticket->refresh()->getAttribute('due_at')->format('Y-m-d H:i'));
    }

    public function test_business_time_skips_nights_and_closed_days(): void
    {
        $calendar = new BusinessTime(self::HOURS, 'Africa/Dakar');
        $monday = CarbonImmutable::parse('2027-03-01 16:00', 'UTC');

        // 2 h lundi, 10 h mardi, puis rien avant vendredi.
        $this->assertSame('2027-03-05 09:00', $calendar->add($monday, 13 * 60)->format('Y-m-d H:i'));
        $this->assertSame(13 * 60, $calendar->between($monday, CarbonImmutable::parse('2027-03-05 09:00', 'UTC')));
        $this->assertSame('2027-03-02 05:00', (new BusinessTime([], 'Africa/Dakar'))->add($monday, 13 * 60)->format('Y-m-d H:i'));
    }

    public function test_waiting_for_the_customer_pushes_the_deadline_back(): void
    {
        $this->tenant->update(['settings' => ['business_hours' => self::HOURS, 'sla_hours' => ['normale' => 4]]]);
        $ticket = $this->qualified();
        $this->assertSame('2027-03-02 10:00', $this->due($ticket));

        $this->inTenant(fn () => app(TransitionTicket::class)->handle($ticket, TicketStatus::WaitingCustomer, $this->admin));
        $this->travelTo('2027-03-02 11:00:00');
        $this->inTenant(function () use ($ticket) {
            // Pendant l'attente, le dossier n'est pas en retard.
            $this->assertSame(0, Ticket::query()->overdue()->count());
            app(TransitionTicket::class)->handle($ticket->refresh(), TicketStatus::Qualified, $this->admin);
        });

        // 2 h lundi et 3 h mardi d'attente : 5 h ouvrées de plus.
        $this->assertSame('2027-03-02 15:00', $this->due($ticket));
    }

    public function test_an_overdue_ticket_is_reported_once(): void
    {
        Notification::fake();
        $ticket = $this->qualified('urgente');
        $this->travel(2)->days();

        $this->artisan('sla:alert')->assertSuccessful();
        $this->artisan('sla:alert')->assertSuccessful();

        Notification::assertSentToTimes($this->admin, OverdueNotification::class, 1);
        $this->assertNotNull($this->inTenant(fn () => $ticket->refresh()->getAttribute('sla_alerted_at')));
    }

    public function test_a_technician_is_never_booked_twice(): void
    {
        $technician = $this->member(Role::Technician);
        $ticket = $this->qualified();
        $slot = ['technician_id' => $technician->id, 'kind' => 'site', 'address' => 'Plateau', 'starts_at' => '2027-03-02T09:00', 'ends_at' => '2027-03-02T11:00'];
        $post = fn (array $data) => $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/slots", $data);

        $post([...$slot, 'address' => null])->assertSessionHasErrors('address');
        $post([...$slot, 'notify' => true])->assertSessionHasNoErrors();
        $post([...$slot, 'starts_at' => '2027-03-02T10:00', 'ends_at' => '2027-03-02T12:00'])->assertSessionHasErrors('starts_at');
        $post([...$slot, 'starts_at' => '2027-03-02T11:00', 'ends_at' => '2027-03-02T12:00'])->assertSessionHasNoErrors();
        $post([...$slot, 'technician_id' => $this->member(Role::Cashier)->id])->assertSessionHasErrors('technician_id');

        $this->inTenant(fn () => $this->assertSame('2027-03-02 09:00', $ticket->refresh()->appointment_at->format('Y-m-d H:i')));
        $first = $this->inTenant(fn () => PlannedSlot::orderBy('starts_at')->first()->id);
        $this->actingAs($technician)->post("/slots/{$first}/status", ['status' => 'cancelled'])->assertNotFound();
        $this->actingAs($technician)->post("/slots/{$first}/status", ['status' => 'done'])->assertSessionHasNoErrors();

        $page = $this->actingAs($technician)->get('/planning?from=2027-03-02&to=2027-03-02')->assertOk()->viewData('page');
        $this->assertCount(2, $page['props']['slots']);

        $this->inTenant(fn () => app(TransitionTicket::class)->handle($ticket->refresh(), TicketStatus::Cancelled, $this->admin, 'abandon'));
        $this->inTenant(fn () => $this->assertSame(['done', 'cancelled'], PlannedSlot::orderBy('starts_at')->pluck('status')->all()));
    }
}
