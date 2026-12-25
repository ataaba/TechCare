<?php

namespace App\Domains\Billing\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['invoice_id', 'description', 'quantity_milli', 'unit_price', 'discount_bps', 'tax_rate_bps', 'net', 'tax'])]
class InvoiceLine extends TenantModel
{
    protected function casts(): array
    {
        return ['quantity_milli' => 'integer', 'unit_price' => 'integer', 'discount_bps' => 'integer', 'tax_rate_bps' => 'integer', 'net' => 'integer', 'tax' => 'integer'];
    }
}
