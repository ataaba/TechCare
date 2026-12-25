<?php

namespace App\Domains\Media\Scanning;

/** Développement uniquement : aucune analyse. */
class NullScanner implements VirusScanner
{
    public function isClean($stream): bool
    {
        return true;
    }
}
