<?php

namespace App\Domains\Tickets\Actions;

use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Models\Equipment;
use App\Domains\Customers\Support\PhoneNumber;
use App\Domains\Identity\Enums\Role;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Support\NumberGenerator;
use App\Domains\Tenancy\TenantContext;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Notifications\TicketNotifier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** CLI-01 et CLI-03 : demande publique ou saisie à l'accueil ($actor renseigné). */
class CreateRequest
{
    public function __construct(private NumberGenerator $numbers, private TicketNotifier $notifier) {}

    /** @param  array<string, mixed>  $data  données déjà validées */
    public function handle(array $data, ?User $actor = null): Ticket
    {
        return DB::transaction(function () use ($data, $actor): Ticket {
            $phone = PhoneNumber::normalize($data['phone']);

            // Deux envois simultanés pour le même numéro passent l'un après l'autre.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [app(TenantContext::class)->requireId().'|'.$phone]);

            // Double envoi (réseau instable) : on rend le dossier déjà créé.
            if (isset($data['submission_id'])
                && $existing = Ticket::where('submission_id', $data['submission_id'])->first()) {
                return $existing;
            }

            // Un visiteur ne modifie jamais une fiche existante.
            $customer = Customer::where('phone', $phone)->first() ?? Customer::create([
                'type' => $data['customer_type'] ?? 'individual',
                'name' => $data['name'],
                'contact_name' => $data['contact_name'],
                'phone' => $phone,
                'email' => mb_strtolower($data['email']),
                'address' => $data['address'] ?? null,
            ]);

            $equipmentId = $data['equipment_id'] ?? null;
            $device = array_filter([
                'brand' => $data['brand'] ?? null, 'model' => $data['model'] ?? null,
                'serial_number' => $data['serial_number'] ?? null,
            ]);

            if ($equipmentId !== null) {
                Equipment::where('customer_id', $customer->id)->findOrFail($equipmentId);
            } elseif ($device !== []) {
                // Même numéro de série : c'est le même appareil, son historique reste groupé.
                $known = isset($device['serial_number'])
                    ? Equipment::where('customer_id', $customer->id)
                        ->whereRaw('lower(serial_number) = ?', [mb_strtolower($device['serial_number'])])->first()
                    : null;
                $equipmentId = ($known ?? Equipment::create(['customer_id' => $customer->id, ...$device]))->id;
            }

            $ticket = new Ticket([
                'customer_id' => $customer->id,
                'agency_id' => $this->agencyId($data['agency_id'] ?? null, $actor),
                'equipment_id' => $equipmentId,
                'category_id' => $data['category_id'],
                'contact_name' => $data['contact_name'],
                'contact_phone' => $phone,
                'contact_email' => mb_strtolower($data['email']),
                'channel' => $actor ? 'accueil' : 'web',
                'service_mode' => $data['service_mode'] ?? 'atelier',
                'description' => $data['description'],
                'address' => $data['address'] ?? null,
                'availability' => $data['availability'] ?? null,
                'requested_urgency' => $data['requested_urgency'] ?? null,
                'consented_at' => now(),
                'submission_id' => $data['submission_id'] ?? null,
            ]);
            $ticket->forceFill(['reference' => $this->numbers->next('ticket'), 'status' => TicketStatus::Received])->save();

            $ticket->statusEvents()->create(['to_status' => TicketStatus::Received->value, 'user_id' => $actor?->id]);
            $this->notifier->send($ticket, 'received');

            return $ticket;
        });
    }

    /** Une saisie à l'accueil reste dans une agence de la personne, sinon elle ne la verrait plus. */
    private function agencyId(?string $requested, ?User $actor): string
    {
        $query = Agency::where('is_active', true)->orderBy('id');

        if ($actor !== null && ! $actor->hasRole(Role::Admin->value)) {
            $query->whereIn('id', $actor->agencies()->pluck('agencies.id'));
        }

        if ($requested !== null) {
            $query->whereKey($requested);
        }

        return $query->first()->id
            ?? throw ValidationException::withMessages(['agency_id' => 'Aucune agence disponible pour ce dossier.']);
    }
}
