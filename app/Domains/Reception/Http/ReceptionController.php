<?php

namespace App\Domains\Reception\Http;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Reception\Actions\DepositDocument;
use App\Domains\Reception\Actions\ReceiveDevice;
use App\Domains\Reception\Actions\ReturnDevice;
use App\Domains\Reception\Models\CustodyTransfer;
use App\Domains\Reception\Models\Handover;
use App\Domains\Reception\Models\Reception;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ReceptionController extends Controller
{
    public function store(Request $request, Ticket $ticket, ReceiveDevice $receive): RedirectResponse
    {
        $this->authorizeFrontDesk($request, $ticket);

        $data = $request->validate([
            'condition' => ['required', 'string', 'max:1000'],
            'accessories' => ['nullable', 'string', 'max:500'],
            'serial_number' => ['nullable', 'string', 'max:80'],
            'visible_defects' => ['nullable', 'string', 'max:1000'],
            'signature' => ['required', 'string'],
        ]);

        $receive->handle($ticket, collect($data)->except('signature')->all(), $request->string('signature')->toString(), $request->user());

        return back();
    }

    public function handover(Request $request, Ticket $ticket, ReturnDevice $returnDevice): RedirectResponse
    {
        $this->authorizeFrontDesk($request, $ticket);

        $request->validate(['recipient_name' => ['required', 'string', 'max:255'], 'signature' => ['required', 'string']]);
        $returnDevice->handle($ticket, $request->string('recipient_name')->toString(), $request->string('signature')->toString(), $request->user());

        return back();
    }

    public function transfer(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('view', $ticket);
        abort_unless($request->user()->canAny([Permission::CreateTickets->value, Permission::WriteDiagnostics->value]), 403);

        // Le registre suit un appareil réellement en dépôt.
        if (! Reception::where('ticket_id', $ticket->id)->whereNull('returned_at')->exists()) {
            throw ValidationException::withMessages(['ticket' => 'Aucun appareil en dépôt pour ce dossier.']);
        }

        $data = $request->validate([
            'from_location' => ['required', 'string', 'max:120'],
            'to_location' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        CustodyTransfer::create([...$data, 'ticket_id' => $ticket->id, 'user_id' => $request->user()->id]);

        return back();
    }

    public function document(Request $request, Ticket $ticket, DepositDocument $document): Response
    {
        Gate::authorize('view', $ticket);

        $reception = Reception::where('ticket_id', $ticket->id)->latest('id')->firstOrFail();
        $label = $request->boolean('label');

        return $document->render($reception, $label)->stream(($label ? 'etiquette-' : 'depot-').$reception->reference.'.pdf');
    }

    public function handoverDocument(Ticket $ticket, DepositDocument $document): Response
    {
        Gate::authorize('view', $ticket);
        $handover = Handover::where('ticket_id', $ticket->id)->latest('id')->firstOrFail();

        return $document->handover($handover)->stream("restitution-{$ticket->reference}.pdf");
    }

    private function authorizeFrontDesk(Request $request, Ticket $ticket): void
    {
        Gate::authorize('view', $ticket);
        abort_unless($request->user()->can(Permission::CreateTickets->value), 403);
    }
}
