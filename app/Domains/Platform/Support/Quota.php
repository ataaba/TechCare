<?php

namespace App\Domains\Platform\Support;

use App\Domains\Media\Models\Media;
use App\Domains\Platform\Models\Plan;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** SAA-04 : limites et fonctions de l'offre. Sans offre, aucune limite. */
class Quota
{
    public function __construct(private TenantContext $context) {}

    public function plan(?string $tenantId = null): ?Plan
    {
        $planId = Tenant::whereKey($tenantId ?? $this->context->requireId())->value('plan_id');

        return $planId === null ? null : Plan::whereKey($planId)->firstOrFail();
    }

    public function allows(string $feature, ?string $tenantId = null): bool
    {
        $plan = $this->plan($tenantId);

        return $plan === null || in_array($feature, $plan->features, true);
    }

    /** À appeler dans la transaction qui crée ou réactive le compte. */
    public function ensureRoomForUser(): void
    {
        $plan = $this->lockedPlan();

        if ($plan !== null && User::forCurrentTenant()->where('is_active', true)->count() >= $plan->max_users) {
            $this->fail('email', "Votre offre est limitée à {$plan->max_users} utilisateurs actifs.");
        }
    }

    public function ensureRoomForAgency(): void
    {
        $plan = $this->lockedPlan();

        if ($plan !== null && Agency::where('is_active', true)->count() >= $plan->max_agencies) {
            $this->fail('name', "Votre offre est limitée à {$plan->max_agencies} agence(s).");
        }
    }

    public function ensureStorage(int $bytes): void
    {
        $max = $this->plan()?->max_storage_mb;

        if ($max !== null && (int) Media::where('status', '!=', 'rejected')->sum('size') + $bytes > $max * 1024 * 1024) {
            $this->fail('file', 'L’espace de stockage de votre offre est plein.');
        }
    }

    /** Le verrou sur l'entreprise empêche deux ajouts simultanés de dépasser la limite. */
    private function lockedPlan(): ?Plan
    {
        Tenant::whereKey($this->context->requireId())->lockForUpdate()->firstOrFail();

        return $this->plan();
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
