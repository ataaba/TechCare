<?php

namespace App\Domains\Customers\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['customer_id', 'name', 'phone', 'email', 'role'])]
class Contact extends TenantModel {}
