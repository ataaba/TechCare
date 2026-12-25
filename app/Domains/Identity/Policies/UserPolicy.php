<?php

namespace App\Domains\Identity\Policies;

use App\Domains\Identity\Enums\Permission;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ManageUsers->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ManageUsers->value);
    }

    public function update(User $user, User $target): Response
    {
        if ($user->tenant_id === null || $user->tenant_id !== $target->tenant_id) {
            return Response::denyAsNotFound();
        }

        return $user->can(Permission::ManageUsers->value) ? Response::allow() : Response::deny();
    }
}
