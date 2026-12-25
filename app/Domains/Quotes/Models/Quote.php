<?php

namespace App\Domains\Quotes\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $reference
 * @property string $ticket_id
 */
#[Fillable(['ticket_id', 'reference'])]
class Quote extends TenantModel
{
    /** @return HasMany<QuoteVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(QuoteVersion::class)->orderBy('number');
    }
}
