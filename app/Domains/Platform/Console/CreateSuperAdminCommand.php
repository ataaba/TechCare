<?php

namespace App\Domains\Platform\Console;

use App\Domains\Identity\Notifications\UserInvitation;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Seul moyen de créer un superadministrateur : aucun écran ne le permet. */
class CreateSuperAdminCommand extends Command
{
    protected $signature = 'techcare:create-super-admin {name} {email}';

    protected $description = 'Crée un superadministrateur de la plateforme et lui envoie son invitation';

    public function handle(): int
    {
        $data = ['name' => $this->argument('name'), 'email' => mb_strtolower((string) $this->argument('email'))];
        $validator = Validator::make($data, ['name' => ['required', 'max:255'], 'email' => ['required', 'email', 'unique:users,email']]);

        if ($validator->fails()) {
            array_map($this->error(...), $validator->errors()->all());

            return self::FAILURE;
        }

        $user = new User([...$data, 'password' => Str::password(40)]);
        $user->is_super_admin = true;
        $user->save();
        $user->notify(new UserInvitation);

        $this->info("Superadministrateur créé. Invitation envoyée à {$data['email']}.");

        return self::SUCCESS;
    }
}
