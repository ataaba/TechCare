<?php

namespace Tests\Feature\Tickets;

use App\Domains\Identity\Enums\Role;
use App\Domains\Quotes\Models\QuoteVersion;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** Phase 6 : validité, contenu montré au client, révision en attente et preuve d'acceptation. */
class Phase6Test extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private User $admin;

    private Ticket $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        Storage::fake('local');
        Notification::fake();
        $this->admin = $this->member(Role::Admin);
        $this->file = $this->ticket();
        $this->inTenant(fn () => Ticket::findOrFail($this->file->id)->forceFill(['status' => TicketStatus::Diagnosis])->save());
        $this->tenant->update(['settings' => ['quote_validity_days' => 10, 'documents' => ['quote_terms' => 'Acompte de 50 %.']]]);
    }

    /** @param  array<string, mixed>  $terms */
    private function draft(array $terms = [])
    {
        return $this->actingAs($this->admin)->put("/tickets/{$this->file->id}/quote", [
            'lines' => [['description' => 'Pièce', 'quantity_milli' => 1000, 'unit_price' => 1000]], ...$terms,
        ])->assertSessionHasNoErrors();
    }

    private function latest(): QuoteVersion
    {
        return $this->inTenant(fn () => QuoteVersion::orderByDesc('number')->firstOrFail());
    }

    private function send(): void
    {
        $this->actingAs($this->admin)->post("/quotes/versions/{$this->latest()->id}/send")->assertSessionHasNoErrors();
    }

    private function wait(): void
    {
        $version = $this->inTenant(fn () => Ticket::findOrFail($this->file->id)->version);
        $this->actingAs($this->admin)->post("/tickets/{$this->file->id}/transition", [
            'status' => TicketStatus::WaitingCustomer->value, 'version' => $version,
        ])->assertSessionHasNoErrors();
    }

    private function clientSeesQuote(callable $check): void
    {
        auth()->logout();
        $this->withSession(["client_tickets.{$this->file->id}" => now()->addYear()->getTimestamp()])
            ->get("/{$this->tenant->slug}/suivi/dossiers/{$this->file->id}")
            ->assertInertia(fn ($page) => $check($page));
    }

    public function test_validity_starts_when_the_quote_is_sent(): void
    {
        $this->draft();
        $this->travel(40)->days();
        $this->send();

        $this->assertSame(now($this->tenant->timezone)->addDays(10)->toDateString(), $this->latest()->valid_until?->toDateString());
    }

    public function test_the_client_reads_terms_and_delay_before_answering(): void
    {
        $this->draft(['delay_days' => 3]);
        $this->send();

        $this->clientSeesQuote(fn ($page) => $page->where('ticket.quote.conditions', 'Acompte de 50 %.')
            ->where('ticket.quote.delay_days', 3)->where('ticket.quote.subtotal', 1000)
            ->where('ticket.quote.can_answer', true)->where('ticket.quote.expired', false));

        $this->travel(11)->days();
        $this->clientSeesQuote(fn ($page) => $page->where('ticket.quote.expired', true));
    }

    public function test_conditions_can_be_left_empty_on_purpose(): void
    {
        $this->draft(['conditions' => '']);

        $this->assertNull($this->latest()->getAttribute('conditions'));
    }

    public function test_a_quote_can_be_revised_while_waiting_for_the_client(): void
    {
        $this->draft();
        $this->send();
        $this->wait();

        $this->draft();
        $this->send();

        $this->assertSame(2, $this->latest()->getAttribute('number'));
        $this->inTenant(fn () => $this->assertSame(TicketStatus::QuotePending, Ticket::findOrFail($this->file->id)->status));
    }

    public function test_the_accepted_quote_document_carries_the_proof(): void
    {
        $this->draft();
        $this->send();
        $id = $this->latest()->id;
        $this->actingAs($this->admin)->post("/quotes/versions/{$id}/decision", ['accept' => true, 'signature' => $this->signature()])
            ->assertSessionHasNoErrors();

        $pdf = $this->actingAs($this->admin)->get("/quotes/versions/{$id}/pdf")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAs($this->admin)->get("/tickets/{$this->file->id}")->assertInertia(fn ($page) => $page
            ->where('quote.versions.0.status', 'accepted')->has('quote.versions.0.lines', 1)
            ->missing('quote.versions.0.signature_path')->has('taxes')->has('catalogItems'));
    }
}
