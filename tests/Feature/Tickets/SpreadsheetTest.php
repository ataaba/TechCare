<?php

namespace Tests\Feature\Tickets;

use App\Domains\Billing\Models\Payment;
use App\Domains\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;
use ZipArchive;

class SpreadsheetTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    public function test_the_journal_is_exported_to_excel_without_any_formula(): void
    {
        $this->setUpTickets();
        $admin = $this->member(Role::Admin);
        $ticket = $this->ticket();
        $this->inTenant(fn () => Payment::create([
            'reference' => 'RC-1', 'ticket_id' => $ticket->id, 'recorded_by_id' => $admin->id, 'amount' => 1500,
            'method' => 'wave', 'external_reference' => '=1+1', 'idempotency_key' => (string) Str::uuid(),
        ]));
        $day = now()->toDateString();

        $content = $this->actingAs($admin)->get("/payments/export?from={$day}&to={$day}&format=xlsx")
            ->assertOk()->streamedContent();

        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $content);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $xml = '';

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $xml .= $zip->getFromIndex($i);
        }

        $zip->close();
        unlink($path);

        $this->assertStringContainsString('RC-1', $xml);
        $this->assertStringContainsString('<v>1500</v>', $xml);
        $this->assertStringContainsString('=1+1', $xml);
        $this->assertStringNotContainsString('<f>', $xml);
        $this->actingAs($admin)->get("/invoices/export?from={$day}&to={$day}&format=xlsx")->assertOk();
        $this->actingAs($admin)->get("/payments/export?from={$day}&to={$day}&format=pdf")->assertSessionHasErrors('format');
    }
}
