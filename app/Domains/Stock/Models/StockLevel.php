<?php

namespace App\Domains\Stock\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property int $quantity_milli
 */
#[Fillable(['location_id', 'catalog_item_id', 'quantity_milli'])]
class StockLevel extends TenantModel
{
    protected function casts(): array
    {
        return ['quantity_milli' => 'integer'];
    }
}
