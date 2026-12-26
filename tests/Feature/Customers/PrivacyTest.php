<?php

namespace Tests\Feature\Customers;

use App\Domains\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class PrivacyTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
    }

    public function test_only_the_administrator_exports_or_erases_a_customer(): void
    {
        $ticket = $this->ticket();
        $url = "/customers/{$ticket->getAttribute('customer_id')}";
        $assistant = $this->member(Role::Assistant);

        $this->actingAs($assistant)->get("{$url}/donnees")->assertForbidden();
        $this->actingAs($assistant)->post("{$url}/anonymisation")->assertForbidden();
        $export = $this->actingAs($this->member(Role::Admin))->get("{$url}/donnees")->assertOk();
        $this->assertStringContainsString((string) $ticket->getAttribute('contact_email'), $export->streamedContent());
    }

    public function test_erasure_waits_for_the_work_to_end_then_removes_identity_everywhere(): void
    {
        $ticket = $this->ticket();
        $admin = $this->member(Role::Admin);
        $customerId = $ticket->getAttribute('customer_id');
        $email = (string) $ticket->getAttribute('contact_email');
        $url = "/customers/{$customerId}/anonymisation";

        $this->actingAs($admin)->put("/customers/{$customerId}", [
            'type' => 'individual', 'name' => 'Nom Secret', 'contact_name' => 'Nom Secret', 'phone' => '771112233', 'email' => $email,
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($url)->assertSessionHasErrors('customer');

        $this->inTenant(fn () => DB::table('tickets')->where('id', $ticket->id)->update(['status' => 'annulee']));
        $this->actingAs($admin)->post($url)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($url)->assertSessionHasErrors('customer');

        $this->inTenant(function () use ($ticket, $customerId, $email): void {
            $left = json_encode([
                DB::table('customers')->where('id', $customerId)->first(),
                DB::table('tickets')->where('id', $ticket->id)->first(),
                DB::table('notification_logs')->get(),
                DB::table('activity_log')->get(),
            ]);
            $this->assertStringNotContainsString($email, (string) $left);
            $this->assertStringNotContainsString('Nom Secret', (string) $left);
        });
    }
}
