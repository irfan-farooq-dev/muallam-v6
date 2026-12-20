<?php

namespace App\Support;

/**
 * Reads a spreadsheet saved as CSV (Excel's "Save as CSV"): comma, semicolon (some regions) or tab separated,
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

        $firstLine = (string) fgets($handle);
        rewind($handle);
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

            $rows[] = array_map(fn ($cell): string => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell)), $row);
        }

        fclose($handle);

        return $rows;
    }
}
