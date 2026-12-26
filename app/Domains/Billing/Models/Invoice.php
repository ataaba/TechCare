<?php

namespace App\Domains\Billing\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $reference
 * @property string|null $ticket_id
 * @property string|null $contract_id
 * @property int $subtotal
 * @property int $tax_total
 * @property int $total
 * @property array<string, string> $customer
 * @property array{name: string, address: string|null, phone: string|null, tax_number: string|null, footer: string|null} $issuer
 * @property Carbon $created_at
 */
#[Fillable(['reference', 'ticket_id', 'contract_id', 'period_start', 'issued_by_id', 'customer', 'issuer', 'subtotal', 'tax_total', 'total'])]
class Invoice extends TenantModel
{
    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('id');
    }

    /** @return HasMany<CreditNote, $this> */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    protected function casts(): array
    {
        return ['customer' => 'array', 'issuer' => 'array', 'subtotal' => 'integer', 'tax_total' => 'integer', 'total' => 'integer'];
    }
}
