<?php

namespace App\Domains\Platform\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $code
 * @property string $name
 * @property int $monthly_price
 * @property int $max_agencies
 * @property int $max_users
 * @property int|null $max_storage_mb
 * @property list<string> $features
 * @property bool $is_active
 */
#[Fillable(['code', 'name', 'monthly_price', 'max_agencies', 'max_users', 'max_storage_mb', 'features', 'is_active'])]
class Plan extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['features' => 'array', 'monthly_price' => 'integer', 'max_agencies' => 'integer', 'max_users' => 'integer', 'max_storage_mb' => 'integer', 'is_active' => 'boolean'];
    }
}
