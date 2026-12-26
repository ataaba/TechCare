<?php

namespace App\Domains\Catalog\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $name
 * @property int $unit_price
 * @property string|null $tax_id
 */
#[Fillable(['type', 'name', 'reference', 'unit_price', 'category_id', 'tax_id', 'is_active', 'stock_tracked', 'serialized', 'purchase_price', 'min_stock_milli', 'supplier_id', 'warranty_days'])]
class CatalogItem extends TenantModel
{
    protected function casts(): array
    {
        return [
            'unit_price' => 'integer', 'is_active' => 'boolean', 'stock_tracked' => 'boolean', 'serialized' => 'boolean',
            'purchase_price' => 'integer', 'min_stock_milli' => 'integer',
        ];
    }
}
