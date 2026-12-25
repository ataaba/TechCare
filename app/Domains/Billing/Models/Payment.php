<?php

namespace App\Domains\Billing\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Support\Carbon;

/**
 * @property string $reference
 * @property string $ticket_id
 * @property int $amount
 * @property string $method
 * @property string|null $external_reference
 * @property Carbon $created_at
 */
#[Fillable(['reference', 'ticket_id', 'recorded_by_id', 'cash_session_id', 'amount', 'method', 'external_reference', 'note', 'idempotency_key'])]
class Payment extends TenantModel
{
    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
