<?php

namespace App\Domains\Identity\Http;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Identity\Models\Activity;
use App\Domains\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Lecture seule. Le filtre par entreprise s'ajoute à la Row Level Security. */
class AuditLogController extends Controller
{
    public function __invoke(TenantContext $context): Response
    {
        Gate::authorize(Permission::ManageUsers->value);

        return Inertia::render('company/audit', [
            'entries' => Activity::query()
                ->where('tenant_id', $context->requireId())
                ->with('causer:id,name')
                ->latest('id')
                ->paginate(50),
        ]);
    }
}
