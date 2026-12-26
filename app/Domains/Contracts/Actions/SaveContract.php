<?php

namespace App\Domains\Contracts\Actions;

use App\Domains\Contracts\Models\Contract;
use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Models\Equipment;
use App\Domains\Tenancy\Support\NumberGenerator;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** CTR-01 : client entreprise, sites, parc, périodicités, couverture et tarif. */
class SaveContract
{
    public function __construct(private NumberGenerator $numbers) {}

    /** @param  array<string, mixed>  $data  données déjà validées */
    public function create(array $data, User $actor): Contract
    {
        return DB::transaction(function () use ($data, $actor): Contract {
            $customer = Customer::whereKey($data['customer_id'])->firstOrFail();

            if ($customer->getAttribute('type') !== 'company' || ! $customer->getAttribute('email')) {
                $this->fail('Un contrat concerne une entreprise dont l’adresse e-mail est renseignée.', 'customer_id');
            }

            $start = CarbonImmutable::parse($data['starts_on']);
            $months = (int) $data['duration_months'];
            $visits = isset($data['visit_every_months']) ? (int) $data['visit_every_months'] : null;
            $billing = isset($data['billing_every_months']) ? (int) $data['billing_every_months'] : null;

            $contract = Contract::create([
                ...collect($data)->except(['sites'])->all(),
                'reference' => $this->numbers->next('contract'),
                'created_by_id' => $actor->id,
                'ends_on' => $start->addMonthsNoOverflow($months)->subDay(),
                // Première visite après une période ; facturation d'avance, dès le début.
                'next_visit_on' => $visits ? $start->addMonthsNoOverflow($visits) : null,
                'next_billing_on' => $billing ? $start : null,
            ]);

            foreach ($data['sites'] ?? [] as $site) {
                $contract->sites()->create($site);
            }

            return $contract;
        });
    }

    public function addEquipment(Contract $contract, string $equipmentId, ?string $siteId): void
    {
        // Seul un appareil de ce client, sur un site de ce contrat.
        if (! Equipment::where('customer_id', $contract->customer_id)->whereKey($equipmentId)->exists()) {
            $this->fail('Cet appareil n’appartient pas à ce client.', 'equipment_id');
        }

        if ($siteId !== null && ! $contract->sites()->whereKey($siteId)->exists()) {
            $this->fail('Ce site ne fait pas partie du contrat.', 'site_id');
        }

        $line = $contract->park()->where('equipment_id', $equipmentId)->first();
        $line ? $line->update(['site_id' => $siteId]) : $contract->park()->create(['equipment_id' => $equipmentId, 'site_id' => $siteId]);
    }

    private function fail(string $message, string $field): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
