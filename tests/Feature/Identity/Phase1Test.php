<?php

namespace Tests\Feature\Identity;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Identity\Enums\Role;
use App\Domains\Identity\Notifications\UserInvitation;
use App\Domains\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\InteractsWithTenant;
use Tests\TestCase;

class Phase1Test extends TestCase
{
    use InteractsWithTenant, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenant();
        $this->admin = $this->member(Role::Admin);
    }

    private function openSession(User $user): void
    {
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    }

    private function sessions(User $user): int
    {
        return DB::table('sessions')->where('user_id', $user->id)->count();
    }

    /** @return list<string> */
    private function audit(): array
    {
        return $this->inTenant(fn () => DB::table('activity_log')->orderBy('id')->pluck('description')->all());
    }

    /** La matrice de backend.md section 5, recopiée pour détecter tout écart. */
    public function test_the_rights_matrix(): void
    {
        $expected = [
            'admin' => array_column(Permission::cases(), 'value'),
            'operations' => ['customers.create', 'tickets.create', 'tickets.assign', 'diagnostics.write', 'work_orders.write', 'quotes.create', 'quotes.discount', 'stock.manage', 'contracts.manage', 'prospects.manage', 'quality.control'],
            'assistante' => ['customers.create', 'tickets.create', 'quotes.create', 'invoices.issue'],
            'technicien' => ['diagnostics.write', 'work_orders.write'],
            'caisse' => ['invoices.issue', 'payments.record'],
            'commercial' => ['contracts.manage', 'prospects.manage'],
        ];

        foreach (Role::cases() as $role) {
            $user = $this->member($role);
            $actual = $this->inTenant(fn () => $user->fresh()->getAllPermissions()->pluck('name')->all());
            $this->assertEqualsCanonicalizing($expected[$role->value], $actual, $role->value);
        }
    }

    public function test_only_the_admin_reaches_user_management_and_audit(): void
    {
        foreach ([Role::Operations, Role::Assistant, Role::Technician, Role::Cashier, Role::Sales] as $role) {
            $user = $this->member($role);
            $this->actingAs($user)->get('/users')->assertForbidden();
            $this->actingAs($user)->get('/audit')->assertForbidden();
            $this->actingAs($user)->delete("/users/{$this->admin->id}/sessions")->assertForbidden();
        }

        $this->actingAs($this->admin)->get('/audit')->assertOk();
    }

    public function test_an_admin_can_actually_activate_two_factor(): void
    {
        $this->admin->forceFill(['two_factor_confirmed_at' => null])->save();
        $this->actingAs($this->admin)->get('/users')->assertRedirect(route('security.edit'));

        $this->post('/user/confirm-password', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->post('/user/two-factor-authentication')->assertSessionHasNoErrors();
        $secret = decrypt($this->admin->fresh()?->getAttribute('two_factor_secret'));
        $this->post('/user/confirmed-two-factor-authentication', ['code' => (new Google2FA)->getCurrentOtp($secret)])
            ->assertSessionHasNoErrors();

        $this->get('/users')->assertOk();
        $this->assertContains('two_factor_enabled', $this->audit());
    }

    public function test_connections_are_audited_without_secrets(): void
    {
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'mauvais']);
        $this->post('/login', ['email' => 'inconnu@example.com', 'password' => 'mauvais']);
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password']);
        $this->post('/logout');

        $this->assertContains('login', $this->audit());
        $this->assertContains('logout', $this->audit());
        $this->inTenant(fn () => $this->assertStringNotContainsString('mauvais', (string) DB::table('activity_log')->pluck('properties')));
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $this->admin->email, 'password' => 'mauvais']);
        }

        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password'])->assertTooManyRequests();
    }

    public function test_sessions_are_revoked_on_disable_on_request_and_on_password_change(): void
    {
        $tech = $this->member(Role::Technician);
        $token = $tech->getRememberToken();

        $this->openSession($tech);
        $this->actingAs($this->admin)->delete("/users/{$tech->id}/sessions")->assertRedirect();
        $this->assertSame(0, $this->sessions($tech));
        $this->assertNotSame($token, $tech->refresh()->getRememberToken());

        $this->openSession($tech);
        $this->actingAs($this->admin)->put("/users/{$tech->id}", ['name' => 'T', 'role' => 'technicien', 'agencies' => [], 'is_active' => false])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $this->sessions($tech));

        $desk = $this->member(Role::Assistant);
        $this->openSession($desk);
        $this->actingAs($desk)->put('/settings/password', [
            'current_password' => 'password', 'password' => 'Nouveau-secret-42!', 'password_confirmation' => 'Nouveau-secret-42!',
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->sessions($desk));

        auth()->logout();
        $this->openSession($desk);
        $this->post('/reset-password', [
            'token' => Password::createToken($desk), 'email' => $desk->email,
            'password' => 'Encore-un-secret-42!', 'password_confirmation' => 'Encore-un-secret-42!',
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->sessions($desk));
    }

    public function test_a_suspended_company_is_locked_out(): void
    {
        $this->tenant->update(['is_active' => false]);

        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password']);
        $this->assertGuest();
        $this->get('/ataaba/demande')->assertNotFound();
    }

    public function test_an_invitation_can_be_resent_only_while_pending(): void
    {
        Notification::fake();
        $pending = User::factory()->unverified()->for($this->tenant)->create();

        $this->actingAs($this->admin)->post("/users/{$pending->id}/invitation")->assertRedirect();
        Notification::assertSentTo($pending, UserInvitation::class);

        $this->actingAs($this->admin)->post("/users/{$this->admin->id}/invitation")->assertStatus(409);
    }

    public function test_the_creation_command_refuses_reserved_or_taken_values(): void
    {
        Notification::fake();
        $run = fn (string $slug, string $email) => $this->artisan('techcare:create-tenant', [
            'name' => 'N', 'slug' => $slug, '--admin-name' => 'A', '--admin-email' => $email,
        ]);

        $run('invitation', 'a@example.com')->assertFailed();
        $run('ataaba', 'b@example.com')->assertFailed();
        $run('Majuscule', 'c@example.com')->assertFailed();
        $run('nouvelle', $this->admin->email)->assertFailed();
        $run('nouvelle', 'd@example.com')->assertSuccessful();
        $this->assertSame(2, Tenant::count());
    }

    public function test_passwords_use_argon2id(): void
    {
        $this->assertSame('argon2id', Hash::info(Hash::make('secret'))['algoName']);
    }
}
