<?php

namespace App\Http\Controllers\Settings;

use App\Domains\Identity\Actions\RevokeSessions;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** SEC-01 : chacun voit ses sessions ouvertes et peut les fermer. */
class SessionController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('settings/sessions', [
            'sessions' => DB::table(config('session.table', 'sessions'))->where('user_id', $request->user()->id)
                ->orderByDesc('last_activity')->get(['id', 'ip_address', 'user_agent', 'last_activity'])
                // L'identifiant de session ne sort jamais : seule son empreinte sert à la désigner.
                ->map(fn (object $s) => [
                    'key' => hash('sha256', $s->id), 'ip_address' => $s->ip_address, 'user_agent' => $s->user_agent,
                    'last_activity' => $s->last_activity, 'current' => $s->id === $request->session()->getId(),
                ]),
        ]);
    }

    /** Ferme tout sauf la session en cours, jetons d'API compris. */
    public function destroyOthers(Request $request, RevokeSessions $revoke): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $revoke->handle($request->user(), $request->session()->getId());
        activity('auth')->performedOn($request->user())->log('sessions_revoked');

        return back();
    }

    public function destroy(Request $request, string $key): RedirectResponse
    {
        $table = DB::table(config('session.table', 'sessions'))->where('user_id', $request->user()->id);
        $id = (clone $table)->pluck('id')->first(fn (string $id) => hash('sha256', $id) === $key);
        abort_if($id === null || $id === $request->session()->getId(), 404);
        $table->where('id', $id)->delete();
        // Sans cela, un appareil « resté connecté » reviendrait de lui-même. Le jeton est commun à
        // tous les appareils : les autres gardent leur session, mais plus la reconnexion automatique.
        $request->user()->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        return back();
    }
}
