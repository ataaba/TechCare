<?php

namespace Tests\Feature\Tickets;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Identity\Enums\Role;
use App\Domains\Quotes\Actions\SaveQuoteDraft;
use App\Domains\Tickets\Actions\TransitionTicket;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Http\ClientView;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Warranty\Models\Warranty;
use App\Domains\Warranty\Models\WarrantyClaim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class WarrantyTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        $this->admin = $this->member(Role::Admin);
        $this->tenant->update(['settings' => ['warranty_days' => 30]]);
    }

    /** Dossier restitué avec un devis de trois lignes : durée propre, durée par défaut, sans garantie. */
    private function delivered(): Ticket
    {
        $ticket = $this->ticket();

        $this->inTenant(function () use ($ticket) {
            $item = fn (string $name, ?int $days) => CatalogItem::create(['type' => 'part', 'name' => $name, 'unit_price' => 1000, 'warranty_days' => $days])->id;
            $ticket->forceFill(['status' => TicketStatus::Diagnosis])->save();
            $version = app(SaveQuoteDraft::class)->handle($ticket, [
                ['catalog_item_id' => $item('Écran', 90), 'quantity_milli' => 1000],
                ['description' => 'Main-d’œuvre', 'quantity_milli' => 1000, 'unit_price' => 5000],
                ['catalog_item_id' => $item('Film', 0), 'quantity_milli' => 1000],
            ], [], $this->admin);
            $version->update(['status' => 'accepted']);
            $ticket->forceFill(['status' => TicketStatus::Ready])->save();
            app(TransitionTicket::class)->handle($ticket, TicketStatus::Delivered, $this->admin);
        });

        return $ticket;
    }

    public function test_warranties_start_at_delivery_with_the_duration_of_each_line(): void
    {
        $this->travelTo('2027-03-01 10:00:00');
        $ticket = $this->delivered();

        $this->inTenant(function () use ($ticket) {
            $this->assertSame(
                [['Écran', '2027-05-30'], ['Main-d’œuvre', '2027-03-31']],
                Warranty::orderBy('id')->get()->map(fn (Warranty $w) => [$w->label, $w->ends_on->toDateString()])->all(),
            );
            $this->assertCount(2, ClientView::of($ticket->refresh())['warranties']);
        });
    }

    public function test_an_accepted_claim_reopens_the_original_ticket(): void
    {
        $ticket = $this->delivered();
        $warranty = $this->inTenant(fn () => Warranty::orderBy('id')->first());
        $claim = ['warranty_id' => $warranty->id, 'description' => 'L’écran scintille.'];

        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/claims", $claim)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/claims", $claim)->assertSessionHasErrors('description');
        $id = $this->inTenant(fn () => WarrantyClaim::sole()->id);
        $this->actingAs($this->member(Role::Technician))->post("/claims/{$id}/decision", ['accept' => true])->assertNotFound();
        $this->actingAs($this->admin)->post("/claims/{$id}/decision", ['accept' => true])->assertSessionHasNoErrors();

        $this->inTenant(fn () => $this->assertSame(TicketStatus::Reopened, $ticket->refresh()->status));
        $this->actingAs($this->admin)->put("/claims/{$id}/cost", ['extra_cost' => 2500])->assertSessionHasNoErrors();
        $page = $this->actingAs($this->admin)->get("/tickets/{$ticket->id}/warranty")->assertOk()->viewData('page');
        $this->assertSame(['parts' => 0, 'minutes' => 0, 'extra' => 2500], collect($page['props']['claims'])->first()['cost']);
    }

    public function test_a_refusal_or_an_out_of_warranty_acceptance_needs_a_reason(): void
    {
        $ticket = $this->delivered();
        $warranty = $this->inTenant(fn () => Warranty::orderByDesc('id')->first());
        $this->travel(40)->days();
        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/claims", ['warranty_id' => $warranty->id, 'description' => 'Panne'])
            ->assertSessionHasNoErrors();
        $id = $this->inTenant(fn () => WarrantyClaim::sole()->id);

        $this->actingAs($this->admin)->post("/claims/{$id}/decision", ['accept' => true])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post("/claims/{$id}/decision", ['accept' => false])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post("/claims/{$id}/decision", ['accept' => false, 'reason' => 'Hors délai'])->assertSessionHasNoErrors();

        $this->inTenant(fn () => $this->assertSame(TicketStatus::Delivered, $ticket->refresh()->status));
    }

    public function test_a_claim_needs_delivered_work_and_a_warranty_of_that_ticket(): void
    {
        $other = $this->delivered();
        $open = $this->ticket(['phone' => '77 999 00 00']);

        $this->actingAs($this->admin)->post("/tickets/{$open->id}/claims", ['description' => 'x'])->assertSessionHasErrors('description');
        $this->actingAs($this->admin)->post("/tickets/{$other->id}/claims", ['description' => 'x', 'warranty_id' => 'inconnu'])->assertSessionHasErrors('warranty_id');
    }
}
