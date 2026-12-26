<?php

namespace App\Domains\Crm\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $type
 * @property string $name
 * @property string|null $contact_name
 * @property string $phone
 * @property string|null $email
 * @property string $owner_id
 * @property string $stage
 * @property string|null $customer_id
 */
#[Fillable(['type', 'name', 'contact_name', 'phone', 'email', 'source', 'owner_id', 'stage', 'estimated_amount', 'next_follow_up_on', 'lost_reason', 'customer_id', 'converted_at'])]
class Prospect extends TenantModel
{
    public const OPEN = ['nouveau', 'contacte', 'devis'];

    protected $attributes = ['stage' => 'nouveau', 'estimated_amount' => 0];

    /** @return HasMany<ProspectNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(ProspectNote::class)->orderBy('id');
    }

    protected function casts(): array
    {
        return ['estimated_amount' => 'integer', 'next_follow_up_on' => 'immutable_date', 'converted_at' => 'datetime'];
    }
}
