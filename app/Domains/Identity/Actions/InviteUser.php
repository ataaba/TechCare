<?php

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Enums\Role;
use App\Domains\Identity\Notifications\UserInvitation;
use App\Domains\Platform\Support\Quota;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Crée un compte dans l'entreprise active et envoie le lien de choix du mot de passe. */
class InviteUser
{
    public function __construct(private TenantContext $context, private Quota $quota) {}

    /** @param  list<string>  $agencyIds */
    public function handle(string $name, string $email, Role $role, array $agencyIds = []): User
    {
        $tenantId = $this->context->requireId();

        return DB::transaction(function () use ($tenantId, $name, $email, $role, $agencyIds): User {
            // La requête est filtrée par entreprise : une agence étrangère n'est pas trouvée.
            if (Agency::query()->whereKey($agencyIds)->count() !== count(array_unique($agencyIds))) {
                throw new InvalidArgumentException('Agence inconnue.');
            }

            $this->quota->ensureRoomForUser();

            $user = new User(['name' => $name, 'email' => mb_strtolower($email), 'password' => Str::password(40)]);
            $user->tenant_id = $tenantId;
            $user->save();

            $user->assignRole($role->value);
            $user->agencies()->attach($agencyIds, ['tenant_id' => $tenantId]);

            $user->notify((new UserInvitation)->afterCommit());

            return $user;
        });
    }
}
