<?php

namespace App\Domains\Planning\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $ticket_id
 * @property string $technician_id
 * @property string $kind
 * @property string $status
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 */
#[Fillable(['ticket_id', 'technician_id', 'created_by_id', 'kind', 'starts_at', 'ends_at', 'status', 'address', 'fee', 'notes'])]
class PlannedSlot extends TenantModel
{
    protected $attributes = ['status' => 'planned', 'fee' => 0];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'fee' => 'integer'];
    }
}
