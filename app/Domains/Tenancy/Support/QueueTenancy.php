<?php

namespace App\Domains\Tenancy\Support;

use App\Domains\Tenancy\TenantContext;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;

/** Rétablit l'entreprise d'origine pendant l'exécution d'une tâche de fond. */
class QueueTenancy
{
    public static function register(): void
    {
        /** @var list<string|null> $previous */
        $previous = [];

        Event::listen(function (JobProcessing $event) use (&$previous): void {
            $context = app(TenantContext::class);
            $previous[] = $context->id();
            $context->set(Context::getHidden('tenant_id'));
        });

        Event::listen(function (JobAttempted $event) use (&$previous): void {
            app(TenantContext::class)->set(array_pop($previous));
        });
    }
}
