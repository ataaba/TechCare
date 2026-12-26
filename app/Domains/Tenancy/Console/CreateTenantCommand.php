<?php

namespace App\Domains\Tenancy\Console;

use App\Domains\Tenancy\Actions\CreateTenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateTenantCommand extends Command
{
    protected $signature = 'techcare:create-tenant {name} {slug} {--admin-name=} {--admin-email=}';

    protected $description = 'Crée une entreprise et invite son administrateur';

    public function handle(CreateTenant $createTenant): int
    {
        $data = [
            'name' => $this->argument('name'),
            'slug' => $this->argument('slug'),
            'admin_name' => $this->option('admin-name') ?? $this->ask("Nom de l'administrateur"),
            'admin_email' => mb_strtolower((string) ($this->option('admin-email') ?? $this->ask("E-mail de l'administrateur"))),
        ];

        $validator = Validator::make($data, CreateTenant::rules());

        if ($validator->fails()) {
            array_map($this->error(...), $validator->errors()->all());

            return self::FAILURE;
        }

        $createTenant->handle($data['name'], $data['slug'], $data['admin_name'], $data['admin_email']);

        $this->info("Entreprise créée. Invitation envoyée à {$data['admin_email']}.");

        return self::SUCCESS;
    }
}
