<?php

namespace App\Domains\Tenancy\Policies;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Tenancy\Models\Agency;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AgencyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->tenant_id !== null;
    }

    public function view(User $user, Agency $agency): Response
    {
        return $user->tenant_id === $agency->tenant_id ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ManageAgencies->value);
    }

    public function update(User $user, Agency $agency): Response
    {
        if ($user->tenant_id !== $agency->tenant_id) {
            return Response::denyAsNotFound();
        }

        return $user->can(Permission::ManageAgencies->value) ? Response::allow() : Response::deny();
    }
}
