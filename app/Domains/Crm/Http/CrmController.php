<?php

namespace App\Domains\Crm\Http;

use App\Domains\Crm\Actions\ComputeCommissions;
use App\Domains\Crm\Actions\ConvertProspect;
use App\Domains\Crm\Models\Commission;
use App\Domains\Crm\Models\Prospect;
use App\Domains\Customers\Support\PhoneNumber;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Identity\Enums\Role;
use App\Domains\Tenancy\Support\TenantRule;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Le commercial voit ses prospects et ses commissions ; les responsables voient tout. */
class CrmController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize(Permission::ManageProspects->value);
        $filters = $request->validate(['stage' => ['nullable', 'string'], 'due' => ['nullable', 'boolean']]);

        return Inertia::render('crm/prospects', [
            'filters' => $filters,
            'people' => User::forCurrentTenant()->pluck('name', 'id'),
            'prospects' => $this->visible($request)
                ->when($filters['stage'] ?? null, fn ($q, $v) => $q->where('stage', $v))
                // Relances à faire.
                ->when($filters['due'] ?? false, fn ($q) => $q->whereIn('stage', Prospect::OPEN)->where('next_follow_up_on', '<=', now()->toDateString()))
                ->with('notes')->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Prospect);
    }

    public function update(Request $request, Prospect $prospect): RedirectResponse
    {
        $this->ensureVisible($request, $prospect);

        return $this->save($request, $prospect);
    }

    public function note(Request $request, Prospect $prospect): RedirectResponse
    {
        $this->ensureVisible($request, $prospect);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $prospect->notes()->create([...$data, 'user_id' => $request->user()->id]);

        return back();
    }

    public function convert(Request $request, Prospect $prospect, ConvertProspect $convert): RedirectResponse
    {
        $this->ensureVisible($request, $prospect);

        return to_route('customers.show', $convert->handle($prospect));
    }

    public function commissions(Request $request): Response
    {
        Gate::authorize(Permission::ManageProspects->value);
        $validator = $request->user()->can(Permission::ValidateCommissions->value);

        return Inertia::render('crm/commissions', [
            'commissions' => Commission::when(! $validator, fn ($q) => $q->where('user_id', $request->user()->id))
                ->orderByDesc('month')->orderBy('id')->paginate(50),
            'people' => User::forCurrentTenant()->pluck('name', 'id'),
        ]);
    }

    public function compute(Request $request, ComputeCommissions $compute): RedirectResponse
    {
        Gate::authorize(Permission::ValidateCommissions->value);
        $compute->handle($request->validate(['month' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')]])['month']);

        return back();
    }

    /** Validation puis paiement, dans cet ordre. */
    public function advance(Request $request, Commission $commission): RedirectResponse
    {
        Gate::authorize(Permission::ValidateCommissions->value);
        $status = $request->validate(['status' => ['required', 'in:validated,paid']])['status'];
        abort_unless($commission->status === ($status === 'validated' ? 'draft' : 'validated'), 409, 'Étape impossible.');

        $commission->update($status === 'validated'
            ? ['status' => $status, 'validated_by_id' => $request->user()->id, 'validated_at' => now()]
            : ['status' => $status, 'paid_at' => now()]);

        return back();
    }

    private function save(Request $request, Prospect $prospect): RedirectResponse
    {
        Gate::authorize(Permission::ManageProspects->value);

        $data = $request->validate([
            'type' => ['required', 'in:individual,company'],
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:25', 'regex:'.PhoneNumber::INPUT_PATTERN],
            'email' => ['nullable', 'email', 'max:255'],
            'source' => ['nullable', 'string', 'max:60'],
            'estimated_amount' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'next_follow_up_on' => ['nullable', 'date_format:Y-m-d'],
            // « gagné » ne se choisit pas : il découle de la conversion.
            'stage' => ['required', Rule::in([...Prospect::OPEN, 'perdu'])],
            'lost_reason' => ['nullable', 'required_if:stage,perdu', 'string', 'max:500'],
            'owner_id' => ['nullable', TenantRule::exists('users')],
        ]);
        abort_if($prospect->exists && $prospect->stage === 'gagne', 409, 'Ce prospect est déjà client.');

        // Seul un responsable attribue un prospect à quelqu'un d'autre.
        $data['owner_id'] = $request->user()->can(Permission::ValidateCommissions->value)
            ? ($data['owner_id'] ?? $prospect->owner_id ?? $request->user()->id)
            : ($prospect->owner_id ?? $request->user()->id);
        $data['phone'] = PhoneNumber::normalize($data['phone']);
        $data['estimated_amount'] ??= 0;
        $prospect->fill($data)->save();

        return back();
    }

    /** @return Builder<Prospect> */
    private function visible(Request $request): Builder
    {
        return Prospect::query()->when($request->user()->hasRole(Role::Sales->value), fn ($q) => $q->where('owner_id', $request->user()->id));
    }

    private function ensureVisible(Request $request, Prospect $prospect): void
    {
        Gate::authorize(Permission::ManageProspects->value);
        abort_unless($this->visible($request)->whereKey($prospect->id)->exists(), 404);
    }
}
