<?php

namespace App\Domains\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $reference
 * @property int $amount
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property string $status
 */
#[Fillable(['tenant_id', 'reference', 'plan_code', 'amount', 'period_start', 'period_end', 'status', 'reminded_at', 'paid_at', 'method', 'external_reference'])]
class SaasInvoice extends Model
{
    use HasUlids;

    protected $attributes = ['status' => 'due'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'period_start' => 'immutable_date', 'period_end' => 'immutable_date', 'reminded_at' => 'datetime', 'paid_at' => 'datetime'];
    }
}
