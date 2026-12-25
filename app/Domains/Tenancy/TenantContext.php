<?php

namespace App\Domains\Tenancy;

use App\Domains\Tenancy\Exceptions\MissingTenant;
use Closure;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Entreprise active. Sa valeur vient de l'utilisateur connecté, d'une tâche de fond
 * ou d'une URL publique, jamais d'un champ envoyé par le navigateur.
 */
class TenantContext
{
    private ?string $id = null;

    public function id(): ?string
    {
        return $this->id;
    }

    public function requireId(): string
    {
        return $this->id ?? throw new MissingTenant;
    }

    public function set(?string $id): void
    {
        $this->id = $id;

        // Seconde barrière : les politiques Row Level Security lisent ce réglage.
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::select("select set_config('app.tenant_id', ?, false)", [$id ?? '']);
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($id);

        // Le contexte Laravel suit les tâches mises en file d'attente.
        $id === null
            ? Context::forgetHidden('tenant_id')
            : Context::addHidden('tenant_id', $id);
    }

    public function clear(): void
    {
        $this->set(null);
    }

    /**
     * Attention : dispatch() envoie la tâche à la destruction de son objet. Ne pas le
     * retourner depuis le callback (utiliser une fonction avec accolades).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(string $id, Closure $callback): mixed
    {
        $previous = $this->id;
        $this->set($id);

        try {
            return $callback();
        } finally {
            $this->set($previous);
        }
    }
}
