<?php

namespace App\Domains\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

class Csv
{
    /**
     * @param  list<string>  $header
     * @param  iterable<list<string|int|null>>  $rows
     */
    public static function download(string $name, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows): void {
            $out = fopen('php://output', 'w');
            throw_if($out === false, \RuntimeException::class);
            fwrite($out, "\xEF\xBB\xBF"); // Accents lisibles dans Excel.
            fputcsv($out, $header, ';', escape: '');

            foreach ($rows as $row) {
                fputcsv($out, array_map(self::safe(...), $row), ';', escape: '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Une cellule commençant par =, +, -, @ serait exécutée comme formule par un tableur. */
    public static function safe(string|int|null $value): string|int|null
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
