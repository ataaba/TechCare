<?php

namespace Tests\Feature\Platform;

use App\Domains\Identity\Enums\Role;
use App\Domains\Platform\Models\Plan;
use App\Domains\Platform\Models\SaasInvoice;
use App\Domains\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class PlatformTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private User $admin;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        $this->admin = $this->member(Role::Admin);
        $this->platform = new User(['name' => 'Plateforme', 'email' => 'root@example.com', 'password' => 'password']);
        $this->platform->is_super_admin = true;
        $this->platform->email_verified_at = now();
        $this->platform->two_factor_confirmed_at = now();
        $this->platform->save();
    }

    private function subscribe(string $code): void
    {
        $this->tenant->forceFill(['plan_id' => Plan::where('code', $code)->firstOrFail()->id])->save();
    }

    public function test_signup_is_closed_by_default_and_opens_a_trial_when_enabled(): void
    {
        Notification::fake();
        $form = ['name' => 'Nouveau SAV', 'slug' => 'nouveau', 'admin_name' => 'Awa', 'admin_email' => 'awa@nouveau.sn', 'plan' => 'pro', 'terms' => true];
        $this->post('/inscription', $form)->assertNotFound();

        config(['techcare.signup.enabled' => true]);
        $this->post('/inscription', [...$form, 'slug' => 'platform'])->assertSessionHasErrors('slug');
        $this->post('/inscription', $form)->assertSessionHasNoErrors();

        $tenant = Tenant::where('slug', 'nouveau')->firstOrFail();
        $this->assertNotNull($tenant->getAttribute('plan_id'));
        $this->assertNotNull($tenant->getAttribute('trial_ends_at'));
    }

    public function test_the_plan_limits_users_agencies_and_features(): void
    {
        $this->subscribe('starter');
        $user = ['name' => 'Moussa', 'role' => 'technicien', 'agencies' => [$this->agency->id]];

        $this->actingAs($this->admin)->post('/users', [...$user, 'email' => 'un@example.com'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/users', [...$user, 'email' => 'deux@example.com'])->assertSessionHasErrors('email');
        $this->actingAs($this->admin)->post('/agencies', ['name' => 'Thiès', 'code' => 'TH'])->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->get('/stock')->assertForbidden();
        $this->actingAs($this->admin)->get('/contracts')->assertForbidden();

        $this->actingAs($this->admin)->post('/subscription', ['plan' => 'business'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get('/stock')->assertOk();
        $this->actingAs($this->admin)->post('/agencies', ['name' => 'Thiès', 'code' => 'TH'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/subscription', ['plan' => 'starter'])->assertSessionHasErrors('plan');
    }

    public function test_an_unpaid_subscription_is_reminded_suspended_then_restored_by_payment(): void
    {
        Notification::fake();
        $this->travelTo('2027-03-01 09:00:00');
        $this->subscribe('pro');
        $this->tenant->forceFill(['trial_ends_at' => '2027-03-05'])->save();

        $this->artisan('saas:run');
        $this->artisan('saas:run');
        $invoice = SaasInvoice::sole();
        $this->assertSame([10000, '2027-03-05'], [$invoice->amount, $invoice->period_start->toDateString()]);

        $this->travelTo('2027-03-20 09:00:00');
        $this->artisan('saas:run');
        $this->assertNotNull($this->tenant->refresh()->getAttribute('suspended_at'));

        // Lecture possible, saisie bloquée, y compris pour le public.
        $ticket = $this->ticket();
        $this->actingAs($this->admin->fresh())->get("/tickets/{$ticket->id}")->assertOk();
        $this->actingAs($this->admin->fresh())->post("/tickets/{$ticket->id}/messages", ['body' => 'x', 'is_internal' => true])->assertForbidden();
        auth()->logout();
        $this->post("/{$this->tenant->slug}/demande", $this->requestData())->assertForbidden();

        $this->actingAs($this->platform)->post("/platform/invoices/{$invoice->id}/payment", ['method' => 'wave'])->assertSessionHasNoErrors();
        $this->tenant->refresh();
        $this->assertNull($this->tenant->getAttribute('suspended_at'));
        $this->assertStringStartsWith('2027-04-04', (string) $this->tenant->getAttribute('paid_until'));
    }

    public function test_the_console_is_reserved_to_the_platform_and_shows_volumes(): void
    {
        $this->ticket();
        $this->actingAs($this->admin)->get('/platform')->assertNotFound();

        $page = $this->actingAs($this->platform)->get('/platform')->assertOk()->viewData('page');
        $row = collect($page['props']['tenants'])->firstWhere('id', $this->tenant->id);
        $this->assertSame(1, $row['tickets_30_days']);
        // Le superadministrateur n'a pas accès aux écrans métier.
        $this->actingAs($this->platform)->get('/tickets')->assertForbidden();
    }

    public function test_support_reads_only_while_the_company_allows_it(): void
    {
        $ticket = $this->ticket();
        $url = "/platform/tenants/{$this->tenant->id}/support/tickets";
        $this->actingAs($this->platform)->getJson($url)->assertForbidden();

        $this->actingAs($this->admin)->post('/support-access', ['reason' => 'Bug devis', 'hours' => 2])->assertSessionHasNoErrors();
        $this->actingAs($this->platform)->getJson($url)->assertOk()->assertJsonPath('data.0.id', $ticket->id);
        $this->actingAs($this->platform)->getJson("{$url}/{$ticket->id}")->assertOk()->assertJsonPath('data.reference', $ticket->reference);
        $this->inTenant(fn () => $this->assertSame(2, DB::table('activity_log')->where('description', 'support_access')->count()));

        $this->travel(3)->hours();
        $this->actingAs($this->platform)->getJson($url)->assertForbidden();
    }

    public function test_each_person_sees_and_closes_their_own_sessions(): void
    {
        DB::table('sessions')->insert(['id' => 'ailleurs', 'user_id' => $this->admin->id, 'ip_address' => '1.2.3.4', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        $page = $this->actingAs($this->admin)->get('/settings/sessions')->assertOk()->viewData('page');
        $key = hash('sha256', 'ailleurs');
        $this->assertContains($key, collect($page['props']['sessions'])->pluck('key')->all());
        $this->assertStringNotContainsString('ailleurs', (string) json_encode($page['props']['sessions']));

        $this->actingAs($this->member(Role::Technician))->delete("/settings/sessions/{$key}")->assertNotFound();
        $this->actingAs($this->admin)->delete("/settings/sessions/{$key}")->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('sessions')->where('id', 'ailleurs')->count());
        $this->actingAs($this->admin)->delete('/settings/sessions', ['password' => 'faux'])->assertSessionHasErrors('password');
    }
}
