<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Une page connectée ne reste pas dans le cache du navigateur, sur un poste partagé. */
class PreventPageCaching
{
    public function handle(Request $request, Closure $next): Response
    {
        $signedIn = $request->user() !== null;
        $response = $next($request);

        // Aussi à la déconnexion et à la connexion : l'état d'avant ou d'après la requête compte.
        if ($signedIn || Auth::hasUser()) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
