<?php

namespace App\Domains\Planning\Support;

use App\Domains\Contracts\Models\Contract;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;

/**
 * INT-06 : délai cible en heures ouvrées. Les attentes (client, pièces, réponse au devis) le
 * repoussent ; le délai total réel reste lisible dans l'historique des statuts.
 */
class Sla
{
    private const DEFAULT_HOURS = ['urgente' => 8, 'haute' => 24, 'normale' => 72, 'basse' => 168];

    private const PAUSES = [TicketStatus::WaitingCustomer, TicketStatus::WaitingParts, TicketStatus::QuotePending];

    public function deadline(Ticket $ticket, string $priority): \DateTimeInterface
    {
        $tenant = Tenant::whereKey($ticket->tenant_id)->firstOrFail();
        // Le contrat prime sur le délai de l'entreprise.
        $contractHours = Contract::whereKey($ticket->getAttribute('contract_id'))->value('sla_hours');
        $hours = (int) ($contractHours ?? $tenant->setting("sla_hours.{$priority}", self::DEFAULT_HOURS[$priority]));
        // Le délai court depuis la qualification, pas depuis la dernière correction.
        $since = $ticket->statusEvents()->reorder()->latest('id')->where('to_status', TicketStatus::Qualified->value)
            ->first()?->getAttribute('created_at') ?? now();

        return $this->calendar($tenant)->add($since, $hours * 60 + (int) $ticket->getAttribute('sla_paused_minutes'));
    }

    /** À appeler pour chaque changement de statut, avant l'enregistrement du dossier. */
    public function onTransition(Ticket $ticket, TicketStatus $to): void
    {
        // Reprise sous garantie : un nouveau délai sera fixé à la qualification.
        if ($to === TicketStatus::Reopened) {
            $ticket->forceFill(['due_at' => null, 'sla_paused_at' => null, 'sla_paused_minutes' => 0, 'sla_alerted_at' => null]);

            return;
        }

        $pausedAt = $ticket->getAttribute('sla_paused_at');

        if (in_array($to, self::PAUSES, true)) {
            $ticket->forceFill(['sla_paused_at' => $pausedAt ?? now()]);

            return;
        }

        if ($pausedAt === null) {
            return;
        }

        $calendar = $this->calendar(Tenant::whereKey($ticket->tenant_id)->firstOrFail());
        $minutes = $calendar->between($pausedAt, now());
        $due = $ticket->getAttribute('due_at');

        if ($due !== null && $minutes > 0) {
            $due = $calendar->add($due, $minutes);
        }

        $ticket->forceFill([
            'due_at' => $due, 'sla_paused_at' => null,
            'sla_paused_minutes' => (int) $ticket->getAttribute('sla_paused_minutes') + $minutes,
            // Un délai redevenu futur pourra de nouveau être signalé.
            'sla_alerted_at' => $due !== null && $due > now() ? null : $ticket->getAttribute('sla_alerted_at'),
        ]);
    }

    private function calendar(Tenant $tenant): BusinessTime
    {
        return new BusinessTime((array) $tenant->setting('business_hours', []), $tenant->timezone);
    }
}
