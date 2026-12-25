<?php

namespace Tests\Feature\Tickets;

use App\Domains\Diagnostics\Models\DiagnosticRevision;
use App\Domains\Identity\Enums\Role;
use App\Domains\Reception\Models\Reception;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class ReceptionTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        Storage::fake('local');
    }

    private function force(Ticket $ticket, TicketStatus $status): void
    {
        $this->inTenant(fn () => Ticket::findOrFail($ticket->id)->forceFill(['status' => $status])->save());
    }

    public function test_deposit_needs_a_signature_and_produces_a_pdf(): void
    {
        $ticket = $this->ticket();
        $desk = $this->member(Role::Assistant);
        $url = "/tickets/{$ticket->id}/reception";

        $this->actingAs($desk)->post($url, ['condition' => 'Rayé', 'signature' => 'data:image/png;base64,abc'])->assertSessionHasErrors('signature');
        $this->actingAs($desk)->post($url, ['condition' => 'Rayé', 'signature' => $this->signature()])->assertSessionHasNoErrors();
        $this->actingAs($desk)->post($url, ['condition' => 'Rayé', 'signature' => $this->signature()])->assertSessionHasErrors('ticket');

        foreach (['', '?label=1'] as $variant) {
            $pdf = $this->actingAs($desk)->get("{$url}/pdf{$variant}")->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }
    }

    public function test_a_device_is_returned_against_signature_before_closing(): void
    {
        $ticket = $this->ticket();
        $admin = $this->member(Role::Admin);
        $this->actingAs($admin)->post("/tickets/{$ticket->id}/reception", ['condition' => 'ok', 'signature' => $this->signature()]);
        $handover = ['recipient_name' => 'Fatou', 'signature' => $this->signature()];

        $this->actingAs($admin)->post("/tickets/{$ticket->id}/handover", $handover)->assertSessionHasErrors('ticket');

        $this->force($ticket, TicketStatus::Unrepairable);
        $this->actingAs($admin)->post("/tickets/{$ticket->id}/transition", ['status' => 'cloturee', 'version' => 1])->assertSessionHasErrors('status');

        $this->force($ticket, TicketStatus::Ready);
        $this->actingAs($admin)->post("/tickets/{$ticket->id}/handover", $handover)->assertSessionHasNoErrors();

        $this->inTenant(function () use ($ticket) {
            $this->assertSame(TicketStatus::Delivered, Ticket::findOrFail($ticket->id)->status);
            $this->assertNotNull(Reception::sole()->returned_at);
        });

        // Retour sous garantie : nouveau dépôt possible.
        $this->force($ticket, TicketStatus::Reopened);
        $this->actingAs($admin)->post("/tickets/{$ticket->id}/reception", ['condition' => 'retour', 'signature' => $this->signature()])
            ->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame(2, Reception::count()));
    }

    public function test_diagnostic_keeps_every_revision_and_waits_for_its_step(): void
    {
        $ticket = $this->ticket();
        $admin = $this->member(Role::Admin);
        $put = fn (string $text) => $this->actingAs($admin)->put("/tickets/{$ticket->id}/diagnostic", ['findings' => $text, 'fee' => 2000]);

        $put('Trop tôt')->assertSessionHasErrors('ticket');
        $this->force($ticket, TicketStatus::Diagnosis);
        $put('Alimentation HS')->assertSessionHasNoErrors();
        $put('Carte mère HS')->assertSessionHasNoErrors();

        $this->inTenant(fn () => $this->assertSame(2, DiagnosticRevision::count()));
    }
}
