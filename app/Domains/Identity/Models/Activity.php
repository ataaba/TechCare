<?php

namespace App\Domains\Identity\Models;

use App\Domains\Tenancy\TenantContext;
use Spatie\Activitylog\Models\Activity as BaseActivity;

/** Journal d'audit en ajout seul, cloisonné par entreprise. */
class Activity extends BaseActivity
{
    protected static function booted(): void
    {
        static::creating(function (Activity $activity): void {
            $activity->setAttribute('tenant_id', app(TenantContext::class)->id());
        });
    }
}
