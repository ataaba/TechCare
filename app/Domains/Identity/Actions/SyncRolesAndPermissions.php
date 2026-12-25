<?php

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Enums\Permission as PermissionName;
use App\Domains\Identity\Enums\Role as RoleName;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Les rôles sont communs à toutes les entreprises ; leur attribution est propre à chacune. */
class SyncRolesAndPermissions
{
    public function handle(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (PermissionName::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        foreach (RoleName::cases() as $name) {
            $role = Role::query()->firstOrCreate(['name' => $name->value, 'guard_name' => 'web', 'tenant_id' => null]);
            $role->syncPermissions(array_map(fn (PermissionName $p) => $p->value, $name->permissions()));
        }

        $registrar->forgetCachedPermissions();
    }
}
