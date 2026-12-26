<?php

namespace App\Domains\WorkOrders\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['work_order_id', 'catalog_item_id', 'label', 'quantity_milli', 'unit_cost', 'location_id', 'serial'])]
class Consumable extends TenantModel
{
    protected function casts(): array
    {
        return ['quantity_milli' => 'integer', 'unit_cost' => 'integer'];
    }
}
