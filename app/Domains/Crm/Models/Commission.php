<?php

namespace App\Domains\Crm\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $user_id
 * @property string $status
 * @property int $amount
 */
#[Fillable(['user_id', 'month', 'base', 'rate_bps', 'amount', 'status', 'validated_by_id', 'validated_at', 'paid_at'])]
class Commission extends TenantModel
{
    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['base' => 'integer', 'rate_bps' => 'integer', 'amount' => 'integer', 'validated_at' => 'datetime', 'paid_at' => 'datetime'];
    }
}
