<?php

namespace Tests\Feature\Messaging;

use App\Domains\Billing\Actions\IssueInvoice;
use App\Domains\Billing\Models\Payment;
use App\Domains\Customers\Models\Customer;
use App\Domains\Identity\Enums\Role;
use App\Domains\Messaging\Jobs\SendTextMessage;
use App\Domains\OnlinePayments\Models\OnlinePayment;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\NotificationLog;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Notifications\TicketNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class MessagingAndPaymentTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        config(['techcare.payments.secret' => 'secret-de-test']);
    }

    public function test_a_text_message_needs_both_the_preference_and_the_company_setting(): void
    {
        $ticket = $this->ticket();
        Queue::fake([SendTextMessage::class]);
        $notify = fn () => $this->inTenant(fn () => app(TicketNotifier::class)->send($ticket, 'ready'));

        $notify();
        $this->inTenant(fn () => Customer::sole()->update(['contact_preference' => 'whatsapp']));
        $notify();
        Queue::assertNothingPushed();

        $this->tenant->update(['settings' => ['messaging' => ['whatsapp' => true]]]);
        $notify();

        Queue::assertPushed(SendTextMessage::class, fn (SendTextMessage $job) => $job->channel === 'whatsapp'
            && str_contains($job->text, $ticket->reference) && ! str_contains($job->text, 'Fatou'));
        $this->inTenant(fn () => $this->assertSame(1, NotificationLog::where('channel', 'whatsapp')->count()));
    }

    /** Dossier avec 10 000 à payer en ligne. */
    private function invoiced(): Ticket
    {
        $this->tenant->update(['settings' => ['online_payment' => true]]);
        $admin = $this->member(Role::Admin);
        $ticket = $this->ticket();
        $this->inTenant(function () use ($ticket, $admin) {
            $ticket->forceFill(['status' => TicketStatus::Cancelled])->save();
            app(IssueInvoice::class)->handle($ticket, $admin, [['description' => 'Diagnostic', 'quantity_milli' => 1000, 'unit_price' => 10000]]);
        });
        $this->withSession(["client_tickets.{$ticket->id}" => now()->addHour()->getTimestamp()]);
        $this->post("/{$this->tenant->slug}/suivi/dossiers/{$ticket->id}/paiement")->assertRedirect();

        return $ticket;
    }

    private function webhook(string $reference, ?string $signature = null): TestResponse
    {
        $body = (string) json_encode(['reference' => $reference]);

        return $this->call('POST', "/v1/webhooks/payments/{$this->tenant->slug}", [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SIGNATURE' => $signature ?? hash_hmac('sha256', $body, 'secret-de-test'),
        ], $body);
    }

    public function test_an_online_payment_is_recorded_once_and_only_after_verification(): void
    {
        $this->invoiced();
        $reference = $this->inTenant(fn () => OnlinePayment::sole()->provider_reference);

        $this->webhook($reference, 'fausse')->assertUnauthorized();
        // La notification seule ne suffit pas : le prestataire dit encore « en attente ».
        $this->webhook($reference)->assertOk();
        $this->inTenant(fn () => $this->assertSame(0, Payment::count()));

        Cache::put("fake-payment:{$reference}", ['status' => 'paid', 'amount' => 10000]);
        $this->webhook($reference)->assertOk();
        $this->webhook($reference)->assertOk();

        $this->inTenant(function () {
            $payment = Payment::sole();
            $this->assertSame([10000, 'en_ligne', null], [$payment->amount, $payment->method, $payment->getAttribute('recorded_by_id')]);
            $this->assertSame('paid', OnlinePayment::sole()->status);
        });
    }

    public function test_an_unexpected_amount_is_kept_for_review(): void
    {
        $this->invoiced();
        $reference = $this->inTenant(fn () => OnlinePayment::sole()->provider_reference);
        Cache::put("fake-payment:{$reference}", ['status' => 'paid', 'amount' => 500]);

        $this->webhook($reference)->assertOk();

        $this->inTenant(fn () => $this->assertSame(['review', 0], [OnlinePayment::sole()->status, Payment::count()]));
    }
}
