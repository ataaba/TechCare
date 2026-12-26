<?php

namespace App\Domains\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Lecture et déroulé communs aux imports CSV. Les lignes valides sont enregistrées, les autres
 * signalées avec leur numéro ; rien d'existant n'est modifié.
 */
class CsvImport
{
    private const MAX_ROWS = 5000;

    private const MAX_REPORTED_ERRORS = 100;

    /**
     * @param  list<string>  $required  colonnes obligatoires, sans accents et en minuscules
     * @param  callable(array<string, string>): bool  $import  true : créé, false : déjà présent
     * @return array{preview: bool, created: int, skipped: int, errors: list<array{line: int, message: string}>}
     */
    public static function run(UploadedFile $file, array $required, callable $import, bool $preview): array
    {
        $rows = self::read($file, $required);
        $result = ['preview' => $preview, 'created' => 0, 'skipped' => 0, 'errors' => []];

        // L'aperçu exécute le même traitement, puis tout est annulé.
        DB::beginTransaction();

        try {
            foreach ($rows as $line => $row) {
                try {
                    $result[$import($row) ? 'created' : 'skipped']++;
                } catch (ValidationException $e) {
                    if (count($result['errors']) < self::MAX_REPORTED_ERRORS) {
                        $result['errors'][] = ['line' => $line, 'message' => implode(' ', $e->validator->errors()->all())];
                    }
                }
            }

            $preview ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $result;
    }

    /**
     * @param  list<string>  $required
     * @return array<int, array<string, string>> indexées par numéro de ligne du fichier
     */
    private static function read(UploadedFile $file, array $required): array
    {
        $content = (string) $file->get();

        // Excel en français enregistre souvent en Windows-1252.
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $first = strtok($content, "\r\n") ?: '';
        $separator = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'w+');
        throw_if($stream === false, \RuntimeException::class);
        fwrite($stream, $content);
        rewind($stream);

        $header = array_map(
            fn ($name) => trim(mb_strtolower(Str::ascii((string) $name))),
            fgetcsv($stream, null, $separator, escape: '') ?: [],
        );

        if ($missing = array_diff($required, $header)) {
            self::fail('Colonnes manquantes : '.implode(', ', $missing).'.');
        }

        $rows = [];

        for ($line = 2; ($values = fgetcsv($stream, null, $separator, escape: '')) !== false; $line++) {
            $values = array_map(fn ($v) => trim((string) $v), $values);

            if (implode('', $values) === '') {
                continue;
            }

            if (count($rows) === self::MAX_ROWS) {
                self::fail('Au plus '.self::MAX_ROWS.' lignes par fichier.');
            }

            $values = array_slice(array_pad($values, count($header), ''), 0, count($header));
            $rows[$line] = array_combine($header, $values);
        }

        fclose($stream);

        if ($rows === []) {
            self::fail('Le fichier ne contient aucune ligne.');
        }

        return $rows;
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
