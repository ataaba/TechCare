<?php

namespace App\Domains\Tenancy\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Les écrans métier sont réservés aux comptes d'une entreprise (pas au superadministrateur). */
class EnsureTenantMember
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->tenant_id === null, 403);

        return $next($request);
    }
}
