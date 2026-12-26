<?php

namespace App\Domains\Warranty\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $ticket_id
 * @property string|null $warranty_id
 * @property string $description
 * @property string $decision
 * @property int $extra_cost
 * @property CarbonImmutable|null $decided_at
 */
#[Fillable(['ticket_id', 'warranty_id', 'recorded_by_id', 'description', 'decision', 'decision_reason', 'decided_by_id', 'decided_at', 'extra_cost'])]
class WarrantyClaim extends TenantModel
{
    protected $attributes = ['decision' => 'pending', 'extra_cost' => 0];

    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime', 'extra_cost' => 'integer'];
    }
}
