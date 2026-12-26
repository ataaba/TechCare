<?php

namespace App\Domains\Tenancy\Actions;

use App\Domains\Identity\Actions\InviteUser;
use App\Domains\Identity\Enums\Role;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Crée une entreprise, son agence principale et invite son administrateur. */
class CreateTenant
{
    public function __construct(private TenantContext $context, private InviteUser $inviteUser) {}

    /** Premiers segments d'URL déjà pris : l'identifiant sert d'adresse aux pages publiques. */
    private const RESERVED = [
        'accueil', 'agencies', 'aide', 'conditions', 'confidentialite', 'audit', 'cash-register', 'catalog', 'claims', 'commissions', 'company', 'contracts', 'credit-notes',
        'customers', 'dashboard', 'docs', 'forgot-password', 'inscription', 'invitation', 'invoices', 'login', 'logout',
        'media', 'passkeys', 'payments', 'planning', 'platform', 'premiere-connexion', 'prospects', 'quotes', 'register', 'reports',
        'reservations', 'reset-password', 'settings', 'slots', 'stock', 'subscription', 'suppliers', 'support-access',
        'tickets', 'two-factor-challenge', 'up', 'user', 'users', 'v1', 'work',
    ];

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'alpha_dash:ascii', 'lowercase', 'max:63', 'unique:tenants,slug', Rule::notIn(self::RESERVED)],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ];
    }

    /** @param  array<string, mixed>  $subscription  offre et essai */
    public function handle(string $name, string $slug, string $adminName, string $adminEmail, array $subscription = []): Tenant
    {
        return DB::transaction(function () use ($name, $slug, $adminName, $adminEmail, $subscription): Tenant {
            $tenant = Tenant::create(['name' => $name, 'slug' => $slug]);
            $tenant->forceFill($subscription)->save();

            $this->context->run($tenant->id, function () use ($adminName, $adminEmail): void {
                $agency = Agency::create(['name' => 'Agence principale', 'code' => 'PRINCIPALE']);

                $this->inviteUser->handle($adminName, $adminEmail, Role::Admin, [$agency->id]);
            });

            return $tenant;
        });
    }
}
