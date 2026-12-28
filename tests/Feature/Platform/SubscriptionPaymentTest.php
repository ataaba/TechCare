<?php

namespace Tests\Feature\Platform;

use App\Domains\Identity\Enums\Role;
use App\Domains\Platform\Models\Plan;
use App\Domains\Platform\Models\SaasCheckout;
use App\Domains\Platform\Models\SaasInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class SubscriptionPaymentTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private User $admin;

    private SaasInvoice $invoice;

    /** @var array<string, mixed> État renvoyé par le faux DexPay. */
    private array $session = ['status' => 'initiated', 'amount' => 10000];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        $this->admin = $this->member(Role::Admin);
        config(['techcare.dexpay.public_key' => 'pk_test_x', 'techcare.dexpay.secret_key' => 'sk_test_x', 'techcare.dexpay.base_url' => null]);
        $this->tenant->forceFill([
            'plan_id' => Plan::where('code', 'pro')->firstOrFail()->id,
            'suspended_at' => now(), 'suspension_reason' => 'impayé',
        ])->save();
        $this->invoice = SaasInvoice::create([
            'tenant_id' => $this->tenant->id, 'reference' => 'AB-2026-00001', 'plan_code' => 'pro', 'amount' => 10000,
            'period_start' => now()->subDays(20), 'period_end' => now()->addDays(10),
        ]);

        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $request->method() === 'POST'
            ? Http::response(['data' => ['payment_url' => 'https://pay.dexpay.africa/checkout/x']], 201)
            : Http::response(['data' => $this->session]));
    }

    private function pay(): SaasCheckout
    {
        $this->actingAs($this->admin)->post("/subscription/invoices/{$this->invoice->id}/checkout")
            ->assertRedirect('https://pay.dexpay.africa/checkout/x');

        return SaasCheckout::latest()->firstOrFail();
    }

    private function notify(string $reference, string $secret = 'sk_test_x'): int
    {
        $body = json_encode(['event' => 'checkout.completed', 'reference' => $reference], JSON_THROW_ON_ERROR);

        return $this->call('POST', '/v1/webhooks/dexpay', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $body, $secret),
        ], content: $body)->status();
    }

    public function test_a_suspended_company_pays_and_is_restored_once(): void
    {
        $checkout = $this->pay();
        $this->assertSame(10000, $checkout->amount);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_starts_with($r->url(), 'https://api-sandbox.dexpay.africa/')
            && $r->hasHeader('x-api-key', 'pk_test_x')
            && $r['amount'] === 10000 && $r['client_support_fee'] === false);

        // Un second clic reprend la même page de paiement.
        $this->pay();
        $this->assertSame(1, SaasCheckout::count());

        $this->session['status'] = 'completed';
        $this->assertSame(200, $this->notify($checkout->reference));
        $this->assertSame(200, $this->notify($checkout->reference));

        $this->assertSame('paid', $this->invoice->refresh()->status);
        $this->assertSame('paid', $checkout->refresh()->status);
        $this->assertNull($this->tenant->refresh()->getAttribute('suspended_at'));
    }

    public function test_a_notification_alone_never_settles_the_invoice(): void
    {
        $checkout = $this->pay();

        $this->assertSame(401, $this->notify($checkout->reference, 'autre'));
        $this->assertSame(200, $this->notify($checkout->reference));
        $this->assertSame(200, $this->notify('inconnue'));
        $this->assertSame('due', $this->invoice->refresh()->status);
    }

    public function test_a_wrong_amount_or_a_double_payment_is_held_for_review(): void
    {
        $checkout = $this->pay();
        $this->session = ['status' => 'completed', 'amount' => 100];
        $this->notify($checkout->reference);
        $this->assertSame('review', $checkout->refresh()->status);
        $this->assertSame('due', $this->invoice->refresh()->status);

        $second = $this->pay();
        $this->invoice->update(['status' => 'paid']);
        $this->session = ['status' => 'completed', 'amount' => 10000];
        $this->notify($second->reference);
        $this->assertSame('review', $second->refresh()->status);
    }

    public function test_the_return_page_and_the_hourly_check_confirm_without_notification(): void
    {
        $checkout = $this->pay();
        // Le retour fonctionne sans session, et renvoie vers la page qui, elle, exige la connexion.
        $this->app['auth']->forgetGuards();
        $this->get("/subscription/return/{$checkout->reference}")
            ->assertRedirect(config('app.url')."/subscription?retour={$checkout->reference}");
        $this->assertSame('due', $this->invoice->refresh()->status);

        $this->session['status'] = 'completed';
        $this->artisan('saas:verify')->assertSuccessful();
        $this->assertSame('paid', $this->invoice->refresh()->status);
    }

    public function test_opening_the_subscription_page_confirms_a_pending_payment(): void
    {
        config(['techcare.dexpay.callback_url' => 'https://example.com/']);
        $checkout = $this->pay();
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r['success_url'] === "https://example.com/subscription/return/{$checkout->reference}"
            && $r['webhook_url'] === 'https://example.com/v1/webhooks/dexpay');

        $this->session['status'] = 'completed';
        $this->actingAs($this->admin)->get('/subscription')->assertOk();
        $this->assertSame('paid', $this->invoice->refresh()->status);
    }

    public function test_only_the_company_administrator_can_pay_and_only_when_configured(): void
    {
        $url = "/subscription/invoices/{$this->invoice->id}/checkout";
        $this->tenant->forceFill(['suspended_at' => null])->save();
        $this->actingAs($this->member(Role::Technician))->post($url)->assertForbidden();

        config(['techcare.dexpay.secret_key' => null]);
        $this->actingAs($this->admin)->post($url)->assertNotFound();
        $this->assertSame(0, SaasCheckout::count());
    }
}
