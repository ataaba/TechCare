<?php

namespace App\Domains\Tenancy\Concerns;

use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\Scopes\TenantScope;
use App\Domains\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** À utiliser sur tout modèle métier. */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $current = app(TenantContext::class)->requireId();

            if ($model->getAttribute('tenant_id') !== null && $model->getAttribute('tenant_id') !== $current) {
                throw new LogicException('Création interdite dans une autre entreprise.');
            }

            $model->setAttribute('tenant_id', $current);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw new LogicException("Un enregistrement ne change pas d'entreprise.");
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
