<?php

namespace App\Domains\Customers\Actions;

use App\Domains\Billing\Actions\Balance;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Customers\Models\Customer;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SEC-03 : efface l'identité d'un client sans casser l'historique. Restent, comme preuves et pièces
 * comptables : factures, encaissements, signatures, photos et descriptions de panne.
 */
class AnonymizeCustomer
{
    private const ERASED = '[effacé]';

    private const FINISHED = [TicketStatus::Delivered, TicketStatus::Closed, TicketStatus::Cancelled];

    public function __construct(private Balance $balance) {}

    public function handle(Customer $customer): void
    {
        DB::transaction(function () use ($customer): void {
            $customer = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $this->ensurePossible($customer);

            $tickets = Ticket::where('customer_id', $customer->id)->pluck('id')->all();
            $contacts = DB::table('contacts')->where('customer_id', $customer->id)->pluck('id')->all();
            $equipments = DB::table('equipments')->where('customer_id', $customer->id)->pluck('id')->all();
            $messages = DB::table('ticket_messages')->whereIn('ticket_id', $tickets)->pluck('id')->all();
            $prospects = DB::table('prospects')->where('customer_id', $customer->id)->pluck('id')->all();
            $logs = DB::table('notification_logs')->whereIn('ticket_id', $tickets)->pluck('id')->all();
            $notes = DB::table('prospect_notes')->whereIn('prospect_id', $prospects)->pluck('id')->all();
            $email = 'anonyme+'.$customer->id.'@invalid.example';
            // Le téléphone est unique par entreprise et limité à 20 caractères.
            $phone = 'X'.substr($customer->id, -19);
            $name = 'Client anonymisé';

            // Requêtes directes : les modèles recopieraient les anciennes valeurs dans le journal.
            DB::table('customers')->where('id', $customer->id)->update([
                'name' => $name, 'contact_name' => $name, 'phone' => $phone, 'email' => $email,
                'address' => null, 'anonymized_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('contacts')->whereIn('id', $contacts)->delete();
            DB::table('equipments')->whereIn('id', $equipments)->update(['notes' => null]);
            DB::table('tickets')->whereIn('id', $tickets)->update([
                'contact_name' => $name, 'contact_phone' => $phone, 'contact_email' => $email, 'address' => null, 'availability' => null,
            ]);
            DB::table('ticket_messages')->whereIn('id', $messages)->update(['body' => self::ERASED]);
            DB::table('notification_logs')->whereIn('ticket_id', $tickets)->update(['recipient' => self::ERASED]);
            DB::table('prospects')->whereIn('id', $prospects)->update([
                'name' => $name, 'contact_name' => null, 'phone' => $phone, 'email' => null,
            ]);
            DB::table('prospect_notes')->whereIn('prospect_id', $prospects)->update(['body' => self::ERASED]);

            $subjects = [$customer->id, ...$tickets, ...$contacts, ...$equipments, ...$messages, ...$prospects, ...$logs, ...$notes];
            DB::select('select scrub_activity_log(?::text[])', ['{'.implode(',', $subjects).'}']);
            activity('privacy')->performedOn($customer)->log('customer_anonymized');
        });
    }

    private function ensurePossible(Customer $customer): void
    {
        $tickets = Ticket::where('customer_id', $customer->id)->get();
        $contracts = Contract::where('customer_id', $customer->id)->get();

        $reason = match (true) {
            $customer->getAttribute('anonymized_at') !== null => 'Ce client est déjà anonymisé.',
            $tickets->contains(fn (Ticket $t) => ! in_array($t->status, self::FINISHED, true)) => 'Ce client a encore des dossiers en cours.',
            $contracts->contains(fn (Contract $c) => $c->getAttribute('status') === 'active') => 'Ce client a un contrat actif.',
            $tickets->contains(fn (Ticket $t) => $this->balance->of($t->id)['due'] > 0),
            $contracts->contains(fn (Contract $c) => $this->balance->ofContract($c->id)['due'] > 0) => 'Ce client a des factures impayées.',
            default => null,
        };

        if ($reason !== null) {
            throw ValidationException::withMessages(['customer' => $reason]);
        }
    }
}
