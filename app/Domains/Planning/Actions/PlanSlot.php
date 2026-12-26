<?php

namespace App\Domains\Planning\Actions;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Planning\Models\PlannedSlot;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Notifications\TicketNotifier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Place ou déplace un créneau, sans double réservation d'un technicien. */
class PlanSlot
{
    public function __construct(private TicketNotifier $notifier) {}

    /** @param  array{technician_id: string, kind: string, starts_at: string, ends_at: string, address?: ?string, fee?: ?int, notes?: ?string}  $data */
    public function handle(Ticket $ticket, array $data, User $actor, ?PlannedSlot $slot = null, bool $notify = false): PlannedSlot
    {
        return DB::transaction(function () use ($ticket, $data, $actor, $slot, $notify): PlannedSlot {
            if (in_array($ticket->status, [TicketStatus::Delivered, TicketStatus::Closed, TicketStatus::Cancelled], true)) {
                $this->fail('Ce dossier est terminé.', 'starts_at');
            }

            if ($slot !== null && $slot->status !== 'planned') {
                $this->fail('Ce créneau est déjà clos.', 'starts_at');
            }

            $tenant = Tenant::whereKey($ticket->tenant_id)->firstOrFail();
            // Sans fuseau indiqué, l'heure saisie est celle de l'entreprise.
            $start = CarbonImmutable::parse($data['starts_at'], $tenant->timezone)->utc();
            $end = CarbonImmutable::parse($data['ends_at'], $tenant->timezone)->utc();

            if ($end <= $start || $start->diffInHours($end) > 24) {
                $this->fail('La fin doit suivre le début, dans les 24 heures.', 'ends_at');
            }

            if ($start->isPast()) {
                $this->fail('Le créneau doit être à venir.', 'starts_at');
            }

            $technician = User::forCurrentTenant()->whereKey($data['technician_id'])->firstOrFail();

            if (! $technician->is_active || ! $technician->can(Permission::WriteDiagnostics->value)
                || ! $technician->agencies()->whereKey($ticket->agency_id)->exists()) {
                $this->fail('Cette personne ne peut pas intervenir sur ce dossier.', 'technician_id');
            }

            // Deux réservations simultanées du même technicien passent l'une après l'autre.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["slot|{$technician->id}"]);

            if (PlannedSlot::where('technician_id', $technician->id)->where('status', '!=', 'cancelled')
                ->when($slot, fn ($q) => $q->whereKeyNot($slot?->id))
                ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                $this->fail('Ce technicien est déjà pris sur ce créneau.', 'starts_at');
            }

            $slot ??= new PlannedSlot(['ticket_id' => $ticket->id, 'created_by_id' => $actor->id]);
            $slot->fill([
                'technician_id' => $technician->id, 'kind' => $data['kind'], 'starts_at' => $start, 'ends_at' => $end,
                'address' => $data['address'] ?? null, 'fee' => $data['fee'] ?? 0, 'notes' => $data['notes'] ?? null,
            ])->save();

            // Le client est concerné dès qu'on se déplace : le rendez-vous du dossier suit.
            if ($notify) {
                $ticket->update(['appointment_at' => $start]);
                $this->notifier->send($ticket, 'appointment', 'Date : '.$tenant->localTime($start, 'd/m/Y à H:i'));
            }

            return $slot;
        });
    }

    private function fail(string $message, string $field): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
