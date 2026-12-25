<?php

namespace App\Domains\Tickets\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['ticket_id', 'event', 'channel', 'recipient', 'status', 'sent_at'])]
class NotificationLog extends TenantModel
{
    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
