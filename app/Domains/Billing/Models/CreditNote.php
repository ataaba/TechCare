<?php

namespace App\Domains\Billing\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $reference
 * @property int $amount
 */
#[Fillable(['reference', 'invoice_id', 'issued_by_id', 'amount', 'reason'])]
class CreditNote extends TenantModel
{
    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
