<?php

namespace App\Domains\Tenancy\Console;

use App\Domains\Tenancy\Actions\CreateTenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreateTenantCommand extends Command
{
    protected $signature = 'techcare:create-tenant {name} {slug} {--admin-name=} {--admin-email=}';

    protected $description = 'Crée une entreprise et invite son administrateur';

    /** Premiers segments d'URL déjà pris : l'identifiant sert d'adresse aux pages publiques. */
    private const RESERVED = [
        'agencies', 'audit', 'cash-register', 'catalog', 'company', 'customers', 'dashboard', 'forgot-password',
        'invitation', 'invoices', 'login', 'logout', 'media', 'passkeys', 'payments', 'quotes', 'register',
        'reports', 'reset-password', 'settings', 'tickets', 'two-factor-challenge', 'up', 'user', 'users', 'work',
    ];

    public function handle(CreateTenant $createTenant): int
    {
        $data = [
            'name' => $this->argument('name'),
            'slug' => $this->argument('slug'),
            'admin_name' => $this->option('admin-name') ?? $this->ask("Nom de l'administrateur"),
            'admin_email' => mb_strtolower((string) ($this->option('admin-email') ?? $this->ask("E-mail de l'administrateur"))),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'alpha_dash:ascii', 'lowercase', 'max:63', 'unique:tenants,slug', Rule::notIn(self::RESERVED)],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ]);

        if ($validator->fails()) {
            array_map($this->error(...), $validator->errors()->all());

            return self::FAILURE;
        }

        $createTenant->handle($data['name'], $data['slug'], $data['admin_name'], $data['admin_email']);

        $this->info("Entreprise créée. Invitation envoyée à {$data['admin_email']}.");

        return self::SUCCESS;
    }
}
