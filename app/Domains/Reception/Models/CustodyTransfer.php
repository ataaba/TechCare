<?php

namespace App\Domains\Reception\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['ticket_id', 'user_id', 'from_location', 'to_location', 'note'])]
class CustodyTransfer extends TenantModel {}
