<?php

namespace App\Domains\Tenancy\Http;

use App\Domains\Platform\Support\Suspension;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pages publiques : l'entreprise vient du slug de l'URL. */
class ResolvePublicTenant
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Tenant::where('slug', $request->route('tenant'))->where('is_active', true)->firstOrFail();

        Suspension::check($request, $tenant);
        $request->attributes->set('tenant', $tenant);
        $request->route()?->forgetParameter('tenant');
        $previous = $this->context->id();
        $this->context->set($tenant->id);

        try {
            return $next($request);
        } finally {
            $this->context->set($previous);
        }
    }
}
