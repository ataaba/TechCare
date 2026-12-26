<?php

namespace App\Domains\Platform\Http;

use App\Domains\Platform\Support\Suspension;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        Suspension::check($request, $request->user()?->tenant);

        return $next($request);
    }
}
