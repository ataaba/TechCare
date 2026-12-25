<?php

namespace App\Domains\Tickets\Actions;

use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** INT-01 : priorité réelle, catégorie, agence, mode et délai cible. */
class QualifyTicket
{
    private const DEFAULT_SLA_HOURS = ['urgente' => 8, 'haute' => 24, 'normale' => 72, 'basse' => 168];

    public function __construct(private TransitionTicket $transition) {}

    /** @param  array{priority: string, category_id: string, agency_id: string, service_mode: string, address?: string|null}  $data */
    public function handle(Ticket $ticket, array $data, User $actor, ?int $version = null): void
    {
        DB::transaction(function () use ($ticket, $data, $actor, $version): void {
            $locked = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $first = in_array($locked->status, [TicketStatus::Received, TicketStatus::Reopened], true);

            if ($first) {
                $this->transition->handle($ticket, TicketStatus::Qualified, $actor, expectedVersion: $version);
            } else {
                $this->checkCorrection($locked, $data['agency_id'], $version);
            }

            // Une correction ne remet pas le délai à zéro : il court depuis la qualification.
            $since = $first ? now() : ($locked->statusEvents()->reorder()->latest('id')
                ->where('to_status', TicketStatus::Qualified->value)->first()?->getAttribute('created_at') ?? now());

            $tenant = Tenant::findOrFail($ticket->tenant_id);
            $hours = (int) $tenant->setting("sla_hours.{$data['priority']}", self::DEFAULT_SLA_HOURS[$data['priority']]);

            // Heures calendaires ; les horaires et pauses du SLA relèvent du lot 2.
            $ticket->update([...$data, 'due_at' => $since->copy()->addHours($hours)]);

            if (! $first) {
                $ticket->forceFill(['version' => $locked->version + 1])->save();
            }
        });
    }

    private function checkCorrection(Ticket $ticket, string $agencyId, ?int $version): void
    {
        if ($version !== null && $ticket->version !== $version) {
            throw ValidationException::withMessages(['status' => 'Ce dossier a changé entre-temps. Rechargez la page.']);
        }

        if (in_array($ticket->status, [TicketStatus::Ready, TicketStatus::Delivered, TicketStatus::Closed, TicketStatus::Cancelled], true)) {
            throw ValidationException::withMessages(['status' => 'Ce dossier ne peut plus être modifié.']);
        }

        if ($ticket->technician_id !== null && $ticket->getAttribute('agency_id') !== $agencyId
            && ! User::findOrFail($ticket->technician_id)->agencies()->whereKey($agencyId)->exists()) {
            throw ValidationException::withMessages(['agency_id' => 'Le technicien affecté ne travaille pas dans cette agence.']);
        }
    }
}
