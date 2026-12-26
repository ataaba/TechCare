<?php

namespace Tests\Feature\Tickets;

use App\Domains\Identity\Enums\Role;
use App\Domains\Tickets\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class DeskTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    public function test_the_desk_records_a_request_and_only_finds_an_exact_number(): void
    {
        $this->setUpTickets();
        Notification::fake();
        $desk = $this->member(Role::Assistant);

        $this->actingAs($desk)->post('/accueil', $this->requestData())->assertSessionHasNoErrors();
        $ticket = $this->inTenant(fn () => Ticket::sole());
        $this->assertSame('accueil', $ticket->getAttribute('channel'));

        $this->actingAs($desk)->get('/accueil?created='.$ticket->id)
            ->assertInertia(fn (Assert $page) => $page->where('created.reference', $ticket->getAttribute('reference'))->where('known', null));
        $this->actingAs($desk)->get('/accueil?phone=771234567')->assertInertia(fn (Assert $page) => $page->where('known.name', 'Fatou Ndiaye'));
        $this->actingAs($desk)->get('/accueil?phone=7712345')->assertInertia(fn (Assert $page) => $page->where('known', null));
    }

    public function test_a_technician_cannot_use_the_desk(): void
    {
        $this->setUpTickets();

        $this->actingAs($this->member(Role::Technician))->get('/accueil')->assertForbidden();
    }
}
