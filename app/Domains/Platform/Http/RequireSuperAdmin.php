<?php

namespace App\Domains\Platform\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        // Introuvable pour les autres : la console n'est pas annoncée.
        abort_unless((bool) $request->user()?->is_super_admin, 404);

        return $next($request);
    }
}
