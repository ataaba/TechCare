<?php

namespace App\Domains\Catalog\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $name
 */
#[Fillable(['name', 'is_active'])]
class ServiceCategory extends TenantModel
{
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
