<?php

namespace App\Domains\Media\Models;

use App\Domains\Tenancy\Models\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['ticket_id', 'uploaded_by_id', 'stage', 'kind', 'path', 'original_name', 'mime', 'size', 'status', 'upload_id'])]
class Media extends TenantModel
{
    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    protected $table = 'media';

    protected $hidden = ['path', 'upload_id'];
}
