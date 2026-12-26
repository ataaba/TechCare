<?php

namespace App\Domains\Stock\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $agency_id
 * @property bool $is_active
 */
#[Fillable(['agency_id', 'name', 'is_active'])]
class StockLocation extends TenantModel
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
