<?php

namespace Tests\Feature\Api;

use App\Domains\Api\ClientToken;
use App\Domains\Identity\Actions\RevokeSessions;
use App\Domains\Identity\Enums\Role;
use App\Domains\Quotes\Actions\SaveQuoteDraft;
use App\Domains\Quotes\Actions\SendQuote;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        config(['techcare.require_admin_two_factor' => false]);
    }

    private function token(User $user): string
    {
        // Les comptes de test « ont » la double authentification mais sans secret : on la retire.
        $this->inTenant(fn () => $user->forceFill(['two_factor_confirmed_at' => null])->save());
        Auth::forgetGuards();
        $token = $this->postJson('/v1/auth/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'test'])
            ->assertCreated()->json('token');

        return $token;
    }

    /** Chaque appel repart sans authentification mémorisée. */
    private function api(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    public function test_tokens_are_issued_and_revoked(): void
    {
        $admin = $this->member(Role::Admin);
        $this->postJson('/v1/auth/token', ['email' => $admin->email, 'password' => 'faux', 'device_name' => 'x'])->assertJsonValidationErrors('email');
        $this->getJson('/v1/tickets')->assertUnauthorized();

        $token = $this->token($admin);
        $this->api($token)->getJson('/v1/tickets')->assertOk();
        $this->api($token)->deleteJson('/v1/auth/token')->assertNoContent();
        $this->api($token)->getJson('/v1/tickets')->assertUnauthorized();

        $token = $this->token($admin);
        $this->inTenant(fn () => app(RevokeSessions::class)->handle($admin));
        $this->api($token)->getJson('/v1/tickets')->assertUnauthorized();
    }

    public function test_an_administrator_without_second_factor_gets_no_token(): void
    {
        $admin = $this->member(Role::Admin);
        config(['techcare.require_admin_two_factor' => true]);
        $this->inTenant(fn () => $admin->forceFill(['two_factor_confirmed_at' => null])->save());

        $this->postJson('/v1/auth/token', ['email' => $admin->email, 'password' => 'password', 'device_name' => 'x'])->assertForbidden();
    }

    public function test_a_second_factor_is_required_when_enabled(): void
    {
        $user = $this->member(Role::Admin);
        $this->inTenant(fn () => $user->forceFill([
            'two_factor_secret' => encrypt('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'), 'two_factor_recovery_codes' => encrypt(json_encode(['code-de-secours'])),
        ])->save());
        $login = ['email' => $user->email, 'password' => 'password', 'device_name' => 'x'];

        $this->postJson('/v1/auth/token', $login)->assertJsonValidationErrors('code');
        $this->postJson('/v1/auth/token', [...$login, 'code' => 'code-de-secours'])->assertCreated();
        // Un code de secours ne sert qu'une fois.
        $this->postJson('/v1/auth/token', [...$login, 'code' => 'code-de-secours'])->assertJsonValidationErrors('code');
    }

    public function test_a_disabled_account_loses_access(): void
    {
        $admin = $this->member(Role::Admin);
        $token = $this->token($admin);
        $this->inTenant(fn () => $admin->forceFill(['is_active' => false])->save());

        $this->api($token)->getJson('/v1/tickets')->assertForbidden();
    }

    public function test_a_request_is_followed_and_processed_through_the_api(): void
    {
        $agency = $this->inTenant(fn () => Agency::first() ?? Agency::factory()->create());
        $created = $this->postJson("/v1/public/{$this->tenant->slug}/requests", $this->requestData(['agency_id' => $agency->id]))
            ->assertCreated()->assertJsonPath('status', 'recue')->json();
        $client = $created['client_token'];

        $this->api($client)->getJson("/v1/client/tickets/{$created['id']}")->assertOk()->assertJsonPath('data.reference', $created['reference']);
        // Un jeton client n'ouvre aucune route du personnel.
        $this->api($client)->getJson('/v1/tickets')->assertUnauthorized();
        $other = $this->ticket(['phone' => '77 999 00 00']);
        $this->api($client)->getJson("/v1/client/tickets/{$other->id}")->assertNotFound();

        $staff = $this->token($this->member(Role::Admin));
        $this->api($staff)->getJson('/v1/tickets?per_page=1')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');
        $this->api($staff)->postJson("/v1/tickets/{$created['id']}/transition", ['status' => 'prete', 'version' => 1])->assertForbidden();
        $this->api($staff)->postJson("/v1/tickets/{$created['id']}/transition", ['status' => 'annulee', 'version' => 1, 'reason' => 'Doublon'])
            ->assertOk()->assertJsonPath('data.status', 'annulee');

        // Frais sur un dossier annulé : facture puis paiement, sans doublon au renvoi.
        $invoice = $this->api($staff)->postJson('/v1/invoices', ['ticket_id' => $created['id'], 'lines' => [['description' => 'Diagnostic', 'quantity_milli' => 1000, 'unit_price' => 5000]]])
            ->assertCreated()->assertJsonPath('data.total', 5000);
        $this->assertNotEmpty($invoice->json('data.reference'));
        $payment = ['ticket_id' => $created['id'], 'amount' => 5000, 'method' => 'wave', 'external_reference' => 'W-1'];
        $key = '0b6a3c1e-8d2f-4a3b-9c1d-2e3f4a5b6c7d';
        $first = $this->api($staff)->withHeader('Idempotency-Key', $key)->postJson('/v1/payments', $payment)->assertCreated()->json('data.id');
        $this->api($staff)->withHeader('Idempotency-Key', $key)->postJson('/v1/payments', $payment)->assertOk()->assertJsonPath('data.id', $first);
    }

    public function test_the_client_accepts_the_quote_with_the_client_token(): void
    {
        $admin = $this->member(Role::Admin);
        $ticket = $this->ticket();
        $version = $this->inTenant(function () use ($ticket, $admin) {
            $ticket->forceFill(['status' => TicketStatus::Diagnosis])->save();
            $version = app(SaveQuoteDraft::class)->handle($ticket, [['description' => 'Écran', 'quantity_milli' => 1000, 'unit_price' => 20000]], ['delay_days' => 2], $admin);
            app(SendQuote::class)->handle($version, $admin);

            return $version;
        });
        $token = $this->inTenant(fn () => ClientToken::issue($ticket));
        $stranger = $this->inTenant(fn () => ClientToken::issue($this->ticket(['phone' => '77 999 00 00'])));

        $this->api($stranger)->postJson("/v1/quotes/{$version->id}/accept")->assertNotFound();
        $this->api($this->token($admin))->postJson("/v1/quotes/{$version->id}/accept")->assertJsonValidationErrors('signature');
        $this->api($token)->postJson("/v1/quotes/{$version->id}/accept")->assertOk()->assertJsonPath('data.status', 'accepted');

        $this->travel(3)->hours();
        $this->api($token)->getJson("/v1/client/tickets/{$ticket->id}")->assertUnauthorized();
    }

    public function test_no_api_route_reaches_another_tenant(): void
    {
        $admin = $this->member(Role::Admin);
        $ticket = $this->ticket();
        $version = $this->inTenant(function () use ($ticket, $admin) {
            $ticket->forceFill(['status' => TicketStatus::Diagnosis])->save();

            return app(SaveQuoteDraft::class)->handle($ticket, [['description' => 'x', 'quantity_milli' => 1000, 'unit_price' => 1]], [], $admin);
        });
        $other = Tenant::factory()->create();
        $token = $this->token($this->member(Role::Admin, $other));
        $ids = ['ticket' => $ticket->id, 'version' => $version->id];
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'v1/') || ! in_array('api.auth:staff', $route->gatherMiddleware(), true) && ! in_array('api.auth:any', $route->gatherMiddleware(), true) || $route->parameterNames() === []) {
                continue;
            }

            $uri = $route->uri();

            foreach ($route->parameterNames() as $name) {
                $uri = str_replace('{'.$name.'}', $ids[$name], $uri);
            }

            $this->api($token)->json($route->methods()[0], "/{$uri}")->assertNotFound();
            $checked++;
        }

        $this->assertSame(5, $checked);
        $this->api($token)->postJson('/v1/invoices', ['ticket_id' => $ticket->id])->assertJsonValidationErrors('ticket_id');
        $this->api($token)->getJson('/v1/tickets')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_the_openapi_document_describes_the_routes(): void
    {
        Gate::define('viewApiDocs', fn (?User $user = null) => true);

        $paths = $this->getJson('/docs/api.json')->assertOk()->json('paths');

        foreach (['/auth/token', '/tickets', '/tickets/{ticket}/assign', '/payments', '/public/{tenant}/requests'] as $path) {
            $this->assertArrayHasKey($path, $paths);
        }
    }
}
