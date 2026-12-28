<?php

namespace App\Domains\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $saas_invoice_id
 * @property string $reference
 * @property int $amount
 * @property string $status pending, paid, failed, review (argent reçu à contrôler) ou resolved
 * @property string $payment_url
 * @property CarbonImmutable $expires_at
 */
#[Fillable(['saas_invoice_id', 'reference', 'amount', 'status', 'payment_url', 'expires_at'])]
class SaasCheckout extends Model
{
    use HasUlids;

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'expires_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<SaasInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SaasInvoice::class, 'saas_invoice_id');
    }
}
