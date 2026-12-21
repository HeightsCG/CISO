<?php
/**
 * Training record exports. CSV comes as a zip holding one CSV per section
 * (each with a UTF-8 byte order mark), because the sections have different
 * columns; XLSX is one workbook with one sheet per section. Text that a
 * spreadsheet would read as a formula is prefixed with a single quote.
 */
class TrainingExport
{
    const FORMULA_STARTS = array(
        '=',
        '+',
        '-',
        '@',
        '|',
        "\t",
        "\r",
        "\u{FF1D}",
        "\u{FF0B}",
        "\u{FF0D}",
        "\u{FF20}"
    );

    const DECIMAL_COLUMNS = array(
        'score',
        'passing_score',
        'best_score'
    );

    const BOM = "\xEF\xBB\xBF";

    /**
     * Neutralises a value a spreadsheet would run as a formula: one that
     * starts with a formula character (ASCII or full width), a pipe, a tab or
     * a carriage return, also after leading spaces or line breaks.
     */
    public static function safe(string $value): string
    {
        if ($value === '') {
            return $value;
        }

        if ($value[0] === "\t" || $value[0] === "\r") {
            return "'".$value;
        }

        $trimmed = preg_replace('/^[\s\x{00A0}\x{3000}]+/u', '', $value);
        $trimmed = $trimmed === null ? ltrim($value) : $trimmed;

        if ($trimmed === '') {
            return $value;
        }

        $first = mb_substr($trimmed, 0, 1, 'UTF-8');

        if (in_array($first, self::FORMULA_STARTS, true)) {
            return "'".$value;
        }

        return $value;
    }

    /** One raw database value as written to a CSV cell. */
    public static function csv_value($value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return self::safe((string) $value);
    }

    /** One raw database value as written to an XLSX cell: numbers stay numbers. */
    public static function xlsx_value(string $column, $value)
    {
        if ($value === null) {
            return '';
        }

        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (in_array($column, self::DECIMAL_COLUMNS, true) && preg_match('/^\d+(\.\d+)?$/', (string) $value)) {
            return (float) $value;
        }

        return self::safe((string) $value);
    }

    /** The rows of a section in column order. */
    private static function ordered(array $head, array $rows): array
    {
        $out = array();

        foreach ($rows as $row) {
            $line = array();
            foreach ($head as $column) {
                $line[$column] = $row[$column] ?? null;
            }
            $out[] = $line;
        }

        return $out;
    }

    public static function csv_text(array $head, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, self::BOM);
        fputcsv($handle, $head, ',', '"', '');

        foreach (self::ordered($head, $rows) as $row) {
            fputcsv($handle, array_map(array('TrainingExport', 'csv_value'), array_values($row)), ',', '"', '');
        }

        rewind($handle);
        $text = stream_get_contents($handle);
        fclose($handle);

        return $text;
    }

    /** A zip of CSVs, one per section, named like "1-assignments.csv". */
    public static function csv_zip(array $sections): string
    {
        $file = tempnam(sys_get_temp_dir(), 'tcsv');
        $zip = new ZipArchive();
        $zip->open($file, ZipArchive::OVERWRITE);
        $number = 0;

        foreach ($sections as $key => $section) {
            $number++;
            $zip->addFromString($number.'-'.str_replace('_', '-', $key).'.csv', self::csv_text($section['head'], $section['rows']));
        }

        $zip->close();
        $bytes = file_get_contents($file);
        @unlink($file);

        return $bytes;
    }

    public static function xlsx(array $sections, string $brand): string
    {
        $sheets = array();

        foreach ($sections as $section) {
            $rows = array();
            foreach (self::ordered($section['head'], $section['rows']) as $row) {
                $line = array();
                foreach ($row as $column => $value) {
                    $line[] = self::xlsx_value($column, $value);
                }
                $rows[] = $line;
            }
            $sheets[] = array(
                'name' => $section['name'],
                'head' => $section['head'],
                'rows' => $rows,
                'widths' => array_fill(0, count($section['head']), 18)
            );
        }

        $color = ltrim($brand, '#');

        return XlsxWriter::build($sheets, preg_match('/^[0-9A-Fa-f]{6}$/', $color) ? $color : '1F3A5F');
    }

    /** A strict YYYY-MM-DD date, or null. */
    public static function valid_date($value)
    {
        $value = (string) $value;

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = DateTime::createFromFormat('!Y-m-d', $value);

        return ($date !== false && $date->format('Y-m-d') === $value) ? $value : null;
    }

    /** A file name part made of letters, digits and dashes. */
    public static function slug(string $value): string
    {
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-');

        return $slug === '' ? 'records' : substr($slug, 0, 60);
    }
}
