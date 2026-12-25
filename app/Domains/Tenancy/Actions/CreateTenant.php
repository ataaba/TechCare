<?php

namespace App\Domains\Tenancy\Actions;

use App\Domains\Identity\Actions\InviteUser;
use App\Domains\Identity\Enums\Role;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Crée une entreprise, son agence principale et invite son administrateur. */
class CreateTenant
{
    public function __construct(private TenantContext $context, private InviteUser $inviteUser) {}

    public function handle(string $name, string $slug, string $adminName, string $adminEmail): Tenant
    {
        return DB::transaction(function () use ($name, $slug, $adminName, $adminEmail): Tenant {
            $tenant = Tenant::create(['name' => $name, 'slug' => $slug]);

            $this->context->run($tenant->id, function () use ($adminName, $adminEmail): void {
                $agency = Agency::create(['name' => 'Agence principale', 'code' => 'PRINCIPALE']);

                $this->inviteUser->handle($adminName, $adminEmail, Role::Admin, [$agency->id]);
            });

            return $tenant;
        });
    }
}
