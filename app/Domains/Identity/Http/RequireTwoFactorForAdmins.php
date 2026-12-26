<?php

namespace App\Domains\Identity\Http;

use App\Domains\Identity\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** SEC-01 : double authentification obligatoire pour les administrateurs. */
class RequireTwoFactorForAdmins
{
    /** Routes nécessaires pour activer la double authentification ou quitter. */
    private const ALLOWED = [
        'security.edit', 'two-factor.*', 'passkey.*', 'password.*', 'user-password.*',
        'verification.*', 'profile.*', 'logout', 'sessions.*', 'first-password.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null
            || ! config('techcare.require_admin_two_factor')
            || $user->two_factor_confirmed_at !== null
            || $request->routeIs(...self::ALLOWED)
            || ! ($user->is_super_admin || $user->hasRole(Role::Admin->value))) {
            return $next($request);
        }

        return to_route('security.edit')->with('status', 'Activez la double authentification pour continuer.');
    }
}
