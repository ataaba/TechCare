<?php

namespace App\Domains\Stock\Http;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Identity\Enums\Role;
use App\Domains\Stock\Models\StockLocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Hors administrateur, chacun agit sur les emplacements de ses agences. */
class StockAccess
{
    public static function canSee(User $user): bool
    {
        return $user->can(Permission::ManageStock->value) || $user->can(Permission::WriteWorkOrders->value);
    }

    /** @return Builder<StockLocation> */
    public static function locations(User $user): Builder
    {
        return StockLocation::query()->when(! $user->hasRole(Role::Admin->value),
            fn ($q) => $q->whereIn('agency_id', $user->agencies()->pluck('agencies.id')));
    }

    public static function location(User $user, string $id): StockLocation
    {
        return self::locations($user)->whereKey($id)->where('is_active', true)->firstOr(fn () => abort(403));
    }
}
