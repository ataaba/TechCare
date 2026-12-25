<?php

namespace Tests\Feature\Tickets;

use App\Domains\Customers\Models\Contact;
use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Models\Equipment;
use App\Domains\Identity\Enums\Role;
use App\Domains\Media\Jobs\ScanMedia;
use App\Domains\Media\Models\Media;
use App\Domains\Tickets\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** Phase 3 : clients, contacts, équipements, demandes et reprise des fichiers. */
class Phase3Test extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
    }

    public function test_the_front_desk_manages_contacts_and_equipment(): void
    {
        $this->ticket();
        $customer = $this->inTenant(fn () => Customer::sole());
        $assistant = $this->member(Role::Assistant);
        $base = "/customers/{$customer->id}";

        $this->actingAs($assistant)->post("{$base}/contacts", ['name' => 'Awa', 'phone' => '78 000 11 22'])->assertSessionHasNoErrors();
        $contact = $this->inTenant(fn () => Contact::sole());
        $this->assertSame('+221780001122', $contact->getAttribute('phone'));
        $this->actingAs($assistant)->put("{$base}/contacts/{$contact->id}", ['name' => 'Awa Diop'])->assertSessionHasNoErrors();
        $this->actingAs($assistant)->delete("{$base}/contacts/{$contact->id}")->assertRedirect();
        $this->inTenant(fn () => $this->assertSame(0, Contact::count()));

        $this->actingAs($assistant)->post("{$base}/equipments", [])->assertSessionHasErrors('brand');
        $this->actingAs($assistant)->post("{$base}/equipments", ['brand' => 'HP', 'serial_number' => 'AB1'])->assertSessionHasNoErrors();

        $this->actingAs($this->member(Role::Technician))->post("{$base}/contacts", ['name' => 'X'])->assertForbidden();
    }

    public function test_a_contact_cannot_be_reached_through_another_customer(): void
    {
        $this->ticket();
        $this->ticket(['phone' => '76 000 00 00', 'email' => 'b@example.com']);
        [$first, $second] = $this->inTenant(fn () => Customer::orderBy('id')->get()->all());
        $contact = $this->inTenant(fn () => Contact::create(['customer_id' => $first->id, 'name' => 'A']));

        $this->actingAs($this->member(Role::Admin))->delete("/customers/{$second->id}/contacts/{$contact->id}")->assertNotFound();
    }

    public function test_the_same_serial_number_keeps_one_device(): void
    {
        $this->ticket(['brand' => 'HP', 'serial_number' => 'SN-42']);
        $this->ticket(['brand' => 'HP', 'serial_number' => 'sn-42']);
        $this->ticket(['brand' => 'Dell']);

        $this->inTenant(function () {
            $this->assertSame(2, Equipment::count());
            $this->assertSame(1, Customer::count());
            $this->assertSame(2, Ticket::distinct()->count('equipment_id'));
        });
    }

    public function test_unusable_phone_numbers_are_refused(): void
    {
        $admin = $this->member(Role::Admin);

        foreach (['-------', '12 34', '( ) . - 1'] as $phone) {
            $this->post("/{$this->tenant->slug}/demande", $this->requestData(['phone' => $phone]))->assertSessionHasErrors('phone');
            $this->actingAs($admin)->post('/customers', [
                'type' => 'individual', 'name' => 'A', 'contact_name' => 'A', 'phone' => $phone, 'email' => 'a@b.sn',
            ])->assertSessionHasErrors('phone');
        }
    }

    public function test_the_public_form_shows_a_privacy_notice(): void
    {
        $this->get("/{$this->tenant->slug}/demande")->assertInertia(fn ($page) => $page
            ->where('privacyNotice', fn (string $text) => str_contains($text, $this->tenant->name)));

        $this->tenant->update(['settings' => ['documents' => ['privacy_notice' => 'Notice maison.']]]);
        $this->get("/{$this->tenant->slug}/demande")->assertInertia(fn ($page) => $page->where('privacyNotice', 'Notice maison.'));
    }

    public function test_files_left_in_quarantine_are_scanned_again(): void
    {
        $ticket = $this->ticket();
        $this->inTenant(function () use ($ticket) {
            foreach (['pending', 'pending', 'clean'] as $status) {
                Media::create(['ticket_id' => $ticket->id, 'kind' => 'photo', 'path' => 'x', 'original_name' => 'x', 'mime' => 'image/png', 'size' => 1, 'status' => $status]);
            }
            // Un seul des fichiers en attente est assez ancien.
            Media::query()->orderBy('id')->limit(1)->toBase()->update(['updated_at' => now()->subHour()]);
        });
        Queue::fake();

        $this->artisan('media:rescan')->assertSuccessful();

        Queue::assertPushed(ScanMedia::class, 1);
    }
}
