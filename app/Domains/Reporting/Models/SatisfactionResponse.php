<?php

namespace App\Domains\Reporting\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['ticket_id', 'rating', 'comment'])]
class SatisfactionResponse extends TenantModel
{
    protected function casts(): array
    {
        return ['rating' => 'integer'];
    }
}
