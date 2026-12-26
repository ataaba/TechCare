<?php

namespace App\Domains\Warranty\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $ticket_id
 * @property string $label
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 */
#[Fillable(['ticket_id', 'catalog_item_id', 'label', 'starts_on', 'ends_on'])]
class Warranty extends TenantModel
{
    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }
}
