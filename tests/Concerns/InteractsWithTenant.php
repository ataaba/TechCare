<?php

namespace Tests\Concerns;

use App\Domains\Identity\Enums\Role;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;

trait InteractsWithTenant
{
    protected Tenant $tenant;

    protected Agency $agency;

    protected function setUpTenant(): void
    {
        $this->tenant = Tenant::factory()->create(['slug' => 'ataaba']);
        $this->agency = $this->inTenant(fn () => Agency::factory()->create());
    }

    protected function inTenant(callable $callback, ?Tenant $tenant = null): mixed
    {
        return app(TenantContext::class)->run(($tenant ?? $this->tenant)->id, fn () => $callback());
    }

    protected function member(Role $role, ?Tenant $tenant = null, ?Agency $agency = null): User
    {
        $tenant ??= $this->tenant;
        $user = User::factory()->for($tenant)->create(['two_factor_confirmed_at' => now()]);

        $this->inTenant(function () use ($user, $role, $tenant, $agency) {
            $user->assignRole($role->value);
            $agency ??= $tenant->is($this->tenant) ? $this->agency : null;

            if ($agency) {
                $user->agencies()->attach($agency->id, ['tenant_id' => $tenant->id]);
            }
        }, $tenant);

        return $user;
    }
}
