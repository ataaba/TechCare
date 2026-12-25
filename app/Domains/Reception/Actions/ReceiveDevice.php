<?php

namespace App\Domains\Reception\Actions;

use App\Domains\Customers\Models\Equipment;
use App\Domains\Reception\Models\Reception;
use App\Domains\Support\Signature;
use App\Domains\Tenancy\Support\NumberGenerator;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** INT-03 : dépôt d'un appareil contre signature. */
class ReceiveDevice
{
    public function __construct(private NumberGenerator $numbers) {}

    /** @param  array<string, mixed>  $data */
    public function handle(Ticket $ticket, array $data, string $signature, User $actor): Reception
    {
        return DB::transaction(function () use ($ticket, $data, $signature, $actor): Reception {
            $locked = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if (in_array($ticket->status, [TicketStatus::Delivered, TicketStatus::Closed, TicketStatus::Cancelled], true)) {
                throw ValidationException::withMessages(['ticket' => 'Ce dossier est terminé.']);
            }

            if (Reception::where('ticket_id', $ticket->id)->whereNull('returned_at')->exists()) {
                throw ValidationException::withMessages(['ticket' => "L'appareil est déjà en dépôt."]);
            }

            if (filled($data['serial_number'] ?? null)) {
                $this->recordSerial($locked, $data['serial_number']);
            }

            return Reception::create([
                ...$data,
                'ticket_id' => $ticket->id,
                'reference' => $this->numbers->next('reception'),
                'received_by_id' => $actor->id,
                'signature_path' => Signature::store($signature, $ticket->tenant_id),
            ]);
        });
    }

    /** Complète la fiche de l'appareil sans jamais remplacer un numéro déjà connu. */
    private function recordSerial(Ticket $ticket, string $serial): void
    {
        $customerId = $ticket->getAttribute('customer_id');
        $equipment = $ticket->equipment()->first();

        if ($equipment === null) {
            $equipment = Equipment::where('customer_id', $customerId)
                ->whereRaw('lower(serial_number) = ?', [mb_strtolower($serial)])->first()
                ?? Equipment::create(['customer_id' => $customerId, 'serial_number' => $serial]);
            $ticket->update(['equipment_id' => $equipment->id]);
        } elseif (blank($equipment->getAttribute('serial_number'))) {
            $equipment->update(['serial_number' => $serial]);
        }
    }
}
