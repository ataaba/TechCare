<?php

namespace App\Domains\Stock\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['location_id', 'catalog_item_id', 'ticket_id', 'supplier_id', 'user_id', 'kind', 'quantity_milli', 'unit_cost', 'serial', 'reason'])]
class StockMovement extends TenantModel
{
    protected function casts(): array
    {
        return ['quantity_milli' => 'integer', 'unit_cost' => 'integer'];
    }
}
