<?php

namespace App\Domains\Crm\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['prospect_id', 'user_id', 'body'])]
class ProspectNote extends TenantModel {}
