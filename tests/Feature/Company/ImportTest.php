<?php

namespace Tests\Feature\Company;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Customers\Models\Customer;
use App\Domains\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\InteractsWithTenant;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use InteractsWithTenant, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenant();
        $this->admin = $this->member(Role::Admin);
    }

    private function send(string $url, string $csv, bool $preview = false)
    {
        return $this->actingAs($this->admin)->post($url, [
            'file' => UploadedFile::fake()->createWithContent('import.csv', $csv), 'preview' => $preview,
        ]);
    }

    private function customerCount(): int
    {
        return $this->inTenant(fn () => Customer::count());
    }

    public function test_customers_are_previewed_then_imported_once(): void
    {
        $csv = "Type;Nom;Contact;Téléphone;Email;Adresse\n"
            ."entreprise;Sénégal Froid;Awa;77 123 45 67;AWA@example.com;Dakar\n"
            ."particulier;Moussa;;+221771234567;moussa@example.com;\n"
            ."\n"
            ."particulier;Sans e-mail;;76 000 00 00;;\n";

        $this->send('/customers/import', $csv, preview: true)->assertSessionHasNoErrors()
            ->assertInertiaFlash('import.created', 1)->assertInertiaFlash('import.skipped', 1)
            ->assertInertiaFlash('import.errors.0.line', 5);
        $this->assertSame(0, $this->customerCount());

        $this->send('/customers/import', $csv)->assertInertiaFlash('import.created', 1);
        $this->send('/customers/import', $csv)->assertInertiaFlash('import.created', 0)->assertInertiaFlash('import.skipped', 2);

        $customer = $this->inTenant(fn () => Customer::sole());
        $this->assertSame(['company', '+221771234567', 'awa@example.com'], [
            $customer->getAttribute('type'), $customer->getAttribute('phone'), $customer->getAttribute('email'),
        ]);
    }

    public function test_an_excel_file_in_windows_encoding_with_commas_is_read(): void
    {
        $csv = mb_convert_encoding("nom,telephone,email\nHélène,771234567,h@example.com\n", 'Windows-1252', 'UTF-8');

        $this->send('/customers/import', $csv)->assertInertiaFlash('import.created', 1);
        $this->assertSame('Hélène', $this->inTenant(fn () => Customer::sole()->getAttribute('name')));
    }

    public function test_unusable_files_and_unauthorised_users_are_refused(): void
    {
        $this->send('/customers/import', "nom;telephone\nA;771234567\n")->assertSessionHasErrors('file');
        $this->send('/customers/import', "nom;telephone;email\n")->assertSessionHasErrors('file');
        $this->actingAs($this->member(Role::Assistant))->post('/customers/import', [])->assertForbidden();
        $this->actingAs($this->admin)->get('/customers/import/template')->assertOk();
    }

    public function test_the_catalog_is_imported_without_creating_categories(): void
    {
        $this->inTenant(fn () => ServiceCategory::create(['name' => 'Informatique']));
        $csv = "type;nom;reference;prix;categorie;taxe\n"
            ."service;Diagnostic;DIAG;5 000;informatique;\n"
            ."pièce;Batterie;;25000;;\n"
            ."service;Diagnostic bis;DIAG;1;;\n"
            ."service;Autre;;12,5;Inconnue;\n"
            ."truc;X;;1;;\n";

        $this->send('/catalog/items/import', $csv)->assertInertiaFlash('import.created', 2)
            ->assertInertiaFlash('import.skipped', 1)->assertInertiaFlash('import.errors.1.line', 6);
        $this->send('/catalog/items/import', $csv)->assertInertiaFlash('import.created', 0);

        $this->inTenant(function () {
            $this->assertSame(5000, CatalogItem::where('reference', 'DIAG')->sole()->unit_price);
            $this->assertSame(1, ServiceCategory::count());
        });
    }
}
