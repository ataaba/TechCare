<?php

namespace App\Domains\Contracts\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $reference
 * @property string $customer_id
 * @property string $agency_id
 * @property string $category_id
 * @property string $created_by_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property bool $auto_renew
 * @property int $duration_months
 * @property int|null $visit_every_months
 * @property CarbonImmutable|null $next_visit_on
 * @property int|null $billing_every_months
 * @property CarbonImmutable|null $next_billing_on
 * @property int $price
 * @property int|null $sla_hours
 * @property int|null $max_interventions
 * @property string $status
 */
#[Fillable(['reference', 'customer_id', 'agency_id', 'category_id', 'created_by_id', 'starts_on', 'ends_on', 'auto_renew', 'duration_months', 'visit_every_months', 'next_visit_on', 'billing_every_months', 'next_billing_on', 'price', 'coverage', 'exclusions', 'sla_hours', 'max_interventions', 'status'])]
class Contract extends TenantModel
{
    protected $attributes = ['status' => 'active', 'auto_renew' => false, 'price' => 0];

    /** @return HasMany<ContractSite, $this> */
    public function sites(): HasMany
    {
        return $this->hasMany(ContractSite::class)->orderBy('id');
    }

    /** @return HasMany<ContractEquipment, $this> */
    public function park(): HasMany
    {
        return $this->hasMany(ContractEquipment::class)->orderBy('id');
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'next_visit_on' => 'immutable_date',
            'next_billing_on' => 'immutable_date', 'auto_renew' => 'boolean', 'price' => 'integer',
            'duration_months' => 'integer', 'visit_every_months' => 'integer', 'billing_every_months' => 'integer',
            'sla_hours' => 'integer', 'max_interventions' => 'integer',
        ];
    }
}
