<?php

namespace App\Domains\WorkOrders\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $ticket_id
 */
#[Fillable(['ticket_id', 'report', 'completed_at', 'signer_name', 'signature_path'])]
class WorkOrder extends TenantModel
{
    protected $hidden = ['signature_path'];

    /** @return HasMany<ChecklistItem, $this> */
    public function checklist(): HasMany
    {
        return $this->hasMany(ChecklistItem::class)->orderBy('id');
    }

    /** @return HasMany<TimeEntry, $this> */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    /** @return HasMany<Consumable, $this> */
    public function consumables(): HasMany
    {
        return $this->hasMany(Consumable::class);
    }

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }
}
