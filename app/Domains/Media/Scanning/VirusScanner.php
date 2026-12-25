<?php

namespace App\Domains\Media\Scanning;

interface VirusScanner
{
    /** @param  resource  $stream */
    public function isClean($stream): bool;
}
