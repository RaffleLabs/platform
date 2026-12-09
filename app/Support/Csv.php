<?php

namespace App\Support;

/**
 * Spreadsheet-safe CSV rows. A cell that starts with = + - @ (or a tab or return) is run as a formula when the file
 * is opened in Excel or Google Sheets, so a customer who signs up as "=HYPERLINK(…)" could attack whoever opens
 * the export. Such cells get a leading apostrophe, which spreadsheets show as plain text.
 */
class Csv
{
    /** @param resource $handle @param array<int, mixed> $row */
    public static function put($handle, array $row): void
    {
        fputcsv($handle, array_map(self::cell(...), $row), ',', '"', '');
    }

    public static function cell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
