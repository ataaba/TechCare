<?php

namespace App\Domains\Identity\Http;

use App\Domains\Identity\Actions\InviteUser;
use App\Domains\Identity\Actions\RevokeSessions;
use App\Domains\Identity\Actions\UpdateUser;
use App\Domains\Identity\Enums\Role;
use App\Domains\Identity\Notifications\UserInvitation;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Support\TenantRule;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', User::class);

        return Inertia::render('company/users', [
            'users' => User::forCurrentTenant()->with(['roles:id,name', 'agencies:id,name'])->orderBy('name')->get(),
            'roles' => array_column(Role::cases(), 'value'),
            'agencies' => Agency::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, InviteUser $invite): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $request->merge(['email' => mb_strtolower((string) $request->input('email'))]);
        $data = $request->validate([
            ...$this->rules(),
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
        ]);

        $invite->handle($data['name'], $data['email'], Role::from($data['role']), $data['agencies'] ?? []);

        return back();
    }

    public function update(Request $request, User $user, UpdateUser $update): RedirectResponse
    {
        Gate::authorize('update', $user);

        $data = $request->validate([...$this->rules(), 'is_active' => ['required', 'boolean']]);

        $update->handle($user, $data['name'], Role::from($data['role']), $data['agencies'] ?? [], (bool) $data['is_active']);

        return back();
    }

    public function revokeSessions(User $user, RevokeSessions $revoke): RedirectResponse
    {
        Gate::authorize('update', $user);

        $revoke->handle($user);
        activity('auth')->performedOn($user)->log('sessions_revoked');

        return back();
    }

    public function resendInvitation(User $user): RedirectResponse
    {
        Gate::authorize('update', $user);
        abort_if($user->hasVerifiedEmail(), 409, 'Ce compte est déjà activé.');

        $user->notify(new UserInvitation);

        return back();
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::enum(Role::class)],
            'agencies' => ['array'],
            'agencies.*' => ['distinct', TenantRule::exists('agencies')],
        ];
    }
}
