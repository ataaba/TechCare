<?php

namespace App\Domains\Customers\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['customer_id', 'brand', 'model', 'serial_number', 'notes'])]
class Equipment extends TenantModel
{
    protected $table = 'equipments';
}
