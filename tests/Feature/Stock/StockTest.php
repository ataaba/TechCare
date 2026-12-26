<?php

namespace Tests\Feature\Stock;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Identity\Enums\Role;
use App\Domains\Stock\Models\StockLevel;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Models\StockReservation;
use App\Domains\Stock\Models\StockUnit;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tickets\Actions\TransitionTicket;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\WorkOrders\Models\Consumable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class StockTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private StockLocation $location;

    private CatalogItem $part;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        $this->admin = $this->member(Role::Admin);
        $this->location = $this->inTenant(fn () => StockLocation::create(['agency_id' => $this->agency->id, 'name' => 'Atelier']));
        $this->part = $this->part();
    }

    /** @param  array<string, mixed>  $overrides */
    private function part(array $overrides = []): CatalogItem
    {
        return $this->inTenant(fn () => CatalogItem::create(['type' => 'part', 'name' => 'Écran '.uniqid(), 'unit_price' => 20000, 'stock_tracked' => true, ...$overrides]));
    }

    /** @param  array<string, mixed>  $data */
    private function post_(string $uri, int $quantity, array $data = [], ?CatalogItem $item = null, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->admin)->post($uri, [
            'location_id' => $this->location->id, 'catalog_item_id' => ($item ?? $this->part)->id, 'quantity_milli' => $quantity, ...$data,
        ]);
    }

    private function quantity(?CatalogItem $item = null, ?StockLocation $location = null): int
    {
        return $this->inTenant(fn () => (int) StockLevel::where('catalog_item_id', ($item ?? $this->part)->id)
            ->where('location_id', ($location ?? $this->location)->id)->value('quantity_milli'));
    }

    private function inProgress(): Ticket
    {
        $ticket = $this->ticket();
        $this->inTenant(function () use ($ticket) {
            $ticket->forceFill(['status' => TicketStatus::QuoteAccepted])->save();
            app(TransitionTicket::class)->handle($ticket, TicketStatus::InProgress, $this->admin, 'test');
        });

        return $ticket;
    }

    public function test_entries_and_exits_never_go_below_zero_unless_allowed(): void
    {
        $this->post_('/stock/entries', 3000, ['unit_cost' => 12000])->assertSessionHasNoErrors();
        $this->post_('/stock/exits', 1000)->assertSessionHasErrors('reason');
        $this->post_('/stock/exits', 4000, ['reason' => 'casse'])->assertSessionHasErrors('quantity_milli');
        $this->post_('/stock/exits', 1000, ['reason' => 'casse'])->assertSessionHasNoErrors();
        $this->assertSame(2000, $this->quantity());
        $this->inTenant(fn () => $this->assertSame(12000, $this->part->refresh()->getAttribute('purchase_price')));

        $this->tenant->update(['settings' => ['stock' => ['allow_negative' => true]]]);
        $this->post_('/stock/exits', 5000, ['reason' => 'saisie en retard'])->assertSessionHasNoErrors();
        $this->assertSame(-3000, $this->quantity());
    }

    public function test_an_inventory_records_the_difference_with_its_reason(): void
    {
        $this->post_('/stock/entries', 5000);
        $count = ['location_id' => $this->location->id, 'catalog_item_id' => $this->part->id, 'counted_milli' => 4000];

        $this->actingAs($this->admin)->post('/stock/counts', $count)->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post('/stock/counts', [...$count, 'reason' => 'inventaire'])->assertSessionHasNoErrors();

        $this->assertSame(4000, $this->quantity());
        $this->inTenant(fn () => $this->assertSame(-1000, StockMovement::where('kind', 'adjustment')->sole()->getAttribute('quantity_milli')));
    }

    public function test_reserved_parts_are_kept_for_their_ticket_and_consumed_on_the_work_order(): void
    {
        $this->post_('/stock/entries', 3000, ['unit_cost' => 9000]);
        $ticket = $this->inProgress();
        $other = $this->ticket(['phone' => '77 999 00 00']);
        $reserve = ['location_id' => $this->location->id, 'catalog_item_id' => $this->part->id, 'quantity_milli' => 2000];

        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/reservations", $reserve)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/tickets/{$other->id}/reservations", $reserve)->assertSessionHasErrors('quantity_milli');
        $this->post_('/stock/exits', 2000, ['reason' => 'vente'])->assertSessionHasErrors('quantity_milli');

        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/work/consumables", ['catalog_item_id' => $this->part->id, 'quantity_milli' => 1000])
            ->assertSessionHasNoErrors();
        $this->assertSame(2000, $this->quantity());
        $this->inTenant(function () {
            $this->assertSame(1000, StockReservation::sole()->quantity_milli);
            $this->assertSame(9000, Consumable::sole()->getAttribute('unit_cost'));
        });

        // Retirer la ligne remet la pièce en stock.
        $this->actingAs($this->admin)->delete('/work/consumables/'.$this->inTenant(fn () => Consumable::sole()->id))->assertSessionHasNoErrors();
        $this->assertSame(3000, $this->quantity());

        $this->inTenant(function () use ($ticket) {
            app(TransitionTicket::class)->handle($ticket->refresh(), TicketStatus::WaitingParts, $this->admin, 'pièce');
            app(TransitionTicket::class)->handle($ticket->refresh(), TicketStatus::Cancelled, $this->admin, 'abandon');
        });
        $this->inTenant(fn () => $this->assertSame(0, (int) StockReservation::sum('quantity_milli')));
    }

    public function test_a_consumable_without_enough_stock_is_refused_entirely(): void
    {
        $ticket = $this->inProgress();

        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/work/consumables", ['catalog_item_id' => $this->part->id, 'quantity_milli' => 1000])
            ->assertSessionHasErrors('quantity_milli');

        $this->inTenant(fn () => $this->assertSame(0, Consumable::count()));
    }

    public function test_serialized_parts_are_traced_one_by_one(): void
    {
        $board = $this->part(['serialized' => true]);
        $this->post_('/stock/entries', 2000, ['serial' => 'SN1'], $board)->assertSessionHasErrors('serial');
        $this->post_('/stock/entries', 1000, [], $board)->assertSessionHasErrors('serial');
        $this->post_('/stock/entries', 1000, ['serial' => 'SN1'], $board)->assertSessionHasNoErrors();
        $this->post_('/stock/entries', 1000, ['serial' => 'SN1'], $board)->assertSessionHasErrors('serial');
        $ticket = $this->inProgress();

        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/work/consumables", ['catalog_item_id' => $board->id, 'quantity_milli' => 1000, 'serial' => 'SN1'])
            ->assertSessionHasNoErrors();

        $this->inTenant(function () use ($ticket) {
            $unit = StockUnit::sole();
            $this->assertSame([false, $ticket->id], [$unit->in_stock, $unit->getAttribute('ticket_id')]);
        });
    }

    public function test_transfers_move_stock_between_locations(): void
    {
        $shop = $this->inTenant(fn () => StockLocation::create(['agency_id' => $this->agency->id, 'name' => 'Boutique']));
        $this->post_('/stock/entries', 2000);

        $this->post_('/stock/transfers', 3000, ['to_location_id' => $shop->id])->assertSessionHasErrors('quantity_milli');
        $this->post_('/stock/transfers', 1000, ['to_location_id' => $shop->id])->assertSessionHasNoErrors();

        $this->assertSame([1000, 1000], [$this->quantity(), $this->quantity(location: $shop)]);
    }

    public function test_the_threshold_raises_an_alert(): void
    {
        $this->inTenant(fn () => $this->part->update(['min_stock_milli' => 2000]));
        $this->post_('/stock/entries', 2000);

        $page = $this->actingAs($this->admin)->get('/stock')->assertOk()->viewData('page');

        $this->assertSame([$this->part->id], collect($page['props']['alerts'])->all());
    }

    public function test_only_authorized_people_of_the_agency_touch_the_stock(): void
    {
        $this->post_('/stock/entries', 1000, as: $this->member(Role::Technician))->assertForbidden();
        $elsewhere = $this->inTenant(fn () => Agency::factory()->create());
        $manager = $this->member(Role::Operations, agency: $elsewhere);

        $this->post_('/stock/entries', 1000, as: $manager)->assertForbidden();
    }

    public function test_the_tracking_mode_is_frozen_once_stock_moved(): void
    {
        $this->post_('/stock/entries', 1000);

        $this->actingAs($this->admin)->put("/catalog/items/{$this->part->id}", [
            'type' => 'part', 'name' => 'x', 'unit_price' => 1, 'is_active' => true, 'serialized' => true,
        ])->assertSessionHasErrors('serialized');
    }
}
