<?php

use App\Domains\Api\Http\Authenticate;
use App\Domains\Contracts\Console\RunContractsCommand;
use App\Domains\Identity\Http\EnsureAccountIsActive;
use App\Domains\Identity\Http\RequireNewPassword;
use App\Domains\Identity\Http\RequireTwoFactorForAdmins;
use App\Domains\Media\Console\RescanMediaCommand;
use App\Domains\Planning\Console\SlaAlertCommand;
use App\Domains\Platform\Console\CreateSuperAdminCommand;
use App\Domains\Platform\Console\RunSubscriptionsCommand;
use App\Domains\Platform\Console\VerifySaasCheckoutsCommand;
use App\Domains\Platform\Http\EnsureSubscription;
use App\Domains\Platform\Http\RequireFeature;
use App\Domains\Platform\Http\RequireSuperAdmin;
use App\Domains\Tenancy\Console\CreateTenantCommand;
use App\Domains\Tenancy\Http\EnsureTenantMember;
use App\Domains\Tenancy\Http\ResolvePublicTenant;
use App\Domains\Tenancy\Http\SetTenantContext;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventPageCaching;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([CreateTenantCommand::class, RescanMediaCommand::class, SlaAlertCommand::class, RunContractsCommand::class, VerifySaasCheckoutsCommand::class,
        RunSubscriptionsCommand::class, CreateSuperAdminCommand::class])
    ->withMiddleware(function (Middleware $middleware): void {
        // L'entreprise doit être connue avant la résolution des modèles dans les routes.
        $middleware->prependToPriorityList(SubstituteBindings::class, SetTenantContext::class);

        $middleware->alias(['tenant.member' => EnsureTenantMember::class, 'tenant.public' => ResolvePublicTenant::class, 'api.auth' => Authenticate::class,
            'feature' => RequireFeature::class, 'superadmin' => RequireSuperAdmin::class]);
        // Refuser avant de résoudre les modèles, sinon un compte sans entreprise provoque une erreur.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureTenantMember::class);

        $middleware->prependToPriorityList(SubstituteBindings::class, ResolvePublicTenant::class);

        $middleware->prependToPriorityList(SubstituteBindings::class, Authenticate::class);
        $middleware->throttleApi();

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            PreventPageCaching::class,
            SetTenantContext::class,
            EnsureAccountIsActive::class,
            RequireNewPassword::class,
            RequireTwoFactorForAdmins::class,
            EnsureSubscription::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('v1/*') || $request->expectsJson(),
        );
    })->create();
