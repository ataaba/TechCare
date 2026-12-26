<?php

namespace Database\Seeders;

use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Catalog\Models\Tax;
use App\Domains\Identity\Enums\Role;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Données de démonstration, jamais en production. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $tenant = Tenant::create(['name' => 'ATAABA Technologies', 'slug' => 'ataaba']);

        app(TenantContext::class)->run($tenant->id, function () use ($tenant): void {
            $agency = Agency::create(['name' => 'Agence principale', 'code' => 'PRINCIPALE']);
            Tax::create(['name' => 'TVA', 'rate_bps' => 1800, 'is_default' => true]);

            foreach (['Informatique', 'Réseaux', 'Vidéosurveillance', 'Solaire', 'Froid et climatisation'] as $name) {
                ServiceCategory::create(['name' => $name]);
            }

            foreach ([Role::Admin, Role::Operations, Role::Assistant, Role::Technician, Role::Cashier, Role::Sales] as $role) {
                $user = User::factory()->for($tenant)->create([
                    'name' => ucfirst($role->value),
                    'email' => "{$role->value}@example.com",
                ]);
                $user->assignRole($role->value);
                $user->agencies()->attach($agency->id, ['tenant_id' => $tenant->id]);
            }
        });
    }
}
