<?php

namespace App\Domains\Tickets\Policies;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Identity\Enums\Role;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TicketPolicy
{
    public function view(User $user, Ticket $ticket): Response
    {
        return $user->tenant_id === $ticket->getAttribute('tenant_id')
            && Ticket::visibleTo($user)->whereKey($ticket->id)->exists()
                ? Response::allow()
                : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::CreateTickets->value);
    }

    public function assign(User $user, Ticket $ticket): Response
    {
        return $this->view($user, $ticket)->allowed() && $user->can(Permission::AssignTickets->value)
            ? Response::allow() : Response::deny();
    }

    /** Changement de statut choisi à la main. */
    public function transition(User $user, Ticket $ticket, TicketStatus $to): Response
    {
        if ($this->view($user, $ticket)->denied()) {
            return Response::denyAsNotFound();
        }

        // Exceptions aux statuts automatiques : restituer un appareil sans réparation.
        $returnUnrepaired = $to === TicketStatus::Ready
            && in_array($ticket->status, [TicketStatus::Unrepairable, TicketStatus::QuoteRefused], true);

        if ($to->isAutomatic() && ! $returnUnrepaired) {
            return Response::deny('Ce statut découle d’une opération, il ne se choisit pas.');
        }

        if ($user->hasRole([Role::Admin->value, Role::Operations->value])) {
            return Response::allow();
        }

        $allowed = match (true) {
            $user->hasRole(Role::Technician->value) => [TicketStatus::Diagnosis, TicketStatus::InProgress, TicketStatus::WaitingParts, TicketStatus::WaitingCustomer, TicketStatus::Unrepairable],
            $user->hasRole(Role::Assistant->value) => [TicketStatus::Cancelled, TicketStatus::Closed, TicketStatus::WaitingCustomer, TicketStatus::Ready],
            default => [],
        };

        // Reprendre après une attente suit la même règle que la mise en attente.
        $resuming = $ticket->status->isHold() && $to === $ticket->status_before_hold && $allowed !== [];

        return $resuming || in_array($to, $allowed, true) ? Response::allow() : Response::deny();
    }
}
