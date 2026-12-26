<?php

namespace App\Domains\Platform\Http;

use App\Domains\Platform\Support\Quota;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireFeature
{
    public function __construct(private Quota $quota) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless($this->quota->allows($feature, $request->user()?->tenant_id), 403, 'Cette fonction n’est pas comprise dans votre offre.');

        return $next($request);
    }
}
