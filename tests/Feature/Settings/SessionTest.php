<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_closing_a_device_also_cancels_stay_signed_in(): void
    {
        $user = User::factory()->create(['remember_token' => 'ancien-jeton']);
        DB::table('sessions')->insert(['id' => 'autre-appareil', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($user)->delete('/settings/sessions/'.hash('sha256', 'autre-appareil'))->assertRedirect();

        $this->assertDatabaseMissing('sessions', ['id' => 'autre-appareil']);
        $this->assertNotSame('ancien-jeton', $user->refresh()->getRememberToken());
    }
}
