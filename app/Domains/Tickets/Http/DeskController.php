<?php

namespace App\Domains\Tickets\Http;

use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Support\PhoneNumber;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tickets\Actions\CreateRequest;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Accueil sur tablette : une demande à la fois, puis remise à zéro. L'écran ne montre
 * jamais un dossier précédent au client suivant.
 */
class DeskController extends Controller
{
    public function show(Request $request): Response
    {
        Gate::authorize('create', Ticket::class);

        $data = $request->validate(['phone' => ['nullable', 'string', 'max:25'], 'created' => ['nullable', 'ulid']]);
        // Le retour arrière du navigateur ne doit pas rouvrir la saisie précédente.
        Inertia::encryptHistory();

        $created = isset($data['created'])
            ? Ticket::visibleTo($request->user())->withCount('media')->whereKey($data['created'])->first()
            : null;

        return Inertia::render('tickets/desk', [
            'categories' => ServiceCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'agencies' => Agency::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            // Numéro exact seulement : impossible de feuilleter le fichier client depuis la tablette.
            'known' => isset($data['phone'])
                ? Customer::where('phone', PhoneNumber::normalize($data['phone']))->first(['name', 'contact_name', 'email'])
                : null,
            'created' => $created ? [
                'id' => $created->id, 'reference' => $created->getAttribute('reference'), 'files' => $created->getAttribute('media_count'),
            ] : null,
        ]);
    }

    public function store(Request $request, CreateRequest $create): RedirectResponse
    {
        Gate::authorize('create', Ticket::class);

        $ticket = $create->handle($request->validate(RequestRules::all()), $request->user());

        Inertia::clearHistory();

        return to_route('desk.show', ['created' => $ticket->id]);
    }
}
