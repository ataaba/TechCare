<?php

namespace App\Http\Middleware;

use App\Domains\Media\Storage\MultipartStorage;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // Déposer public/images/logo.svg (ou .png, .webp) suffit à l'afficher partout.
            'logo' => fn () => collect(['svg', 'png', 'webp'])->map(fn (string $ext) => "images/logo.{$ext}")
                ->filter(fn (string $path) => is_file(public_path($path)))->map(fn (string $path) => "/{$path}")->first(),
            // Indique à la page si les fichiers peuvent partir directement vers le stockage.
            'directUpload' => fn () => app(MultipartStorage::class)->available(),
            'signupEnabled' => (bool) config('techcare.signup.enabled'),
            'auth' => [
                'user' => $request->user(),
                // Sert à masquer les boutons ; le serveur revérifie toujours.
                'permissions' => fn () => $request->user()?->tenant_id
                    ? $request->user()->getAllPermissions()->pluck('name')
                    : [],
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
