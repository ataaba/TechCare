<?php

namespace Tests\Feature\Tickets;

use App\Domains\Billing\Actions\IssueInvoice;
use App\Domains\Identity\Enums\Role;
use App\Domains\Quotes\Models\QuoteVersion;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Notifications\TicketNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** Phase 4 : qualification, affectation, rendez-vous, échanges et suivi client. */
class Phase4Test extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        $this->admin = $this->member(Role::Admin);
        Notification::fake();
    }

    private function fresh(): Ticket
    {
        return $this->inTenant(fn () => Ticket::sole());
    }

    private function moveTo(TicketStatus $status): void
    {
        $this->inTenant(fn () => Ticket::sole()->forceFill(['status' => $status])->save());
    }

    private function qualify(Ticket $ticket, string $priority, int $version, ?string $agency = null)
    {
        return $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/qualify", [
            'priority' => $priority, 'category_id' => $this->category->id, 'agency_id' => $agency ?? $this->agency->id,
            'service_mode' => 'atelier', 'version' => $version,
        ]);
    }

    private function asClient(Ticket $ticket): string
    {
        $this->withSession(["client_tickets.{$ticket->id}" => now()->addHour()->getTimestamp()]);

        return "/{$this->tenant->slug}/suivi/dossiers/{$ticket->id}";
    }

    public function test_a_wrong_priority_can_be_corrected_without_restarting_the_deadline(): void
    {
        $ticket = $this->ticket();
        $this->freezeSecond();
        $this->qualify($ticket, 'basse', 1)->assertSessionHasNoErrors();
        $qualifiedAt = now();

        $this->travel(2)->hours();
        $this->qualify($ticket, 'urgente', 2)->assertSessionHasNoErrors();

        $updated = $this->fresh();
        $this->assertTrue($updated->getAttribute('due_at')->equalTo($qualifiedAt->addHours(8)));
        $this->assertSame([TicketStatus::Qualified, 3], [$updated->status, $updated->version]);

        // Écran périmé, puis dossier terminé.
        $this->qualify($ticket, 'haute', 2)->assertSessionHasErrors('status');
        $this->moveTo(TicketStatus::Closed);
        $this->qualify($ticket, 'haute', 3)->assertSessionHasErrors('status');
    }

    public function test_the_appointment_can_be_cancelled_and_is_refused_on_a_finished_file(): void
    {
        $ticket = $this->ticket();
        $url = "/tickets/{$ticket->id}/appointment";

        $this->actingAs($this->admin)->post($url, ['appointment_at' => '2000-01-01 10:00'])->assertSessionHasErrors('appointment_at');
        $this->actingAs($this->admin)->post($url, ['appointment_at' => '2030-01-01 10:00'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post($url, ['appointment_at' => null])->assertSessionHasNoErrors();
        $this->assertNull($this->fresh()->appointment_at);

        $this->moveTo(TicketStatus::Cancelled);
        $this->actingAs($this->admin)->post($url, ['appointment_at' => '2030-01-01 10:00'])->assertSessionHasErrors('appointment_at');
    }

    public function test_a_public_reply_warns_the_client_and_unanswered_messages_stand_out(): void
    {
        $ticket = $this->ticket();
        $this->post($this->asClient($ticket).'/messages', ['body' => 'Des nouvelles ?'])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get('/tickets?awaiting_reply=1')->assertInertia(fn ($page) => $page
            ->has('tickets.data', 1)->where('tickets.data.0.awaiting_reply', true));

        $count = fn () => Notification::sent(new AnonymousNotifiable, TicketNotification::class,
            fn (TicketNotification $n) => $n->event === 'message')->count();

        $url = "/tickets/{$ticket->id}/messages";
        $this->actingAs($this->admin)->post($url, ['body' => 'Note', 'is_internal' => true]);
        $this->assertSame(0, $count());
        $this->actingAs($this->admin)->get('/tickets?awaiting_reply=1')->assertInertia(fn ($page) => $page->has('tickets.data', 1));

        $this->actingAs($this->admin)->post($url, ['body' => 'Demain.', 'is_internal' => false])->assertSessionHasNoErrors();
        $this->assertSame(1, $count());
        $this->actingAs($this->admin)->get('/tickets?awaiting_reply=1')->assertInertia(fn ($page) => $page->has('tickets.data', 0));
    }

    public function test_a_client_can_answer_a_quote_while_the_file_waits_for_them(): void
    {
        $ticket = $this->ticket();
        $this->moveTo(TicketStatus::Diagnosis);
        $this->actingAs($this->admin)->put("/tickets/{$ticket->id}/quote", [
            'lines' => [['description' => 'Pièce', 'quantity_milli' => 1000, 'unit_price' => 1000]],
        ])->assertSessionHasNoErrors();
        $version = $this->inTenant(fn () => QuoteVersion::sole());
        $this->actingAs($this->admin)->post("/quotes/versions/{$version->id}/send")->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/transition", [
            'status' => TicketStatus::WaitingCustomer->value, 'version' => $this->fresh()->version,
        ])->assertSessionHasNoErrors();
        auth()->logout();

        $this->post($this->asClient($ticket)."/devis/{$version->id}", ['accept' => true])->assertSessionHasNoErrors();

        $this->assertSame(TicketStatus::QuoteAccepted, $this->fresh()->status);
    }

    public function test_the_client_sees_their_invoices_and_no_one_elses(): void
    {
        $ticket = $this->ticket();
        $other = $this->ticket(['phone' => '76 000 00 00', 'email' => 'b@example.com']);
        $this->inTenant(fn () => Ticket::findOrFail($ticket->id)->forceFill(['status' => TicketStatus::Unrepairable])->save());
        $invoice = $this->inTenant(fn () => app(IssueInvoice::class)->handle(Ticket::findOrFail($ticket->id), $this->admin, [
            ['description' => 'Diagnostic', 'quantity_milli' => 1000, 'unit_price' => 2000],
        ]));

        $base = $this->asClient($ticket);
        $this->get($base)->assertInertia(fn ($page) => $page
            ->where('ticket.invoices.0.reference', $invoice->reference)->where('ticket.balance_due', $invoice->total));
        $this->get("{$base}/factures/{$invoice->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->get($this->asClient($other)."/factures/{$invoice->id}/pdf")->assertNotFound();
        $this->flushSession();
        $this->get("{$base}/factures/{$invoice->id}/pdf")->assertNotFound();
    }

    public function test_changing_the_case_of_the_reference_does_not_reset_the_code_limit(): void
    {
        $url = "/{$this->tenant->slug}/suivi/code";

        // Dix demandes par heure et par dossier, quelle que soit la casse ou l'adresse IP.
        foreach (range(1, 10) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->post($url, ['reference' => $i % 2 ? 'TK-2026-00001' : 'tk-2026-00001', 'phone' => '771234567'])
                ->assertRedirect();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->post($url, ['reference' => ' Tk-2026-00001 ', 'phone' => '771234567'])->assertTooManyRequests();
    }
}
