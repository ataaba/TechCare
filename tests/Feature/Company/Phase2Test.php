<?php

namespace Tests\Feature\Company;

use App\Domains\Billing\Actions\IssueInvoice;
use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Catalog\Models\Tax;
use App\Domains\Diagnostics\Models\Diagnostic;
use App\Domains\Identity\Enums\Role;
use App\Domains\Quotes\Models\QuoteVersion;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Notifications\TicketNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** SAA-02 : chaque réglage est enregistré et réellement appliqué. */
class Phase2Test extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        Storage::fake('local');
        $this->admin = $this->member(Role::Admin);
    }

    /** @param  array<string, mixed>  $data */
    private function save(array $data = [])
    {
        return $this->actingAs($this->admin)->put('/company', ['name' => 'ATAABA', 'timezone' => 'Africa/Dakar', ...$data]);
    }

    private function moveTo(Ticket $ticket, TicketStatus $status): void
    {
        $this->inTenant(fn () => Ticket::findOrFail($ticket->id)->forceFill(['status' => $status])->save());
    }

    public function test_saving_one_section_keeps_the_others(): void
    {
        $this->save(['settings' => ['sla_hours' => ['haute' => 5], 'quote_validity_days' => 10]])->assertSessionHasNoErrors();
        $this->save(['settings' => ['numbering' => ['ticket' => 'SAV']]])->assertSessionHasNoErrors();
        $this->save()->assertSessionHasNoErrors();

        $settings = $this->tenant->refresh()->settings;
        $this->assertSame(5, $settings['sla_hours']['haute']);
        $this->assertSame(10, $settings['quote_validity_days']);
        $this->assertSame('SAV', $settings['numbering']['ticket']);
    }

    public function test_invalid_settings_are_refused(): void
    {
        $cases = [
            'settings.business_hours.lundi' => ['business_hours' => ['lundi' => ['18:00', '08:00']]],
            'settings.business_hours' => ['business_hours' => ['monday' => ['08:00', '18:00']]],
            'settings.numbering' => ['numbering' => ['ticket' => 'FA']],
            'settings.checklists' => ['checklists' => ['01aaaaaaaaaaaaaaaaaaaaaaaa' => ['x']]],
            'settings.numbering.invoice' => ['numbering' => ['invoice' => 'fa-1']],
        ];

        foreach ($cases as $field => $settings) {
            $this->save(['settings' => $settings])->assertSessionHasErrors($field);
        }

        $this->save(['timezone' => 'Dakar'])->assertSessionHasErrors('timezone');
        $this->assertNull($this->tenant->refresh()->settings);
    }

    public function test_priority_delay_numbering_and_diagnostic_fee_are_applied(): void
    {
        $this->save(['settings' => ['numbering' => ['ticket' => 'SAV'], 'sla_hours' => ['haute' => 5], 'diagnostic_fee' => 3000]]);
        $this->freezeSecond();
        $ticket = $this->ticket();
        $this->assertStringStartsWith('SAV-', $ticket->reference);

        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/qualify", [
            'priority' => 'haute', 'category_id' => $this->category->id, 'agency_id' => $this->agency->id,
            'service_mode' => 'atelier', 'version' => 1,
        ])->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertTrue(Ticket::sole()->getAttribute('due_at')->equalTo(now()->addHours(5))));

        $this->moveTo($ticket, TicketStatus::Diagnosis);
        $this->actingAs($this->admin)->put("/tickets/{$ticket->id}/diagnostic", ['findings' => 'x'])->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame(3000, Diagnostic::sole()->fee));
    }

    public function test_message_and_document_templates_are_applied_and_invoices_stay_frozen(): void
    {
        $this->save(['legal_name' => 'ATAABA SUARL', 'settings' => [
            'notifications' => ['received' => ['subject' => '{entreprise} : {reference}', 'intro' => 'Merci {client}.']],
            'documents' => ['quote_terms' => 'Acompte de 50 %.', 'invoice_footer' => 'Merci de votre confiance.'],
        ]])->assertSessionHasNoErrors();
        $ticket = $this->ticket();

        $mail = $this->inTenant(fn () => (new TicketNotification($ticket->id, 'x', 'received'))->toMail(new \stdClass));
        $this->assertSame("ATAABA : {$ticket->reference}", $mail->subject);
        $this->assertSame('Merci Fatou Ndiaye.', $mail->introLines[0]);

        $this->moveTo($ticket, TicketStatus::Diagnosis);
        $this->actingAs($this->admin)->put("/tickets/{$ticket->id}/quote", [
            'lines' => [['description' => 'Pièce', 'quantity_milli' => 1000, 'unit_price' => 1000]],
        ])->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame('Acompte de 50 %.', QuoteVersion::sole()->getAttribute('conditions')));

        $this->moveTo($ticket, TicketStatus::Unrepairable);
        $invoice = $this->inTenant(fn () => app(IssueInvoice::class)->handle(Ticket::findOrFail($ticket->id), $this->admin, [
            ['description' => 'Diagnostic', 'quantity_milli' => 1000, 'unit_price' => 2000],
        ]));
        $this->save(['legal_name' => 'Nouveau nom']);

        $this->inTenant(function () use ($invoice) {
            $this->assertSame('ATAABA SUARL', $invoice->fresh()->issuer['name']);
            $this->assertSame('Merci de votre confiance.', $invoice->fresh()->issuer['footer']);
        });
    }

    public function test_the_logo_is_replaced_served_and_private_to_the_company(): void
    {
        $upload = fn () => $this->save(['logo' => UploadedFile::fake()->image('logo.png', 120, 60)])->assertSessionHasNoErrors();
        $upload();
        $first = $this->tenant->refresh()->logo_path;
        $upload();

        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($this->tenant->refresh()->logo_path);
        $this->actingAs($this->member(Role::Technician))->get('/company/logo')->assertOk();
        $this->assertStringStartsWith('data:image/png;base64,', $this->tenant->logoDataUri());

        $this->save(['logo' => UploadedFile::fake()->create('logo.svg', 1, 'image/svg+xml')])->assertSessionHasErrors('logo');
        $this->actingAs($this->admin)->get('/company')->assertInertia(fn ($page) => $page->missing('company.logo_path')->has('logoUrl'));
    }

    public function test_a_refused_update_leaves_no_orphan_logo(): void
    {
        $this->save(['logo' => UploadedFile::fake()->image('logo.png'), 'settings' => ['numbering' => ['ticket' => 'FA']]])
            ->assertSessionHasErrors('settings.numbering');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_appointments_use_the_company_time_zone(): void
    {
        $this->save(['timezone' => 'Europe/Paris']);
        $ticket = $this->ticket();

        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/appointment", ['appointment_at' => '2030-07-15 10:00'])
            ->assertSessionHasNoErrors();

        $this->inTenant(fn () => $this->assertSame('08:00', Ticket::sole()->appointment_at?->format('H:i')));
    }

    public function test_agencies_are_managed_and_one_stays_active(): void
    {
        $payload = ['name' => 'Principale', 'code' => 'P1', 'is_active' => false];
        $this->actingAs($this->admin)->put("/agencies/{$this->agency->id}", $payload)->assertSessionHasErrors('is_active');

        $this->actingAs($this->admin)->post('/agencies', ['name' => 'Thiès', 'code' => 'THIES'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/agencies', ['name' => 'Bis', 'code' => 'THIES'])->assertSessionHasErrors('code');
        $this->actingAs($this->admin)->put("/agencies/{$this->agency->id}", $payload)->assertSessionHasNoErrors();
        $this->actingAs($this->member(Role::Assistant))->post('/agencies', ['name' => 'X', 'code' => 'X'])->assertForbidden();
        $this->inTenant(fn () => $this->assertSame(1, Agency::where('is_active', true)->count()));
    }

    public function test_inactive_taxes_and_items_cannot_be_used(): void
    {
        [$tax, $item] = $this->inTenant(fn () => [
            $tax = Tax::create(['name' => 'TVA', 'rate_bps' => 1800, 'is_default' => true]),
            CatalogItem::create(['type' => 'part', 'name' => 'P', 'unit_price' => 100, 'tax_id' => $tax->id, 'is_active' => true]),
        ]);
        $payload = ['name' => 'TVA', 'rate_bps' => 1800, 'is_default' => true, 'is_active' => false];

        $this->actingAs($this->admin)->put("/catalog/taxes/{$tax->id}", $payload)->assertSessionHasErrors('is_active');
        $this->actingAs($this->admin)->put("/catalog/taxes/{$tax->id}", [...$payload, 'is_default' => false])->assertSessionHasErrors('is_active');

        $this->inTenant(fn () => CatalogItem::findOrFail($item->id)->update(['is_active' => false]));
        $ticket = $this->ticket();
        $this->moveTo($ticket, TicketStatus::Diagnosis);
        $this->actingAs($this->admin)->put("/tickets/{$ticket->id}/quote", ['lines' => [['catalog_item_id' => $item->id, 'quantity_milli' => 1000]]])
            ->assertSessionHasErrors('lines.0.catalog_item_id');

        $this->actingAs($this->admin)->get('/catalog/items?search=p')->assertOk()->assertInertia(fn ($page) => $page->has('items.data', 1));
    }
}
