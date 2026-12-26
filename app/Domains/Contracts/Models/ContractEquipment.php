<?php

namespace App\Domains\Contracts\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $equipment_id
 */
#[Fillable(['contract_id', 'equipment_id', 'site_id'])]
class ContractEquipment extends TenantModel
{
    protected $table = 'contract_equipments';
}
