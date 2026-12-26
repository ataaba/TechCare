<?php

namespace App\Domains\Crm\Actions;

use App\Domains\Crm\Models\Prospect;
use App\Domains\Customers\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Le prospect gagné devient un client, rattaché à son commercial. */
class ConvertProspect
{
    public function handle(Prospect $prospect): Customer
    {
        return DB::transaction(function () use ($prospect): Customer {
            $locked = Prospect::whereKey($prospect->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->stage, Prospect::OPEN, true)) {
                throw ValidationException::withMessages(['stage' => 'Ce prospect est déjà clos.']);
            }

            $known = Customer::where('phone', $locked->phone)->first();

            // L'e-mail est obligatoire pour un client : il sert à tous les envois.
            if ($known === null && ! $locked->email) {
                throw ValidationException::withMessages(['email' => 'Renseignez l’adresse e-mail avant de convertir ce prospect.']);
            }

            // Client déjà connu : la fiche n'est pas modifiée, et garde son commercial s'il en a un.
            $customer = $known ?? Customer::create([
                'type' => $locked->type, 'name' => $locked->name, 'contact_name' => $locked->contact_name ?: $locked->name,
                'phone' => $locked->phone, 'email' => $locked->email,
            ]);

            if ($customer->getAttribute('sales_owner_id') === null) {
                $customer->forceFill(['sales_owner_id' => $locked->owner_id])->save();
            }

            $locked->update(['stage' => 'gagne', 'customer_id' => $customer->id, 'converted_at' => now(), 'next_follow_up_on' => null]);

            return $customer;
        });
    }
}
