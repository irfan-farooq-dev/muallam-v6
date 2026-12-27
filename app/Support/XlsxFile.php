<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use RuntimeException;
use ZipArchive;

/**
 * Reads and writes plain Excel workbooks (.xlsx): cell values only. An .xlsx is a zip of XML files, so this needs PHP's
 * zip extension (isSupported()). Cells come back as trimmed text, like CsvFile's.
 */
class XlsxFile
{
    /**
     * Limits against files that unpack to something huge.
     */
    private const PART_BYTES_MAX = 20 * 1024 * 1024;

    private const ROWS_MAX = 5000;

    private const COLUMNS_MAX = 500;

    public static function isSupported(): bool
    {
        return class_exists(ZipArchive::class);
    }

    /**
     * Whether the file is a zip, whatever its name says.
     */
    public static function isXlsx(string $path): bool
    {
        return file_get_contents($path, length: 4) === "PK\x03\x04";
    }

    /**
     * Every visible worksheet's rows, in the workbook's order. Formulas give their last result.
     *
     * @return list<list<list<string>>>
     *
     * @throws RuntimeException when the file can't be read; the message is for the user
     */
    public static function sheets(string $path): array
    {
        if (! self::isSupported()) {
            throw new RuntimeException('Excel files can\'t be read on this server yet (its PHP "zip" extension is off). Upload the sheet as CSV.');
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException(self::unreadable());
        }

        try {
            $workbook = self::part($zip, 'xl/workbook.xml');
            $relations = self::part($zip, 'xl/_rels/workbook.xml.rels');

            if ($workbook === null || $relations === null) {
                throw new RuntimeException(self::unreadable());
            }

            $targets = [];

            foreach ($relations->getElementsByTagNameNS('*', 'Relationship') as $relation) {
                $target = $relation->getAttribute('Target');
                $targets[$relation->getAttribute('Id')] = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
            }

            $strings = self::sharedStrings($zip);
            $sheets = [];

            foreach ($workbook->getElementsByTagNameNS('*', 'sheet') as $sheet) {
                $relationId = collect(iterator_to_array($sheet->attributes))->first(fn ($attribute): bool => $attribute->localName === 'id' && $attribute->prefix !== '')?->value;
                $part = in_array($sheet->getAttribute('state'), ['hidden', 'veryHidden'], true) ? null : self::part($zip, $targets[$relationId] ?? '');

                if ($part !== null) {
                    $sheets[] = self::rows($part, $strings);
                }
            }

            return $sheets;
        } finally {
            $zip->close();
        }
    }

