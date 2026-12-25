<?php

namespace App\Domains\Tenancy\Http;

use App\Domains\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetTenantContext
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $request->user()?->tenant_id;

        if ($tenantId === null) {
            return $next($request);
        }

        $this->context->set($tenantId);

        try {
            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}
