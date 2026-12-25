<?php

namespace App\Domains\Quotes\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $description
 * @property int $quantity_milli
 * @property int $unit_price
 * @property int $discount_bps
 * @property int $tax_rate_bps
 * @property int $net
 * @property int $tax
 * @property string|null $catalog_item_id
 */
#[Fillable(['quote_version_id', 'catalog_item_id', 'description', 'quantity_milli', 'unit_price', 'discount_bps', 'tax_rate_bps', 'net', 'tax'])]
class QuoteLine extends TenantModel
{
    protected function casts(): array
    {
        return [
            'quantity_milli' => 'integer', 'unit_price' => 'integer', 'discount_bps' => 'integer',
            'tax_rate_bps' => 'integer', 'net' => 'integer', 'tax' => 'integer',
        ];
    }
}
