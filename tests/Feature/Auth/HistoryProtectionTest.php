<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Poste partagé : « retour » ne doit pas montrer les pages d'un compte précédent. */
class HistoryProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_pages_are_encrypted_in_history_and_never_cached(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/settings/profile');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertTrue($response->viewData('page')['encryptHistory']);
    }

    public function test_the_history_key_is_dropped_on_login_and_logout(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHas('inertia.clear_history', true);
        session()->forget('inertia.clear_history');
        $this->post('/logout')->assertSessionHas('inertia.clear_history', true);

        $this->assertTrue($this->get('/login')->viewData('page')['clearHistory']);
    }
}
