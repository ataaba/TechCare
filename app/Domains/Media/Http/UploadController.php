<?php

namespace App\Domains\Media\Http;

use App\Domains\Media\Actions\DirectUpload;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Storage\MultipartStorage;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Http\ClientSession;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Personnel et client partagent les mêmes opérations ; seul le droit d'accès diffère.
 * Réponses en JSON : ces appels sont faits en arrière-plan par la page.
 */
class UploadController extends Controller
{
    public function __construct(private DirectUpload $uploads, private MultipartStorage $storage) {}

    public function store(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorizeAccess($request, $ticket);
        // Sans stockage compatible, la page utilise l'envoi classique.
        abort_unless($this->storage->available(), 409, 'Envoi direct indisponible.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1'],
            'mime' => ['required', 'string', 'max:60'],
            'stage' => ['nullable', 'in:request,before,after,reception'],
        ]);
        $staff = $this->isStaffRoute($request);
        $media = $this->uploads->start(
            $ticket, $data['name'], (int) $data['size'], $data['mime'],
            $staff ? $request->user() : null, $staff ? ($data['stage'] ?? 'request') : 'request',
        );

        return response()->json($this->uploads->pending($media), 201);
    }

    /** Reprise après coupure. */
    public function show(Request $request, Ticket $ticket, Media $media): JsonResponse
    {
        return response()->json($this->uploads->pending($this->uploadOf($request, $ticket, $media)));
    }

    public function complete(Request $request, Ticket $ticket, Media $media): Response
    {
        $this->uploads->finish($this->uploadOf($request, $ticket, $media));

        return response()->noContent();
    }

    public function destroy(Request $request, Ticket $ticket, Media $media): Response
    {
        $this->uploads->cancel($this->uploadOf($request, $ticket, $media));

        return response()->noContent();
    }

    private function uploadOf(Request $request, Ticket $ticket, Media $media): Media
    {
        $this->authorizeAccess($request, $ticket);
        abort_unless($media->getAttribute('ticket_id') === $ticket->id && $media->getAttribute('status') === 'uploading', 404);
        // Un client ne touche pas aux envois du personnel.
        abort_if(! $this->isStaffRoute($request) && $media->getAttribute('uploaded_by_id') !== null, 404);

        return $media;
    }

    private function authorizeAccess(Request $request, Ticket $ticket): void
    {
        if ($this->isStaffRoute($request)) {
            Gate::authorize('view', $ticket);

            return;
        }

        ClientSession::ensure($request, $ticket);
        abort_unless($ticket->status === TicketStatus::Received, 403);
    }

    private function isStaffRoute(Request $request): bool
    {
        return ! str_starts_with((string) $request->route()?->getName(), 'client.');
    }
}
