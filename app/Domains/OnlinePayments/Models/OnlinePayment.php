<?php

namespace App\Domains\OnlinePayments\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $ticket_id
 * @property int $amount
 * @property string $provider_reference
 * @property string $status
 * @property string $idempotency_key
 */
#[Fillable(['ticket_id', 'payment_id', 'amount', 'provider', 'provider_reference', 'status', 'idempotency_key'])]
class OnlinePayment extends TenantModel
{
    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
