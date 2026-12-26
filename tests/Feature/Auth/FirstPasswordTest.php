<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FirstPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_temporary_password_must_be_replaced_before_anything_else(): void
    {
        $user = User::factory()->create(['password' => 'Provisoire-2026!']);
        $user->forceFill(['must_change_password' => true])->save();

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('first-password.edit'));
        $this->actingAs($user)->get('/settings/profile')->assertRedirect(route('first-password.edit'));
        $this->actingAs($user)->get('/premiere-connexion')->assertOk();

        // Reprendre le mot de passe provisoire ne compte pas.
        $this->actingAs($user)->put('/premiere-connexion', ['password' => 'Provisoire-2026!', 'password_confirmation' => 'Provisoire-2026!'])
            ->assertSessionHasErrors('password');

        $this->actingAs($user)->put('/premiere-connexion', ['password' => 'Le-mien-2026!', 'password_confirmation' => 'Le-mien-2026!'])
            ->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

        $this->assertFalse($user->refresh()->must_change_password);
        $this->assertTrue(Hash::check('Le-mien-2026!', $user->password));
        $this->actingAs($user)->get('/premiere-connexion')->assertRedirect(route('dashboard'));
    }

    public function test_an_administrator_who_needs_two_factor_is_not_sent_round_in_circles(): void
    {
        config(['techcare.require_admin_two_factor' => true]);
        $user = User::factory()->create();
        $user->forceFill(['must_change_password' => true, 'is_super_admin' => true, 'tenant_id' => null])->save();

        $this->actingAs($user)->get('/settings/security')->assertRedirect(route('first-password.edit'));
        $this->actingAs($user)->get('/premiere-connexion')->assertOk();
        $this->actingAs($user)->put('/premiere-connexion', ['password' => 'Le-mien-2026!', 'password_confirmation' => 'Le-mien-2026!'])
            ->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
    }
}
