<?php

namespace App\Domains\WorkOrders\Models;

use App\Domains\Tenancy\Models\TenantModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['work_order_id', 'user_id', 'minutes', 'spent_on', 'note'])]
class TimeEntry extends TenantModel
{
    protected function casts(): array
    {
        return ['minutes' => 'integer', 'spent_on' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
