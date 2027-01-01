<?php

namespace App\Support;

/**
 * Reads and writes spreadsheets saved as CSV (Excel's "Save as CSV"): comma, semicolon (some regions) or tab separated,
 * with or without a byte-order mark. Cells are trimmed; empty lines come back as empty rows.
 */
class CsvFile
{
    /**
     * @return list<list<string>>
     */
    public static function read(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return [];
        }

        // The byte-order mark goes first: before a quoted cell it would keep the quotes in the text.
        $start = fread($handle, 3) === "\xEF\xBB\xBF" ? 3 : 0;
        fseek($handle, $start);
        $firstLine = (string) fgets($handle);
        fseek($handle, $start);
        $delimiter = match (true) {
            substr_count($firstLine, ';') > substr_count($firstLine, ',') => ';',
            str_contains($firstLine, "\t") && ! str_contains($firstLine, ',') => "\t",
            default => ',',
        };
        $rows = [];

        while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            if ($row === [null]) {
                $rows[] = [];

                continue;
            }

            $rows[] = array_map(fn ($cell): string => trim((string) $cell), $row);
        }

        fclose($handle);

        return $rows;
    }

    /**
     * CSV that Excel opens with the right characters (the byte-order mark; some programs that read the file need it left
     * out). Text that a spreadsheet would run as a formula is quoted.
     *
     * @param  list<list<string|int|float>>  $rows
     */
    public static function make(array $rows, bool $withMark = true): string
    {
        $out = fopen('php://temp', 'w+b');

        if ($withMark) {
            fwrite($out, "\xEF\xBB\xBF");
        }

        foreach ($rows as $row) {
            fputcsv($out, array_map(fn (string|int|float $value): string|int|float => is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value, $row), ',', '"', '');
        }

        $csv = (string) stream_get_contents($out, offset: 0);
        fclose($out);

        return $csv;
    }
}
