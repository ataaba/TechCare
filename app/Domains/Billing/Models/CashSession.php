<?php

namespace App\Domains\Billing\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $user_id
 * @property int $opening_float
 */
#[Fillable(['user_id', 'agency_id', 'opening_float', 'closed_at', 'expected_cash', 'counted_cash', 'difference', 'justification'])]
class CashSession extends TenantModel
{
    protected function casts(): array
    {
        return ['opening_float' => 'integer', 'closed_at' => 'datetime', 'expected_cash' => 'integer', 'counted_cash' => 'integer', 'difference' => 'integer'];
    }
}