    /**
     * A workbook with one sheet: a bold first row that stays in view with the first two columns. Numbers are written as
     * numbers, everything else as text (never as a formula).
     *
     * @param  list<list<string|int|float>>  $rows
     */
    public static function make(array $rows, string $sheetName): string
    {
        $xml = '';
        $widths = [];

        foreach ($rows as $rowIndex => $row) {
            $number = $rowIndex + 1;
            $xml .= '<row r="'.$number.'">';

            foreach ($row as $columnIndex => $value) {
                if ($value === '') {
                    continue;
                }

                $reference = self::columnName($columnIndex).$number;
                $style = $rowIndex === 0 ? ' s="1"' : '';
                $widths[$columnIndex] = min(34, max($widths[$columnIndex] ?? 10, $rowIndex === 0 && $columnIndex > 1 ? 14 : mb_strlen((string) $value) + 2));
                $xml .= is_string($value)
                    ? "<c r=\"{$reference}\"{$style} t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::escape($value).'</t></is></c>'
                    : "<c r=\"{$reference}\"{$style}><v>".json_encode($value).'</v></c>';
            }

            $xml .= '</row>';
        }

        ksort($widths);
        $columns = implode('', array_map(fn (int $index, int $width): string => '<col min="'.($index + 1).'" max="'.($index + 1).'" width="'.$width.'" customWidth="1"/>', array_keys($widths), $widths));
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        $name = self::escape(mb_substr((string) preg_replace('/[\[\]:*?\/\\\\\']+/', ' ', $sheetName), 0, 31));
        $parts = [
            '[Content_Types].xml' => "<Types xmlns=\"{$package}/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"{$type}.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"{$type}.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"{$type}.styles+xml\"/></Types>",
            '_rels/.rels' => "<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            'xl/workbook.xml' => "<workbook xmlns=\"{$main}\" xmlns:r=\"{$office}\"><sheets><sheet name=\"{$name}\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>",
            'xl/_rels/workbook.xml.rels' => "<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"{$office}/styles\" Target=\"styles.xml\"/></Relationships>",
            'xl/styles.xml' => "<styleSheet xmlns=\"{$main}\"><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"2\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill></fills><borders count=\"1\"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count=\"1\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\"/></cellStyleXfs><cellXfs count=\"2\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\"/><xf numFmtId=\"0\" fontId=\"1\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyFont=\"1\" applyAlignment=\"1\"><alignment vertical=\"top\" wrapText=\"1\"/></xf></cellXfs></styleSheet>",
            'xl/worksheets/sheet1.xml' => "<worksheet xmlns=\"{$main}\"><sheetViews><sheetView workbookViewId=\"0\"><pane xSplit=\"2\" ySplit=\"1\" topLeftCell=\"C2\" activePane=\"bottomRight\" state=\"frozen\"/></sheetView></sheetViews>".($columns === '' ? '' : "<cols>{$columns}</cols>")."<sheetData>{$xml}</sheetData></worksheet>",
        ];
        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');

        try {
            $zip = new ZipArchive;

            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The Excel file could not be made.');
            }

            foreach ($parts as $file => $content) {
                $zip->addFromString($file, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n".$content);
            }

            $zip->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param  list<string>  $strings
     * @return list<list<string>>
     */
    private static function rows(DOMDocument $sheet, array $strings): array
    {
        $rows = [];
        $next = 0;

        foreach ($sheet->getElementsByTagNameNS('*', 'row') as $row) {
            $rowIndex = $row->hasAttribute('r') ? (int) $row->getAttribute('r') - 1 : $next;
            $next = $rowIndex + 1;

            if ($rowIndex < 0 || $rowIndex >= self::ROWS_MAX) {
                break;
            }

            $cells = [];
            $column = 0;

            foreach ($row->getElementsByTagNameNS('*', 'c') as $cell) {
                $letters = preg_replace('/[^A-Z]/', '', $cell->getAttribute('r'));
                $column = $letters === '' ? $column : self::columnIndex($letters);

                if ($column >= self::COLUMNS_MAX) {
                    break;
                }

                $cells[$column++] = trim(self::value($cell, $strings));
            }

            $rows[$rowIndex] = $cells === [] ? [] : array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells);
        }

        return $rows === [] ? [] : array_values(array_replace(array_fill(0, max(array_keys($rows)) + 1, []), $rows));
    }

    /**
     * Errors ("#N/A") and formulas that were never worked out keep a sign in front, so they are not taken for a word.
     *
     * @param  list<string>  $strings
     */
    private static function value(DOMElement $cell, array $strings): string
    {
        $type = $cell->getAttribute('t');

        if ($type === 'inlineStr') {
            return self::text($cell);
        }

        $value = $cell->getElementsByTagNameNS('*', 'v')->item(0)?->textContent;

        if ($value === null || $value === '') {
            return $type !== 'str' && $cell->getElementsByTagNameNS('*', 'f')->length > 0 ? '=formula' : '';
        }

        return match ($type) {
            's' => $strings[(int) $value] ?? '',
            'b' => $value === '1' ? '#TRUE' : '#FALSE',
            'str', 'e', 'd' => $value,
            // 14.750000000000002 is 14.75.
            default => is_numeric($value) ? (string) round((float) $value, 10) : $value,
        };
    }

    /**
     * @return list<string>
     */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $strings = [];

        foreach (self::part($zip, 'xl/sharedStrings.xml')?->getElementsByTagNameNS('*', 'si') ?? [] as $item) {
            $strings[] = self::text($item);
        }

        return $strings;
    }

    /**
     * The text of all its runs, without pronunciation hints (rPh).
     */
    private static function text(DOMElement $element): string
    {
        $text = '';

        foreach ($element->getElementsByTagNameNS('*', 't') as $run) {
            $text .= $run->parentNode?->localName === 'rPh' ? '' : $run->textContent;
        }

        return $text;
    }

    private static function part(ZipArchive $zip, string $name): ?DOMDocument
    {
        $stat = $zip->statName($name);

        if ($stat === false) {
            return null;
        }

        if ($stat['size'] > self::PART_BYTES_MAX) {
            throw new RuntimeException('This Excel file is too large. Keep only the marks sheet in it, or upload it as CSV.');
        }

        $xml = (string) $zip->getFromName($name, self::PART_BYTES_MAX);
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // Workbooks have no DOCTYPE; one could be used to blow up the document.
        $isLoaded = ! str_contains($xml, '<!DOCTYPE') && $xml !== '' && $document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $isLoaded) {
            throw new RuntimeException(self::unreadable());
        }

        return $document;
    }

    private static function unreadable(): string
    {
        return 'This Excel file could not be read. Open it, choose Save As > Excel Workbook (.xlsx) without a password, and upload that.';
    }

    private static function columnIndex(string $letters): int
    {
        $index = 0;

        foreach (str_split(substr($letters, 0, 4)) as $letter) {
            $index = $index * 26 + ord($letter) - 64;
        }

        return $index - 1;
    }

    private static function columnName(int $index): string
    {
        $name = '';

        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = chr(65 + ($index - 1) % 26).$name;
        }

        return $name;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
