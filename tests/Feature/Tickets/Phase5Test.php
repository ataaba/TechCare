<?php

namespace Tests\Feature\Tickets;

use App\Domains\Customers\Models\Equipment;
use App\Domains\Diagnostics\Models\DiagnosticRevision;
use App\Domains\Identity\Enums\Role;
use App\Domains\Tickets\Actions\ClientOtp;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** Phase 5 : dépôt, restitution, registre des transferts et diagnostic. */
class Phase5Test extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        Storage::fake('local');
        $this->admin = $this->member(Role::Admin);
    }

    private function force(Ticket $ticket, TicketStatus $status): void
    {
        $this->inTenant(fn () => Ticket::findOrFail($ticket->id)->forceFill(['status' => $status])->save());
    }

    private function deposit(Ticket $ticket, array $data = [])
    {
        return $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/reception",
            ['condition' => 'Rayé', 'signature' => $this->signature(), ...$data])->assertSessionHasNoErrors();
    }

    public function test_the_serial_read_at_deposit_completes_the_device(): void
    {
        $withDevice = $this->ticket(['brand' => 'HP']);
        $without = $this->ticket();

        $this->deposit($withDevice, ['serial_number' => 'SN-1']);
        $this->deposit($without, ['serial_number' => 'SN-2']);

        $this->inTenant(function () use ($without) {
            $this->assertSame(['SN-1', 'SN-2'], Equipment::orderBy('serial_number')->pluck('serial_number')->all());
            $this->assertNotNull(Ticket::findOrFail($without->id)->getAttribute('equipment_id'));
        });
    }

    public function test_the_return_has_its_own_proof_document(): void
    {
        $ticket = $this->ticket();
        $url = "/tickets/{$ticket->id}/handover";
        $this->deposit($ticket);
        $this->actingAs($this->admin)->get("{$url}/pdf")->assertNotFound();

        $this->force($ticket, TicketStatus::Ready);
        $this->actingAs($this->admin)->post($url, ['recipient_name' => 'Fatou', 'signature' => $this->signature()])->assertSessionHasNoErrors();

        $pdf = $this->actingAs($this->admin)->get("{$url}/pdf")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAs($this->admin)->get("/tickets/{$ticket->id}")->assertInertia(fn ($page) => $page
            ->has('receptions', 1)->has('handovers', 1)->missing('receptions.0.signature_path'));
    }

    public function test_the_transfer_register_needs_a_deposited_device(): void
    {
        $ticket = $this->ticket();
        $url = "/tickets/{$ticket->id}/custody";
        $move = ['from_location' => 'Accueil', 'to_location' => 'Atelier'];

        $this->actingAs($this->admin)->post($url, $move)->assertSessionHasErrors('ticket');
        $this->deposit($ticket);
        $this->actingAs($this->admin)->post($url, $move)->assertSessionHasNoErrors();
        $this->actingAs($this->member(Role::Cashier))->post($url, $move)->assertForbidden();
        $this->actingAs($this->admin)->get("/tickets/{$ticket->id}")->assertInertia(fn ($page) => $page->has('custodyTransfers', 1));
    }

    public function test_each_diagnostic_revision_keeps_the_whole_state(): void
    {
        $ticket = $this->ticket();
        $this->force($ticket, TicketStatus::Diagnosis);
        $url = "/tickets/{$ticket->id}/diagnostic";

        $this->actingAs($this->admin)->put($url, ['findings' => 'A', 'risks' => 'Perte de données'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put($url, ['findings' => 'B'])->assertSessionHasNoErrors();

        $last = $this->inTenant(fn () => DiagnosticRevision::latest('id')->first()->getAttribute('snapshot'));
        $this->assertSame(['B', 'Perte de données'], [$last['findings'], $last['risks']]);
        $this->actingAs($this->admin)->get("/tickets/{$ticket->id}")->assertInertia(fn ($page) => $page
            ->where('diagnostic.findings', 'B')->has('diagnosticRevisions', 2));
    }

    public function test_the_scanned_reference_prefills_the_tracking_form(): void
    {
        $this->get("/{$this->tenant->slug}/suivi?ref=TK-2026-00001")->assertInertia(fn ($page) => $page->where('reference', 'TK-2026-00001'));
    }

    public function test_the_audit_log_holds_no_code_nor_signature_path(): void
    {
        Notification::fake();
        $ticket = $this->ticket();
        $this->inTenant(fn () => app(ClientOtp::class)->request($ticket->reference, $ticket->contact_phone));
        $this->deposit($ticket);

        $logged = $this->inTenant(fn () => Activity::all()->toJson());
        $this->assertStringNotContainsString('code_hash', $logged);
        $this->assertStringNotContainsString('signature_path', $logged);
    }
}
