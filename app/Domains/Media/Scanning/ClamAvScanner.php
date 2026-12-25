<?php

namespace App\Domains\Media\Scanning;

use RuntimeException;

/** Protocole INSTREAM de clamd. Toute réponse inattendue lève une erreur : le fichier reste bloqué. */
class ClamAvScanner implements VirusScanner
{
    public function __construct(private string $host, private int $port) {}

    public function isClean($stream): bool
    {
        $socket = @fsockopen($this->host, $this->port, $errno, $error, 5);
        throw_unless($socket, RuntimeException::class, "Antivirus injoignable : {$error}");

        try {
            stream_set_timeout($socket, 60);
            fwrite($socket, "zINSTREAM\0");

            while (! feof($stream)) {
                $chunk = (string) fread($stream, 65536);

                if ($chunk !== '') {
                    fwrite($socket, pack('N', strlen($chunk)).$chunk);
                }
            }

            fwrite($socket, pack('N', 0));
            $reply = trim((string) stream_get_contents($socket), "\0\r\n ");
        } finally {
            fclose($socket);
        }

        if (str_ends_with($reply, 'OK')) {
            return true;
        }

        if (str_ends_with($reply, 'FOUND')) {
            return false;
        }

        throw new RuntimeException("Réponse antivirus inattendue : {$reply}");
    }
}
