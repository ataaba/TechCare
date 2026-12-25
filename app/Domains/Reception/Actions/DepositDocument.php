<?php

namespace App\Domains\Reception\Actions;

use App\Domains\Reception\Models\Handover;
use App\Domains\Reception\Models\Reception;
use App\Domains\Support\Signature;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;

/** Bon de dépôt et étiquette. Le QR code ne contient qu'une référence : le suivi exige un code. */
class DepositDocument
{
    public function render(Reception $reception, bool $label = false): \Barryvdh\DomPDF\PDF
    {
        $ticket = Ticket::findOrFail($reception->ticket_id);
        $tenant = Tenant::findOrFail($reception->tenant_id);
        $url = route('client.lookup', ['tenant' => $tenant->slug, 'ref' => $ticket->reference]);
        $qr = (new Builder(writer: new PngWriter, data: $url, size: 220, margin: 4))->build()->getDataUri();

        $agent = User::whereKey($reception->getAttribute('received_by_id'))->value('name');
        $signature = Signature::dataUri($reception->getAttribute('signature_path'));
        $pdf = Pdf::loadView($label ? 'pdf.label' : 'pdf.deposit', compact('reception', 'ticket', 'tenant', 'qr', 'agent', 'signature'));

        return $label ? $pdf->setPaper([0, 0, 170, 230]) : $pdf->setPaper('a4');
    }

    /** Preuve de restitution, ou de fin d'intervention quand rien n'avait été déposé. */
    public function handover(Handover $handover): \Barryvdh\DomPDF\PDF
    {
        $ticket = Ticket::whereKey($handover->getAttribute('ticket_id'))->firstOrFail();
        $tenant = Tenant::findOrFail($ticket->tenant_id);
        // Le dépôt clos par cette restitution.
        $reception = Reception::where('ticket_id', $ticket->id)->whereNotNull('returned_at')
            ->where('created_at', '<=', $handover->getAttribute('created_at'))->latest('id')->first();

        return Pdf::loadView('pdf.handover', [
            'handover' => $handover, 'ticket' => $ticket, 'tenant' => $tenant, 'reception' => $reception,
            'agent' => User::whereKey($handover->getAttribute('user_id'))->value('name'),
            'signature' => Signature::dataUri($handover->getAttribute('signature_path')),
        ])->setPaper('a4');
    }
}
