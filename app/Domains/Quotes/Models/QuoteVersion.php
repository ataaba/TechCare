<?php

namespace App\Domains\Quotes\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $quote_id
 * @property int $number
 * @property string $status draft, sent, accepted, refused ou superseded
 * @property int $total
 * @property int $tax_total
 * @property int $subtotal
 * @property Carbon|null $valid_until
 */
#[Fillable([
    'quote_id', 'number', 'status', 'subtotal', 'discount_total', 'tax_total', 'total', 'valid_until', 'delay_days',
    'conditions', 'sent_at', 'decided_at', 'decided_via', 'decided_by_id', 'signature_path',
])]
class QuoteVersion extends TenantModel
{
    protected $hidden = ['signature_path'];

    protected function casts(): array
    {
        return [
            'number' => 'integer', 'subtotal' => 'integer', 'discount_total' => 'integer', 'tax_total' => 'integer',
            'total' => 'integer', 'valid_until' => 'date', 'sent_at' => 'datetime', 'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Quote, $this> */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /** @return HasMany<QuoteLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QuoteLine::class)->orderBy('id');
    }
}
