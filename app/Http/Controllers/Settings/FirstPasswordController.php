<?php

namespace App\Http\Controllers\Settings;

use App\Concerns\PasswordValidationRules;
use App\Domains\Identity\Actions\RevokeSessions;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FirstPasswordController extends Controller
{
    use PasswordValidationRules;

    public function edit(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->must_change_password) {
            return to_route('dashboard');
        }

        return Inertia::render('auth/first-password', ['passwordRules' => Password::defaults()->toPasswordRulesString()]);
    }

    public function update(Request $request, RevokeSessions $revoke): RedirectResponse
    {
        abort_unless($request->user()->must_change_password, 403);

        $data = $request->validate(['password' => $this->passwordRules()]);

        if (Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'Choisissez un mot de passe différent du mot de passe provisoire.']);
        }

        $request->user()->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
        $revoke->handle($request->user(), $request->session()->getId());

        return to_route('dashboard');
    }
}
