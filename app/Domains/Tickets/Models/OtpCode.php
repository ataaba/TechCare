<?php

namespace App\Domains\Tickets\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['ticket_id', 'code_hash', 'attempts', 'expires_at', 'consumed_at'])]
class OtpCode extends TenantModel
{
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'consumed_at' => 'datetime'];
    }
}
