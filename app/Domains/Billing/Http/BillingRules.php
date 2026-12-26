<?php

namespace App\Domains\Billing\Http;

use App\Domains\Billing\Enums\PaymentMethod;
use Illuminate\Validation\Rule;

/** Mêmes règles pour les écrans et pour l'API. */
class BillingRules
{
    /** @return array<string, mixed> */
    public static function invoice(): array
    {
        return [
            'lines' => ['array', 'max:50'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity_milli' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.unit_price' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ];
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $lines
     * @return list<array{description: string, quantity_milli: int, unit_price: int}>
     */
    public static function lines(array $lines): array
    {
        return array_values(array_map(fn (array $l) => [
            'description' => (string) $l['description'],
            'quantity_milli' => (int) $l['quantity_milli'],
            'unit_price' => (int) $l['unit_price'],
        ], $lines));
    }

    /** @return array<string, mixed> */
    public static function payment(bool $refund): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'method' => ['required', Rule::enum(PaymentMethod::class)->except([PaymentMethod::Online])],
            'idempotency_key' => ['required', 'uuid'],
            // Hors espèces, la référence de la transaction est obligatoire pour le rapprochement.
            'external_reference' => ['nullable', 'required_unless:method,especes', 'string', 'max:80'],
            'note' => [Rule::requiredIf($refund), 'nullable', 'string', 'max:500'],
        ];
    }
}
