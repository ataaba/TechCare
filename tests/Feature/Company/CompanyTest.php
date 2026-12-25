<?php

namespace Tests\Feature\Company;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Catalog\Models\Tax;
use App\Domains\Identity\Enums\Role;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\Support\NumberGenerator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithTenant;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use InteractsWithTenant, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenant();
        $this->admin = $this->member(Role::Admin);
    }

    public function test_only_the_admin_manages_the_company(): void
    {
        $this->actingAs($this->member(Role::Assistant))->get('/company')->assertForbidden();
        $this->actingAs($this->member(Role::Operations))->post('/catalog/categories', ['name' => 'Réseau'])->assertForbidden();

        $this->actingAs($this->admin)->put('/company', [
            'name' => 'ATAABA', 'timezone' => 'Africa/Dakar',
            'settings' => ['numbering' => ['ticket' => 'SAV']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('SAV', $this->tenant->refresh()->setting('numbering.ticket'));
    }

    public function test_numbers_follow_each_other_per_tenant_and_leave_no_gap(): void
    {
        $year = now()->year;
        $next = fn () => DB::transaction(fn () => app(NumberGenerator::class)->next('invoice'));

        $this->assertSame("FA-{$year}-00001", $this->inTenant($next));

        // Une transaction annulée ne consomme pas de numéro.
        $this->inTenant(function () use ($next) {
            DB::beginTransaction();
            $next();
            DB::rollBack();
        });
        $this->assertSame("FA-{$year}-00002", $this->inTenant($next));
        $this->assertSame("FA-{$year}-00001", $this->inTenant($next, Tenant::factory()->create()));
    }

    public function test_a_catalog_item_cannot_use_another_tenants_category(): void
    {
        $other = Tenant::factory()->create();
        $foreign = $this->inTenant(fn () => ServiceCategory::create(['name' => 'Ailleurs']), $other);

        $this->actingAs($this->admin)->post('/catalog/items', [
            'type' => 'service', 'name' => 'Câblage', 'unit_price' => 5000, 'is_active' => true, 'category_id' => $foreign->id,
        ])->assertSessionHasErrors('category_id');

        $this->actingAs($this->admin)->put("/catalog/categories/{$foreign->id}", ['name' => 'x', 'is_active' => true])->assertNotFound();
        $this->inTenant(fn () => $this->assertSame(0, CatalogItem::count()));
    }

    public function test_prices_are_whole_francs_and_there_is_one_default_tax(): void
    {
        $this->actingAs($this->admin)->post('/catalog/items', [
            'type' => 'part', 'name' => 'Écran', 'unit_price' => 1500.5, 'is_active' => true,
        ])->assertSessionHasErrors('unit_price');

        foreach (['TVA' => 1800, 'Exonéré' => 0] as $name => $rate) {
            $this->actingAs($this->admin)->post('/catalog/taxes', [
                'name' => $name, 'rate_bps' => $rate, 'is_default' => true, 'is_active' => true,
            ])->assertSessionHasNoErrors();
        }

        $this->inTenant(fn () => $this->assertSame(['Exonéré'], Tax::where('is_default', true)->pluck('name')->all()));
    }

    public function test_the_last_admin_cannot_be_removed(): void
    {
        $payload = ['name' => 'Admin', 'role' => 'assistante', 'agencies' => [], 'is_active' => true];

        $this->actingAs($this->admin)->put("/users/{$this->admin->id}", $payload)->assertSessionHasErrors('role');

        $this->member(Role::Admin);
        $this->actingAs($this->admin)->put("/users/{$this->admin->id}", $payload)->assertSessionHasNoErrors();
    }

    public function test_users_are_invited_and_listed_only_within_the_tenant(): void
    {
        Notification::fake();
        $other = Tenant::factory()->create();
        $stranger = $this->member(Role::Technician, $other);

        $this->actingAs($this->admin)->post('/users', [
            'name' => 'Moussa', 'email' => 'Moussa@Example.com', 'role' => 'technicien', 'agencies' => [$this->agency->id],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'moussa@example.com', 'tenant_id' => $this->tenant->id]);
        $this->actingAs($this->admin)->put("/users/{$stranger->id}", [
            'name' => 'x', 'role' => 'admin', 'is_active' => false,
        ])->assertNotFound();
        $this->actingAs($this->admin)->get('/users')->assertOk()
            ->assertInertia(fn ($page) => $page->component('company/users')->has('users', 2));
    }

    public function test_the_platform_admin_has_no_business_screens(): void
    {
        $super = User::factory()->make(['tenant_id' => null]);
        $super->forceFill(['is_super_admin' => true, 'two_factor_confirmed_at' => now()])->save();

        $this->actingAs($super)->get('/agencies')->assertForbidden();
    }
}
