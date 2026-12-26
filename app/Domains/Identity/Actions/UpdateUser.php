<?php

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Enums\Role;
use App\Domains\Platform\Support\Quota;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Modifie rôle, agences et activation sans jamais laisser l'entreprise sans administrateur. */
class UpdateUser
{
    public function __construct(private TenantContext $context, private RevokeSessions $revoke, private Quota $quota) {}

    /** @param  list<string>  $agencyIds */
    public function handle(User $user, string $name, Role $role, array $agencyIds, bool $isActive): User
    {
        $tenantId = $this->context->requireId();

        return DB::transaction(function () use ($tenantId, $user, $name, $role, $agencyIds, $isActive): User {
            // Sérialise les changements d'administrateurs d'une même entreprise.
            Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();

            $losesAdmin = $user->hasRole(Role::Admin->value) && ($role !== Role::Admin || ! $isActive);

            if ($losesAdmin && ! User::forCurrentTenant()->role(Role::Admin->value)->where('is_active', true)->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['role' => "L'entreprise doit garder au moins un administrateur actif."]);
            }

            // Réactiver un compte compte comme en ajouter un.
            if ($isActive && ! $user->is_active) {
                $this->quota->ensureRoomForUser();
            }

            $user->forceFill(['name' => $name, 'is_active' => $isActive])->save();
            $user->syncRoles([$role->value]);
            $user->agencies()->detach();
            $user->agencies()->attach($agencyIds, ['tenant_id' => $tenantId]);

            if (! $isActive) {
                $this->revoke->handle($user);
            }

            activity()->performedOn($user)->withProperties(['role' => $role->value, 'agencies' => $agencyIds])->log('access_updated');

            return $user;
        });
    }
}
