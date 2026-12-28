<?php

namespace App\Domains\Platform\Support;

use App\Domains\Tenancy\Models\Tenant;
use Illuminate\Http\Request;

/** Entreprise suspendue : consultation et export restent possibles, rien n'est supprimé. */
class Suspension
{
    /** Écritures qui restent permises : se connecter, sécuriser son compte, consulter son suivi. */
    private const ALLOWED = [
        'login.*', 'logout', 'two-factor.*', 'passkey.*', 'password.*', 'user-password.*', 'verification.*',
        'sessions.*', 'first-password.*', 'client.code', 'client.verify', 'api.public.code', 'api.public.token', 'api.token.*',
        // Payer est le moyen de sortir de la suspension.
        'subscription.checkout',
    ];

    public static function check(Request $request, ?Tenant $tenant): void
    {
        abort_if($tenant?->getAttribute('suspended_at') !== null && ! $request->isMethodSafe() && ! $request->routeIs(...self::ALLOWED),
            403, 'Abonnement suspendu : consultation et export seulement.');
    }
}
