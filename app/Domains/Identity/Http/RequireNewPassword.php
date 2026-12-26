<?php

namespace App\Domains\Identity\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Un mot de passe provisoire se remplace avant toute autre action. */
class RequireNewPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->must_change_password || $request->routeIs('first-password.*', 'logout')) {
            return $next($request);
        }

        return to_route('first-password.edit');
    }
}
