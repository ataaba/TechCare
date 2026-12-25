<?php

namespace App\Domains\Catalog\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property int $rate_bps
 */
#[Fillable(['name', 'rate_bps', 'is_default', 'is_active'])]
class Tax extends TenantModel
{
    protected function casts(): array
    {
        return ['rate_bps' => 'integer', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }
}
