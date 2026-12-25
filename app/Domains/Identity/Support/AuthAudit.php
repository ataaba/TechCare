<?php

namespace App\Domains\Identity\Support;

use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

/** Journalise les événements de connexion dans l'entreprise du compte. Jamais de mot de passe ni de code. */
class AuthAudit
{
    public static function register(): void
    {
        Event::listen(fn (Login $event) => self::record($event->user, 'login'));
        Event::listen(fn (Logout $event) => self::record($event->user, 'logout'));
        Event::listen(fn (Failed $event) => self::record($event->user, 'login_failed'));
        Event::listen(fn (PasswordReset $event) => self::record($event->user, 'password_reset'));
        Event::listen(fn (TwoFactorAuthenticationConfirmed $event) => self::record($event->user, 'two_factor_enabled'));
        Event::listen(fn (TwoFactorAuthenticationDisabled $event) => self::record($event->user, 'two_factor_disabled'));
    }

    public static function record(mixed $user, string $action): void
    {
        // Un échec sur une adresse inconnue n'appartient à aucune entreprise : il n'est pas journalisé ici.
        if (! $user instanceof User) {
            return;
        }

        $write = fn () => activity('auth')->causedBy($user)->performedOn($user)
            ->withProperties(['ip' => request()->ip()])->log($action);

        $user->tenant_id === null ? $write() : app(TenantContext::class)->run($user->tenant_id, $write);
    }
}
