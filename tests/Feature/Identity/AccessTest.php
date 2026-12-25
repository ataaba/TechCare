<?php

namespace Tests\Feature\Identity;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Identity\Enums\Role;
use App\Domains\Identity\Notifications\UserInvitation;
use App\Domains\Tenancy\Actions\CreateTenant;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_is_closed(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_each_role_gets_the_documented_permissions(): void
    {
        $user = User::factory()->create();

        app(TenantContext::class)->run($user->tenant_id, function () use ($user) {
            $user->assignRole(Role::Cashier->value);

            $this->assertTrue($user->can(Permission::RecordPayments->value));
            $this->assertFalse($user->can(Permission::RefundPayments->value));
            $this->assertFalse($user->can(Permission::ManageUsers->value));
        });
    }

    public function test_a_new_tenant_invites_its_admin_who_chooses_a_password(): void
    {
        Notification::fake();

        app(CreateTenant::class)->handle('Essai', 'essai', 'Awa', 'Awa@Example.com');

        $admin = User::where('email', 'awa@example.com')->sole();
        Notification::assertSentTo($admin, UserInvitation::class);
        $this->assertNull($admin->email_verified_at);

        $link = URL::temporarySignedRoute('invitation.accept', now()->addHour(), ['user' => $admin->id]);
        $reset = $this->get($link)->assertRedirect()->headers->get('Location');
        $token = basename((string) parse_url($reset, PHP_URL_PATH));

        $this->post('/reset-password', [
            'token' => $token, 'email' => $admin->email,
            'password' => 'un-mot-de-passe-Solide-42', 'password_confirmation' => 'un-mot-de-passe-Solide-42',
        ])->assertSessionHasNoErrors();

        $this->assertNotNull($admin->refresh()->email_verified_at);
        $this->get($link)->assertStatus(410);
    }

    public function test_an_unsigned_invitation_link_is_refused(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get("/invitation/{$user->id}")->assertForbidden();
    }

    public function test_a_disabled_account_cannot_log_in_and_loses_its_session(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => false])->save();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_an_admin_without_two_factor_is_sent_to_security_settings(): void
    {
        $admin = User::factory()->create();
        app(TenantContext::class)->run($admin->tenant_id, fn () => $admin->assignRole(Role::Admin->value));

        $this->actingAs($admin)->get('/dashboard')->assertRedirect(route('security.edit'));

        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin)->get('/dashboard')->assertOk();
    }

    public function test_the_audit_log_is_append_only(): void
    {
        $user = User::factory()->create();
        app(TenantContext::class)->run($user->tenant_id, fn () => $user->update(['name' => 'Nouveau nom']));

        app(TenantContext::class)->run($user->tenant_id, function () {
            $this->assertGreaterThan(0, DB::table('activity_log')->count());
        });

        $this->expectException(QueryException::class);
        DB::table('activity_log')->delete();
    }
}
