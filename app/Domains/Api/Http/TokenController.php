<?php

namespace App\Domains\Api\Http;

use App\Domains\Identity\Enums\Role;
use App\Domains\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

class TokenController extends Controller
{
    /** Ouvre une session d'API : mêmes exigences que la connexion à l'écran. */
    public function store(Request $request, TwoFactorAuthenticationProvider $twoFactor, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:80'],
            'code' => ['nullable', 'string', 'max:40'],
        ]);

        $user = User::query()->where('email', Str::lower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password) || $user->tenant_id === null
            || ! $user->canSignIn() || $user->email_verified_at === null) {
            throw ValidationException::withMessages(['email' => 'Identifiants incorrects.']);
        }

        abort_if($user->must_change_password, 403, 'Connectez-vous au site pour choisir votre mot de passe.');

        return $context->run($user->tenant_id, function () use ($user, $data, $twoFactor): JsonResponse {
            if ($user->two_factor_confirmed_at !== null) {
                $this->checkSecondFactor($user, (string) ($data['code'] ?? ''), $twoFactor);
            } else {
                abort_if(config('techcare.require_admin_two_factor') && $user->hasRole(Role::Admin->value), 403, 'Activez la double authentification.');
            }

            activity()->causedBy($user)->performedOn($user)->withProperties(['device' => $data['device_name']])->log('api_token_issued');
            $token = $user->createToken($data['device_name'], ['*'], now()->addDays(30));

            return response()->json(['token' => $token->plainTextToken, 'expires_at' => $token->accessToken->getAttribute('expires_at')?->toIso8601String()], 201);
        });
    }

    /** Ferme la session d'API en cours. */
    public function destroy(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function checkSecondFactor(User $user, string $code, TwoFactorAuthenticationProvider $twoFactor): void
    {
        if ($code !== '' && $twoFactor->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $code)) {
            return;
        }

        // Un code de secours ne sert qu'une fois.
        if ($code !== '' && in_array($code, $user->recoveryCodes(), true)) {
            $user->replaceRecoveryCode($code);

            return;
        }

        throw ValidationException::withMessages(['code' => 'Code de double authentification requis ou incorrect.']);
    }
}
