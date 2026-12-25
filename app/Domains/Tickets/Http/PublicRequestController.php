<?php

namespace App\Domains\Tickets\Http;

use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tickets\Actions\CreateRequest;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicRequestController extends Controller
{
    private const PRIVACY_NOTICE = 'Les informations et fichiers transmis servent uniquement à {entreprise} pour traiter votre demande et vous tenir informé. Vous pouvez demander à les consulter ou à les corriger en contactant l’entreprise.';

    public function create(Request $request): Response
    {
        $tenant = $request->attributes->get('tenant');

        return Inertia::render('public/request', [
            'company' => $tenant->only(['name', 'slug', 'phone', 'address']),
            'privacyNotice' => $tenant->setting('documents.privacy_notice') ?: str_replace('{entreprise}', $tenant->name, self::PRIVACY_NOTICE),
            'categories' => ServiceCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'agencies' => Agency::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, CreateRequest $create): RedirectResponse
    {
        // Champ piège invisible : un robot le remplit.
        $request->validate(['website' => ['prohibited']]);

        $ticket = $create->handle($request->validate(RequestRules::all()));

        ClientSession::grant($request, $ticket);

        return to_route('client.tickets.show', ['tenant' => $request->attributes->get('tenant')->slug, 'ticket' => $ticket->id]);
    }
}
