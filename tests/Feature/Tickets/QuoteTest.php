<?php

namespace Tests\Feature\Tickets;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Catalog\Models\Tax;
use App\Domains\Identity\Enums\Role;
use App\Domains\Quotes\Models\QuoteVersion;
use App\Domains\Support\Money;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** REC-02 : devis, refus, révision, acceptation, avenant. */
class QuoteTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private User $admin;

    private Ticket $ticket;

    private CatalogItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        Storage::fake('local');
        $this->admin = $this->member(Role::Admin);
        $this->ticket = $this->ticket();
        $this->inTenant(function () {
            Ticket::findOrFail($this->ticket->id)->forceFill(['status' => TicketStatus::Diagnosis])->save();
            Tax::create(['name' => 'TVA', 'rate_bps' => 1800, 'is_default' => true]);
            $this->item = CatalogItem::create(['type' => 'service', 'name' => 'Réparation', 'unit_price' => 10000]);
        });
    }

    /** @param  array<string, mixed>  $line */
    private function draft(array $line = [], ?User $user = null)
    {
        return $this->actingAs($user ?? $this->admin)->put("/tickets/{$this->ticket->id}/quote", [
            'lines' => [['catalog_item_id' => $this->item->id, 'quantity_milli' => 1500, ...$line]],
        ]);
    }

    private function latest(): QuoteVersion
    {
        return $this->inTenant(fn () => QuoteVersion::orderByDesc('number')->firstOrFail());
    }

    private function ticketStatus(): TicketStatus
    {
        return $this->inTenant(fn () => Ticket::findOrFail($this->ticket->id)->status);
    }

    private function send(): void
    {
        $this->actingAs($this->admin)->post("/quotes/versions/{$this->latest()->id}/send")->assertSessionHasNoErrors();
    }

    private function clientDecides(bool $accept)
    {
        auth()->logout();
        $this->get(URL::temporarySignedRoute('client.access', now()->addHour(), ['tenant' => 'ataaba', 'ticket' => $this->ticket->id]));

        return $this->post("/ataaba/suivi/dossiers/{$this->ticket->id}/devis/{$this->latest()->id}", ['accept' => $accept]);
    }

    public function test_amounts_are_exact_integers(): void
    {
        $this->assertSame(['gross' => 15000, 'discount' => 1500, 'net' => 13500, 'tax' => 2430], Money::line(1500, 10000, 1000, 1800));
        $this->assertSame(1, Money::line(500, 1)['net']);

        $this->draft()->assertSessionHasNoErrors();
        $version = $this->latest();
        $this->assertSame([15000, 2700, 17700], [$version->subtotal, $version->tax_total, $version->total]);
    }

    public function test_a_discount_or_a_lower_price_needs_the_right(): void
    {
        $desk = $this->member(Role::Assistant);

        $this->draft(['discount_bps' => 1000], $desk)->assertForbidden();
        $this->draft(['unit_price' => 1], $desk)->assertForbidden();
        $this->draft([], $desk)->assertSessionHasNoErrors();
    }

    public function test_refuse_revise_accept_then_amend(): void
    {
        $this->draft();
        $this->send();
        $this->clientDecides(false)->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::QuoteRefused, $this->ticketStatus());

        $this->draft(['quantity_milli' => 1000]);
        $this->assertSame(2, $this->latest()->number);
        $this->send();
        $this->clientDecides(true)->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::QuoteAccepted, $this->ticketStatus());

        // Avenant envoyé : les travaux attendent la réponse.
        $this->draft(['quantity_milli' => 3000]);
        $this->send();
        $this->assertSame(TicketStatus::QuotePending, $this->ticketStatus());
        $this->actingAs($this->admin)->post("/tickets/{$this->ticket->id}/transition", [
            'status' => 'en_intervention', 'version' => $this->inTenant(fn () => Ticket::findOrFail($this->ticket->id)->version),
        ])->assertSessionHasErrors('status');

        $this->actingAs($this->admin)->post("/quotes/versions/{$this->latest()->id}/decision", ['accept' => true])
            ->assertSessionHasErrors('signature');
        $this->actingAs($this->admin)->post("/quotes/versions/{$this->latest()->id}/decision", ['accept' => true, 'signature' => $this->signature()])
            ->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame(['refused', 'superseded', 'accepted'], QuoteVersion::orderBy('number')->pluck('status')->all()));
    }

    public function test_an_expired_or_already_answered_quote_cannot_be_accepted(): void
    {
        $this->draft();
        $this->send();
        $this->travel(31)->days();
        $this->clientDecides(true)->assertSessionHasErrors('quote');
        $this->clientDecides(false)->assertSessionHasNoErrors();
        $this->clientDecides(true)->assertSessionHasErrors('quote');
    }

    public function test_drafts_stay_hidden_from_the_client(): void
    {
        $this->draft();
        auth()->logout();
        $this->get(URL::temporarySignedRoute('client.access', now()->addHour(), ['tenant' => 'ataaba', 'ticket' => $this->ticket->id]));

        $this->get("/ataaba/suivi/dossiers/{$this->ticket->id}")->assertInertia(fn ($page) => $page->where('ticket.quote', null));
        $this->get("/ataaba/suivi/dossiers/{$this->ticket->id}/devis/{$this->latest()->id}/pdf")->assertNotFound();

        $pdf = $this->actingAs($this->admin)->get("/quotes/versions/{$this->latest()->id}/pdf")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }
}
