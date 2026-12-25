<?php

namespace App\Domains\WorkOrders\Models;

use App\Domains\Tenancy\Models\TenantModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $work_order_id
 */
#[Fillable(['work_order_id', 'label', 'done_at', 'done_by_id'])]
class ChecklistItem extends TenantModel
{
    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by_id');
    }
}
