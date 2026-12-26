<?php

namespace App\Domains\Support;

use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Un même journal en CSV ou au format Excel. */
class Spreadsheet
{
    /**
     * @param  list<string>  $header
     * @param  iterable<list<string|int|null>>  $rows
     */
    public static function download(string $format, string $name, array $header, iterable $rows): StreamedResponse
    {
        if ($format !== 'xlsx') {
            return Csv::download("{$name}.csv", $header, $rows);
        }

        return response()->streamDownload(function () use ($header, $rows): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $writer->addRow(self::row($header));

            foreach ($rows as $row) {
                $writer->addRow(self::row($row));
            }

            $writer->close();
        }, "{$name}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Le type est imposé : un texte commençant par « = » reste un texte, jamais une formule.
     *
     * @param  list<string|int|null>  $values
     */
    private static function row(array $values): Row
    {
        return new Row(array_map(
            fn (string|int|null $value) => is_int($value) ? new NumericCell($value) : new StringCell((string) $value),
            $values,
        ));
    }
}
