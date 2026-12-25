<?php

namespace App\Domains\WorkOrders\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['ticket_id', 'checked_by_id', 'passed', 'notes'])]
class QualityCheck extends TenantModel
{
    protected function casts(): array
    {
        return ['passed' => 'boolean'];
    }
}
