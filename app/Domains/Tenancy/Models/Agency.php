<?php

namespace App\Domains\Tenancy\Models;

use App\Models\User;
use Database\Factories\AgencyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'code', 'phone', 'address', 'is_active'])]
class Agency extends TenantModel
{
    /** @use HasFactory<AgencyFactory> */
    use HasFactory;

    protected static function newFactory(): AgencyFactory
    {
        return AgencyFactory::new();
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivotValue('tenant_id', $this->tenant_id);
    }
}
