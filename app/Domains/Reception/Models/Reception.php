<?php

namespace App\Domains\Reception\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Support\Carbon;

/**
 * @property string $reference
 * @property string $ticket_id
 * @property Carbon|null $returned_at
 */
#[Fillable(['ticket_id', 'reference', 'condition', 'accessories', 'serial_number', 'visible_defects', 'received_by_id', 'signature_path', 'returned_at'])]
class Reception extends TenantModel
{
    protected $hidden = ['signature_path'];

    protected function casts(): array
    {
        return ['returned_at' => 'datetime'];
    }
}
