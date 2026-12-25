<?php

namespace App\Domains\Reception\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['ticket_id', 'user_id', 'recipient_name', 'signature_path'])]
class Handover extends TenantModel
{
    protected $hidden = ['signature_path'];
}
