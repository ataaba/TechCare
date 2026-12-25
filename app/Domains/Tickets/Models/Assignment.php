<?php

namespace App\Domains\Tickets\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['ticket_id', 'technician_id', 'assigned_by_id'])]
class Assignment extends TenantModel {}
