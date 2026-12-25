<?php

namespace App\Domains\Diagnostics\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['diagnostic_id', 'user_id', 'snapshot'])]
class DiagnosticRevision extends TenantModel
{
    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }
}
