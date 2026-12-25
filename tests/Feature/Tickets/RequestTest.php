<?php

namespace Tests\Feature\Tickets;

use App\Domains\Customers\Models\Customer;
use App\Domains\Identity\Enums\Role;
use App\Domains\Tickets\Models\NotificationLog;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Notifications\OtpNotification;
use App\Domains\Tickets\Notifications\TicketNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** REC-01 et CLI-04. */
class RequestTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
    }

    public function test_a_visitor_sends_a_request_without_account_or_file(): void
    {
        Notification::fake();

        $this->get('/ataaba/demande')->assertOk();
        $this->post('/ataaba/demande', $this->requestData())->assertSessionHasNoErrors()->assertRedirect();

        $ticket = $this->inTenant(fn () => Ticket::sole());
        $this->assertSame('TK-'.now()->year.'-00001', $ticket->reference);
        $this->assertSame('+221771234567', $ticket->contact_phone);
        $this->assertSame('web', $ticket->getAttribute('channel'));
        Notification::assertSentOnDemand(TicketNotification::class);
        $this->get("/ataaba/suivi/dossiers/{$ticket->id}")->assertOk();
    }

    public function test_email_consent_and_site_address_are_required(): void
    {
        $this->post('/ataaba/demande', $this->requestData(['email' => '', 'consent' => false, 'service_mode' => 'site']))
            ->assertSessionHasErrors(['email', 'consent', 'address']);

        $this->post('/ataaba/demande', $this->requestData(['website' => 'http://spam']))->assertSessionHasErrors('website');
        $this->post('/inconnue/demande', $this->requestData())->assertNotFound();
    }

    public function test_the_same_submission_creates_only_one_ticket(): void
    {
        $data = $this->requestData(['submission_id' => 'a1111111-1111-4111-8111-111111111111']);

        $this->post('/ataaba/demande', $data);
        $this->post('/ataaba/demande', $data);

        $this->inTenant(fn () => $this->assertSame(1, Ticket::count()));
    }

    public function test_a_visitor_cannot_rewrite_a_customer_nor_receive_their_messages(): void
    {
        $first = $this->ticket();
        $second = $this->ticket(['name' => 'Intrus', 'contact_name' => 'Intrus', 'email' => 'intrus@example.com']);

        $this->inTenant(function () use ($first, $second) {
            $this->assertSame($first->customer_id, $second->customer_id);
            $this->assertSame('fatou@example.com', Customer::sole()->getAttribute('email'));
            $this->assertSame('fatou@example.com', $first->fresh()->contact_email);
        });
    }

    public function test_the_front_desk_records_the_channel(): void
    {
        $this->actingAs($this->member(Role::Assistant))->post('/tickets', $this->requestData())->assertSessionHasNoErrors();

        $this->inTenant(fn () => $this->assertSame('accueil', Ticket::sole()->getAttribute('channel')));
        $this->actingAs($this->member(Role::Technician))->post('/tickets', $this->requestData())->assertForbidden();
    }

    public function test_client_access_is_limited_to_one_ticket(): void
    {
        $mine = $this->ticket();
        $other = $this->ticket(['phone' => '78 000 00 00', 'email' => 'x@example.com']);

        $this->get("/ataaba/suivi/dossiers/{$mine->id}")->assertNotFound();
        $this->get("/ataaba/suivi/acces/{$mine->id}")->assertForbidden();

        $link = URL::temporarySignedRoute('client.access', now()->addHour(), ['tenant' => 'ataaba', 'ticket' => $mine->id]);
        $this->get($link)->assertRedirect("/ataaba/suivi/dossiers/{$mine->id}");
        $this->get("/ataaba/suivi/dossiers/{$other->id}")->assertNotFound();
    }

    public function test_internal_notes_are_never_shown_to_the_client(): void
    {
        $ticket = $this->ticket();
        $admin = $this->member(Role::Admin);
        $this->actingAs($admin)->post("/tickets/{$ticket->id}/messages", ['body' => 'Secret atelier', 'is_internal' => true]);
        $this->actingAs($admin)->post("/tickets/{$ticket->id}/messages", ['body' => 'Bonjour', 'is_internal' => false]);

        $link = URL::temporarySignedRoute('client.access', now()->addHour(), ['tenant' => 'ataaba', 'ticket' => $ticket->id]);
        $this->get($link);
        $this->get("/ataaba/suivi/dossiers/{$ticket->id}")
            ->assertDontSee('Secret atelier')
            ->assertInertia(fn ($page) => $page->has('ticket.messages', 1)->missing('ticket.priority'));
    }

    public function test_the_code_opens_the_file_and_locks_after_five_tries(): void
    {
        Notification::fake();
        $ticket = $this->ticket();
        $who = ['reference' => $ticket->reference, 'phone' => '771234567'];
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->post('/ataaba/suivi/code', $who)->assertSessionHas('status');
        $this->post('/ataaba/suivi/code', ['reference' => 'TK-0000-00000', 'phone' => '771234567'])->assertSessionHas('status');
        Notification::assertSentOnDemandTimes(OtpNotification::class, 1);

        $code = null;
        Notification::assertSentOnDemand(OtpNotification::class, function (OtpNotification $n) use (&$code) {
            $code = $n->code;

            return true;
        });
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->post('/ataaba/suivi/verification', [...$who, 'code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post('/ataaba/suivi/verification', [...$who, 'code' => $code])->assertSessionHasErrors('code');

        $this->post('/ataaba/suivi/code', $who);
        $codes = [];
        Notification::assertSentOnDemand(OtpNotification::class, function (OtpNotification $n) use (&$codes) {
            $codes[] = $n->code;

            return true;
        });
        $this->post('/ataaba/suivi/verification', [...$who, 'code' => end($codes)])
            ->assertRedirect("/ataaba/suivi/dossiers/{$ticket->id}");
    }

    public function test_queued_emails_are_sent_in_the_tenant_and_logged(): void
    {
        config(['queue.default' => 'database', 'mail.default' => 'array']);

        $this->ticket();
        $this->artisan('queue:work', ['--once' => true])->run();

        $this->inTenant(fn () => $this->assertSame('sent', NotificationLog::sole()->getAttribute('status')));
    }
}
