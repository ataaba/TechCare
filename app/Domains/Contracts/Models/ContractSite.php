<?php

namespace App\Domains\Contracts\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * @property string $name
 * @property string $address
 */
#[Fillable(['contract_id', 'name', 'address'])]
class ContractSite extends TenantModel {}
