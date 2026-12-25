<?php

namespace App\Domains\Tenancy\Exceptions;

use RuntimeException;

class MissingTenant extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Aucune entreprise active : accès aux données refusé.');
    }
}
