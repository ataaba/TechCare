<?php

namespace App\Domains\Warranty\Actions;

use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Actions\TransitionTicket;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Warranty\Models\Warranty;
use App\Domains\Warranty\Models\WarrantyClaim;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Réclamation liée au dossier d'origine, puis décision de prise en charge. */
class HandleClaim
{
    private const CLAIMABLE = [TicketStatus::Delivered, TicketStatus::Closed, TicketStatus::Reopened];

    public function __construct(private TransitionTicket $transition) {}

    public function open(Ticket $ticket, ?string $warrantyId, string $description, User $actor): WarrantyClaim
    {
        return DB::transaction(function () use ($ticket, $warrantyId, $description, $actor): WarrantyClaim {
            $locked = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, self::CLAIMABLE, true)) {
                $this->fail('Une réclamation porte sur un travail déjà restitué.', 'description');
            }

            if (WarrantyClaim::where('ticket_id', $ticket->id)->where('decision', 'pending')->exists()) {
                $this->fail('Une réclamation attend déjà une décision.', 'description');
            }

            // La garantie citée doit être celle de ce dossier.
            if ($warrantyId !== null && ! Warranty::where('ticket_id', $ticket->id)->whereKey($warrantyId)->exists()) {
                $this->fail('Garantie inconnue pour ce dossier.', 'warranty_id');
            }

            return WarrantyClaim::create([
                'ticket_id' => $ticket->id, 'warranty_id' => $warrantyId,
                'recorded_by_id' => $actor->id, 'description' => $description,
            ]);
        });
    }

    public function decide(WarrantyClaim $claim, bool $accept, ?string $reason, User $actor): void
    {
        DB::transaction(function () use ($claim, $accept, $reason, $actor): void {
            $locked = WarrantyClaim::whereKey($claim->id)->lockForUpdate()->firstOrFail();

            if ($locked->decision !== 'pending') {
                $this->fail('Cette réclamation est déjà traitée.', 'accept');
            }

            if (blank($reason) && (! $accept || ! $this->covered($locked))) {
                $this->fail($accept ? 'Hors garantie : indiquez pourquoi elle est tout de même prise en charge.' : 'Expliquez le refus.', 'reason');
            }

            $locked->update([
                'decision' => $accept ? 'accepted' : 'rejected', 'decision_reason' => $reason,
                'decided_by_id' => $actor->id, 'decided_at' => now(),
            ]);
            $ticket = Ticket::whereKey($locked->ticket_id)->firstOrFail();

            if ($accept && $ticket->status !== TicketStatus::Reopened) {
                $this->transition->handle($ticket, TicketStatus::Reopened, $actor, $reason ?? $locked->description);
            }
        });
    }

    /** La garantie citée court-elle encore à la date de la réclamation ? */
    public function covered(WarrantyClaim $claim): bool
    {
        if ($claim->warranty_id === null) {
            return false;
        }

        $warranty = Warranty::whereKey($claim->warranty_id)->firstOrFail();
        $timezone = Tenant::whereKey($claim->tenant_id)->firstOrFail()->timezone;

        return $claim->getAttribute('created_at')->setTimezone($timezone)->toDateString() <= $warranty->ends_on->toDateString();
    }

    private function fail(string $message, string $field): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
