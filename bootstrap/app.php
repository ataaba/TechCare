<?php

use App\Domains\Identity\Http\EnsureAccountIsActive;
use App\Domains\Identity\Http\RequireTwoFactorForAdmins;
use App\Domains\Media\Console\RescanMediaCommand;
use App\Domains\Tenancy\Console\CreateTenantCommand;
use App\Domains\Tenancy\Http\EnsureTenantMember;
use App\Domains\Tenancy\Http\ResolvePublicTenant;
use App\Domains\Tenancy\Http\SetTenantContext;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([CreateTenantCommand::class, RescanMediaCommand::class])
    ->withMiddleware(function (Middleware $middleware): void {
        // L'entreprise doit être connue avant la résolution des modèles dans les routes.
        $middleware->prependToPriorityList(SubstituteBindings::class, SetTenantContext::class);

        $middleware->alias(['tenant.member' => EnsureTenantMember::class, 'tenant.public' => ResolvePublicTenant::class]);
        // Refuser avant de résoudre les modèles, sinon un compte sans entreprise provoque une erreur.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureTenantMember::class);

        $middleware->prependToPriorityList(SubstituteBindings::class, ResolvePublicTenant::class);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            SetTenantContext::class,
            EnsureAccountIsActive::class,
            RequireTwoFactorForAdmins::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
