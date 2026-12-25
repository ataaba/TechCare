<?php

namespace App\Domains\Identity\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** SEC-01 : ferme les sessions d'un compte et annule « se souvenir de moi ». */
class RevokeSessions
{
    public function handle(User $user, ?string $exceptSessionId = null): void
    {
        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->when($exceptSessionId, fn ($query, $id) => $query->where('id', '!=', $id))
            ->delete();

        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }
}
