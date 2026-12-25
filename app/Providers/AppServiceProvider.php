<?php

namespace App\Providers;

use App\Domains\Identity\Actions\RevokeSessions;
use App\Domains\Identity\Policies\UserPolicy;
use App\Domains\Identity\Support\AuthAudit;
use App\Domains\Media\Scanning\ClamAvScanner;
use App\Domains\Media\Scanning\NullScanner;
use App\Domains\Media\Scanning\VirusScanner;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Policies\AgencyPolicy;
use App\Domains\Tenancy\Support\QueueTenancy;
use App\Domains\Tenancy\TenantContext;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Notifications\TicketNotifier;
use App\Domains\Tickets\Policies\TicketPolicy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);

        $this->app->bind(VirusScanner::class, function (): VirusScanner {
            if (config('techcare.media.antivirus') === 'clamav') {
                return new ClamAvScanner(config('techcare.media.clamav.host'), (int) config('techcare.media.clamav.port'));
            }

            // En production, un fichier ne sort jamais de quarantaine sans analyse.
            throw_if($this->app->isProduction(), RuntimeException::class, 'Antivirus obligatoire en production.');

            return new NullScanner;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Agency::class, AgencyPolicy::class);
        Gate::policy(Ticket::class, TicketPolicy::class);

        Event::listen(NotificationSent::class, TicketNotifier::markSent(...));

        // Anti-spam des formulaires publics et limitation des codes OTP.
        RateLimiter::for('public-request', fn (Request $request) => [Limit::perMinute(5)->by($request->ip()), Limit::perDay(40)->by($request->ip())]);
        RateLimiter::for('otp', fn (Request $request) => [Limit::perMinute(5)->by($request->ip()), Limit::perHour(10)->by($request->path().'|'.mb_strtoupper(trim((string) $request->string('reference'))))]);

        QueueTenancy::register();
        AuthAudit::register();

        // Choisir son mot de passe depuis l'invitation prouve la possession de l'adresse.
        Event::listen(function (PasswordReset $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            if (! $event->user->hasVerifiedEmail()) {
                $event->user->markEmailAsVerified();
            }

            // Mot de passe oublié : toute session ouverte avec l'ancien est fermée.
            app(RevokeSessions::class)->handle($event->user);
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
