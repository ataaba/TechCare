<?php

namespace App\Domains\Diagnostics\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property int $fee
 */
#[Fillable(['ticket_id', 'findings', 'tests', 'probable_cause', 'parts', 'labour', 'risks', 'report', 'estimated_days', 'fee'])]
class Diagnostic extends TenantModel
{
    protected function casts(): array
    {
        return ['fee' => 'integer'];
    }
}
