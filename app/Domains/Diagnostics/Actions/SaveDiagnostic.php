<?php

namespace App\Domains\Diagnostics\Actions;

use App\Domains\Diagnostics\Models\Diagnostic;
use App\Domains\Diagnostics\Models\DiagnosticRevision;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** INT-04 : chaque enregistrement est conservé dans une révision. */
class SaveDiagnostic
{
    private const OPEN = [
        TicketStatus::Diagnosis, TicketStatus::QuotePending, TicketStatus::QuoteRefused, TicketStatus::QuoteAccepted,
        TicketStatus::InProgress, TicketStatus::WaitingParts, TicketStatus::WaitingCustomer, TicketStatus::Unrepairable,
    ];

    /** L'écran ne propose la saisie que lorsqu'elle sera acceptée. */
    public static function accepts(Ticket $ticket): bool
    {
        return in_array($ticket->status, self::OPEN, true);
    }

    /** @param  array<string, mixed>  $data */
    public function handle(Ticket $ticket, array $data, User $actor): Diagnostic
    {
        return DB::transaction(function () use ($ticket, $data, $actor): Diagnostic {
            Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if (! self::accepts($ticket)) {
                throw ValidationException::withMessages(['ticket' => "Le diagnostic n'est pas ouvert à cette étape."]);
            }

            $diagnostic = Diagnostic::firstOrNew(['ticket_id' => $ticket->id]);
            // Sans saisie : on garde le montant existant, sinon le tarif de l'entreprise.
            $data['fee'] ??= $diagnostic->exists ? $diagnostic->fee : (int) Tenant::findOrFail($ticket->tenant_id)->setting('diagnostic_fee', 0);
            $diagnostic->fill($data)->save();

            DiagnosticRevision::create(['diagnostic_id' => $diagnostic->id, 'user_id' => $actor->id, 'snapshot' => $diagnostic->refresh()->only($diagnostic->getFillable())]);

            return $diagnostic;
        });
    }
}
