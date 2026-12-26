<?php

namespace App\Domains\Tenancy\Models;

use App\Domains\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Base des modèles métier : cloisonnés, identifiés par ULID et audités.
 *
 * @property string $id
 * @property string $tenant_id
 */
abstract class TenantModel extends Model
{
    use BelongsToTenant, HasUlids, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logExcept(['code_hash', 'signature_path', 'upload_id'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
