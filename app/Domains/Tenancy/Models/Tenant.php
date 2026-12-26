<?php

namespace App\Domains\Tenancy\Models;

use App\Models\User;
use Carbon\CarbonInterface;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property string $timezone
 * @property string|null $legal_name
 * @property string|null $phone
 * @property string|null $address
 * @property string|null $tax_number
 * @property string|null $logo_path
 * @property array<string, mixed>|null $settings
 */
#[Fillable(['name', 'slug', 'legal_name', 'phone', 'email', 'address', 'tax_number', 'logo_path', 'currency', 'timezone', 'settings', 'is_active'])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasUlids, LogsActivity;

    protected static function newFactory(): TenantFactory
    {
        return TenantFactory::new();
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'settings' => 'array', 'trial_ends_at' => 'datetime', 'suspended_at' => 'datetime'];
    }

    /** Date affichée dans le fuseau de l'entreprise (stockée en UTC). */
    public function localTime(CarbonInterface $date, string $format = 'd/m/Y H:i'): string
    {
        return $date->toImmutable()->setTimezone($this->timezone ?: 'Africa/Dakar')->format($format);
    }

    /**
     * Mentions d'émetteur figurant sur les documents.
     *
     * @return array{name: string, address: string|null, phone: string|null, tax_number: string|null}
     */
    public function issuer(): array
    {
        return [
            'name' => $this->legal_name ?: $this->name, 'address' => $this->address,
            'phone' => $this->phone, 'tax_number' => $this->tax_number,
        ];
    }

    public function logoDataUri(): ?string
    {
        if ($this->logo_path === null || ! Storage::disk('local')->exists($this->logo_path)) {
            return null;
        }

        return 'data:'.Storage::disk('local')->mimeType($this->logo_path).';base64,'.base64_encode((string) Storage::disk('local')->get($this->logo_path));
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key, $default);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
