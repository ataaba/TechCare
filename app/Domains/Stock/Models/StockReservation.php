<?php

namespace App\Domains\Stock\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $location_id
 * @property string $catalog_item_id
 * @property string $ticket_id
 * @property int $quantity_milli
 */
#[Fillable(['location_id', 'catalog_item_id', 'ticket_id', 'user_id', 'quantity_milli'])]
class StockReservation extends TenantModel
{
    protected function casts(): array
    {
        return ['quantity_milli' => 'integer'];
    }
}
