<?php

namespace App\Domains\Identity\Http;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;

class AcceptInvitationController
{
    /** Le lien signé ne sert que tant que l'invitation n'a pas été acceptée. */
    public function __invoke(User $user): RedirectResponse
    {
        abort_unless($user->is_active && $user->email_verified_at === null, 410, 'Cette invitation a déjà été utilisée.');

        return to_route('password.reset', [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
        ]);
    }
}
