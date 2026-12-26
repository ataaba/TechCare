<?php

namespace App\Domains\Api\Http;

use App\Domains\Api\ClientToken;
use App\Domains\Identity\Enums\Role;
use App\Domains\Platform\Support\Suspension;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Jeton du personnel (Sanctum) ou jeton client, selon la route : « staff », « client » ou « any ».
 * L'entreprise vient toujours du jeton, et elle est connue avant la résolution des modèles.
 */
class Authenticate
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next, string $mode): Response
    {
        $bearer = (string) $request->bearerToken();

        return $mode !== 'staff' && str_starts_with($bearer, ClientToken::PREFIX)
            ? $this->client($request, $next, $bearer)
            : $this->staff($request, $next, $mode);
    }

    private function client(Request $request, Closure $next, string $bearer): Response
    {
        $token = ClientToken::read($bearer);
        $tenant = $token ? Tenant::whereKey($token['tenant'])->where('is_active', true)->first() : null;
        abort_if($token === null || $tenant === null, 401);
        Suspension::check($request, $tenant);
        $request->attributes->set('client_ticket', $token['ticket']);

        return $this->within($token['tenant'], fn () => $next($request));
    }

    private function staff(Request $request, Closure $next, string $mode): Response
    {
        $user = $mode === 'client' ? null : Auth::guard('sanctum')->user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->tenant_id !== null && $user->canSignIn() && $user->email_verified_at !== null, 403);
        Auth::shouldUse('sanctum');

        Suspension::check($request, $user->tenant);

        return $this->within($user->tenant_id, function () use ($request, $next, $user) {
            // SEC-01 : la règle des écrans vaut aussi pour l'API.
            abort_if(config('techcare.require_admin_two_factor') && $user->two_factor_confirmed_at === null
                && $user->hasRole(Role::Admin->value), 403, 'Activez la double authentification.');

            return $next($request);
        });
    }

    /** @param  Closure(): Response  $callback */
    private function within(string $tenantId, Closure $callback): Response
    {
        $this->context->set($tenantId);

        try {
            return $callback();
        } finally {
            $this->context->clear();
        }
    }
}
