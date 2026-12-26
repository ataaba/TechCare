<?php

namespace Database\Seeders;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Catalog\Models\Tax;
use App\Domains\Identity\Enums\Role;
use App\Domains\Stock\Actions\StockLedger;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Entreprise neuve pour les essais, en local seulement. Tous les comptes ont le même
 * mot de passe provisoire et doivent le remplacer à la première connexion.
 */
class TestCompanySeeder extends Seeder
{
    public const PASSWORD = 'Bienvenue2026!';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        DB::transaction(function (): void {
            if (! Tenant::where('slug', 'teranga')->exists()) {
                $this->create();
            }

            if (! User::where('email', 'plateforme@teranga.test')->exists()) {
                $this->account('Responsable plateforme', 'plateforme@teranga.test', null);
            }
        });
    }

    private function create(): void
    {
        $tenant = Tenant::create(['name' => 'Teranga Dépannage', 'slug' => 'teranga']);

        app(TenantContext::class)->run($tenant->id, function () use ($tenant): void {
            $agency = Agency::create(['name' => 'Atelier de Dakar', 'code' => 'DAKAR']);
            $tax = Tax::create(['name' => 'TVA', 'rate_bps' => 1800, 'is_default' => true]);

            foreach (['Informatique', 'Téléphonie', 'Électroménager', 'Froid et climatisation'] as $name) {
                ServiceCategory::create(['name' => $name]);
            }

            $people = [
                [Role::Admin, 'Awa Ndiaye', 'awa'],
                [Role::Operations, 'Ibrahima Sarr', 'ibrahima'],
                [Role::Assistant, 'Fatou Diop', 'fatou'],
                [Role::Technician, 'Cheikh Fall', 'cheikh'],
                [Role::Cashier, 'Mariama Ba', 'mariama'],
                [Role::Sales, 'Ousmane Gueye', 'ousmane'],
            ];

            $admin = null;

            foreach ($people as [$role, $name, $login]) {
                $user = $this->account($name, "{$login}@teranga.test", $tenant->id);
                $user->assignRole($role->value);
                $user->agencies()->attach($agency->id, ['tenant_id' => $tenant->id]);
                $admin ??= $user;
            }

            $location = StockLocation::create(['agency_id' => $agency->id, 'name' => 'Magasin atelier']);

            foreach ([['Batterie de portable', 25000, 6], ['Écran de téléphone', 18000, 4], ['Condensateur de climatiseur', 7500, 10]] as [$name, $price, $count]) {
                $item = CatalogItem::create(['type' => 'part', 'name' => $name, 'unit_price' => $price, 'tax_id' => $tax->id, 'stock_tracked' => true]);
                app(StockLedger::class)->move($location, $item, $count * 1000, 'entry', $admin);
            }
        });
    }

    private function account(string $name, string $email, ?string $tenantId): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'password' => self::PASSWORD]);
        // Un compte sans entreprise est forcément celui de la plateforme (contrainte en base).
        $user->forceFill(['tenant_id' => $tenantId, 'is_super_admin' => $tenantId === null, 'email_verified_at' => now(), 'must_change_password' => true])->save();

        return $user;
    }
}
