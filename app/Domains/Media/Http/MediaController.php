<?php

namespace App\Domains\Media\Http;

use App\Domains\Media\Actions\StoreMedia;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Storage\MultipartStorage;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Http\ClientSession;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    public function store(Request $request, Ticket $ticket, StoreMedia $store): RedirectResponse
    {
        Gate::authorize('view', $ticket);

        $data = $request->validate(['file' => ['required', 'file'], 'stage' => ['required', 'in:request,before,after,reception']]);
        $store->handle($ticket, $request->file('file'), $request->user(), $data['stage']);

        return back();
    }

    public function storeFromClient(Request $request, Ticket $ticket, StoreMedia $store): RedirectResponse
    {
        ClientSession::ensure($request, $ticket);
        // Le client joint ses fichiers tant que la demande n'est pas prise en charge.
        abort_unless($ticket->status === TicketStatus::Received, 403);

        $request->validate(['file' => ['required', 'file']]);
        $store->handle($ticket, $request->file('file'));

        return back();
    }

    public function show(Media $media, MultipartStorage $storage): StreamedResponse|RedirectResponse
    {
        Gate::authorize('view', Ticket::findOrFail($media->getAttribute('ticket_id')));
        abort_unless($media->getAttribute('status') === 'clean', 404);

        // Sur R2 : lien signé de courte durée, qui permet aussi d'avancer dans une vidéo.
        if ($storage->available()) {
            return redirect()->away(Storage::disk(config('techcare.media.disk'))->temporaryUrl($media->getAttribute('path'), now()->addMinutes(5)));
        }

        return Storage::disk(config('techcare.media.disk'))->response($media->getAttribute('path'), $media->getAttribute('original_name'), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
