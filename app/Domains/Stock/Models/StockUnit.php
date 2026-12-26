<?php

namespace App\Domains\Stock\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $location_id
 * @property bool $in_stock
 */
#[Fillable(['location_id', 'catalog_item_id', 'ticket_id', 'serial', 'in_stock'])]
class StockUnit extends TenantModel
{
    protected function casts(): array
    {
        return ['in_stock' => 'boolean'];
    }
}
