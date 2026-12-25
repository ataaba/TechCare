<?php

namespace App\Domains\Billing\Actions;

use App\Domains\Billing\Enums\PaymentMethod;
use App\Domains\Billing\Models\CashSession;
use App\Domains\Billing\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** FIN-05 : une caisse par agent, écart justifié à la clôture. */
class CashRegister
{
    public function open(User $user, string $agencyId, int $openingFloat): CashSession
    {
        return DB::transaction(function () use ($user, $agencyId, $openingFloat): CashSession {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (CashSession::where('user_id', $user->id)->whereNull('closed_at')->exists()) {
                throw ValidationException::withMessages(['opening_float' => 'Votre caisse est déjà ouverte.']);
            }

            return CashSession::create(['user_id' => $user->id, 'agency_id' => $agencyId, 'opening_float' => $openingFloat]);
        });
    }

    public function close(CashSession $session, int $counted, ?string $justification): void
    {
        DB::transaction(function () use ($session, $counted, $justification): void {
            $locked = CashSession::whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->getAttribute('closed_at') !== null) {
                throw ValidationException::withMessages(['counted_cash' => 'Cette caisse est déjà clôturée.']);
            }

            $expected = $locked->opening_float
                + (int) Payment::where('cash_session_id', $locked->id)->where('method', PaymentMethod::Cash->value)->sum('amount');
            $difference = $counted - $expected;

            if ($difference !== 0 && blank($justification)) {
                throw ValidationException::withMessages(['justification' => "Justifiez l'écart de {$difference} FCFA."]);
            }

            $locked->update([
                'closed_at' => now(), 'expected_cash' => $expected, 'counted_cash' => $counted,
                'difference' => $difference, 'justification' => $justification,
            ]);
        });
    }
}
