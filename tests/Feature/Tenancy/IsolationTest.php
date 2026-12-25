<?php

namespace Tests\Feature\Tenancy;

use App\Domains\Identity\Enums\Role;
use App\Domains\Tenancy\Exceptions\MissingTenant;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use LogicException;
use Tests\TestCase;

/** REC-04 : deux entreprises, aucun accès croisé. */
class IsolationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    private Agency $agencyA;

    private Agency $agencyB;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->a, $this->b] = Tenant::factory(2)->create();
        $this->agencyA = $this->in($this->a, fn () => Agency::factory()->create());
        $this->agencyB = $this->in($this->b, fn () => Agency::factory()->create());
    }

    public function test_queries_only_return_the_current_tenant(): void
    {
        $this->in($this->a, function () {
            $this->assertSame([$this->agencyA->id], Agency::pluck('id')->all());
            $this->assertNull(Agency::find($this->agencyB->id));
        });
    }

    public function test_querying_without_a_tenant_fails(): void
    {
        $this->expectException(MissingTenant::class);

        Agency::count();
    }

    public function test_database_hides_other_tenants_even_without_the_model_filter(): void
    {
        $this->assertSame(0, DB::table('agencies')->count());

        $this->in($this->a, function () {
            $this->assertSame(1, DB::table('agencies')->count());
            $this->assertSame(0, DB::table('agencies')->where('id', $this->agencyB->id)->update(['name' => 'piraté']));
        });
    }

    public function test_database_refuses_writing_into_another_tenant(): void
    {
        $this->expectException(QueryException::class);

        $this->in($this->a, fn () => DB::table('agencies')->insert([
            'id' => strtolower((string) str()->ulid()), 'tenant_id' => $this->b->id, 'name' => 'x', 'code' => 'X',
        ]));
    }

    public function test_database_refuses_linking_a_user_to_a_foreign_agency(): void
    {
        $user = User::factory()->for($this->a)->create();

        $this->expectException(QueryException::class);

        $this->in($this->a, fn () => $user->agencies()->attach($this->agencyB->id, ['tenant_id' => $this->a->id]));
    }

    public function test_a_model_cannot_be_created_for_another_tenant(): void
    {
        $this->expectException(LogicException::class);

        $this->in($this->a, fn () => Agency::factory()->make()->forceFill(['tenant_id' => $this->b->id])->save());
    }

    public function test_route_binding_returns_404_for_another_tenant(): void
    {
        Route::middleware(['web', 'auth'])->get('_test/agencies/{agency}', fn (Agency $agency) => $agency->id);

        $user = User::factory()->for($this->a)->create();

        $this->actingAs($user)->get("_test/agencies/{$this->agencyA->id}")->assertOk();
        $this->actingAs($user)->get("_test/agencies/{$this->agencyB->id}")->assertNotFound();
        $this->assertNull(app(TenantContext::class)->id());
    }

    public function test_policies_hide_users_and_agencies_of_another_tenant(): void
    {
        $admin = User::factory()->for($this->a)->create();
        $stranger = User::factory()->for($this->b)->create();

        $this->in($this->a, function () use ($admin, $stranger) {
            $admin->assignRole(Role::Admin->value);

            $this->assertSame(404, Gate::forUser($admin)->inspect('update', $stranger)->status());
            $this->assertSame(404, Gate::forUser($admin)->inspect('view', $this->agencyB)->status());
        });
    }

    public function test_a_role_only_applies_in_its_own_tenant(): void
    {
        $user = User::factory()->for($this->a)->create();
        $this->in($this->a, fn () => $user->assignRole(Role::Admin->value));

        $this->in($this->b, fn () => $this->assertFalse($user->fresh()->hasRole(Role::Admin->value)));
    }

    public function test_a_queued_job_keeps_its_tenant(): void
    {
        config(['queue.default' => 'database']);

        $this->in($this->a, function () {
            dispatch(new RecordVisibleAgencies);
        });
        $this->artisan('queue:work', ['--once' => true])->run();

        $this->assertSame([$this->agencyA->id], RecordVisibleAgencies::$seen);
        $this->assertNull(app(TenantContext::class)->id());
    }

    private function in(Tenant $tenant, callable $callback): mixed
    {
        return app(TenantContext::class)->run($tenant->id, $callback(...));
    }
}

class RecordVisibleAgencies implements ShouldQueue
{
    use Queueable;

    /** @var list<string> */
    public static array $seen = [];

    public function handle(): void
    {
        self::$seen = Agency::pluck('id')->all();
    }
}
