<?php

namespace App\Domains\Tickets\Models;

use App\Domains\Tenancy\Models\TenantModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ticket_id', 'from_status', 'to_status', 'user_id', 'reason', 'is_exception'])]
class TicketStatusEvent extends TenantModel
{
    protected function casts(): array
    {
        return ['is_exception' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
