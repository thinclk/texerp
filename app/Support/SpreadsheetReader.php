<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

/** Rows of the first sheet of an .xlsx file, or of a .csv file, as plain strings. No formulas are evaluated. */
final class SpreadsheetReader
{
    private const MAX_PART_BYTES = 20 * 1024 * 1024;

    /** @return array<int, list<string>> keyed by the row number shown in the spreadsheet; empty rows are left out */
    public static function rows(string $path, string $extension): array
    {
        $rows = strtolower($extension) === 'xlsx' ? self::xlsx($path) : self::csv($path);

        return array_filter($rows, fn ($row) => implode('', $row) !== '');
    }

    private static function csv(string $path): array
    {
        $handle = fopen($path, 'r');
        $rows = [];
        for ($n = 1; ($row = fgetcsv($handle, null, ',', '"', '')) !== false; $n++) {
            if ($n === 1) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]);
            }
            $rows[$n] = array_map(fn ($v) => trim((string) $v), $row);
        }
        fclose($handle);

        return $rows;
    }

    private static function xlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            self::refuse();
        }
        $shared = [];
        foreach (self::part($zip, 'xl/sharedStrings.xml')?->si ?? [] as $item) {
            $shared[] = self::text($item);
        }
        $sheet = self::part($zip, 'xl/worksheets/sheet1.xml') ?? self::refuse();
        $zip->close();

        $rows = [];
        foreach ($sheet->sheetData->row as $row) {
            $cells = [];
            $column = -1;
            foreach ($row->c as $cell) {
                $letters = preg_replace('/\d+/', '', (string) $cell['r']);
                $column = $letters === '' ? $column + 1 : array_reduce(str_split($letters), fn ($n, $l) => $n * 26 + ord($l) - 64, 0) - 1;
                if ($column > 200) {
                    continue;
                }
                $cells[$column] = trim(match ((string) $cell['t']) {
                    's' => $shared[(int) $cell->v] ?? '',
                    'inlineStr' => self::text($cell->is),
                    default => (string) $cell->v,
                });
            }
            $filled = [];
            for ($i = 0; $cells && $i <= max(array_keys($cells)); $i++) {
                $filled[] = $cells[$i] ?? '';
            }
            $rows[(int) $row['r'] ?: count($rows) + 1] = $filled;
        }

        return $rows;
    }

    private static function part(ZipArchive $zip, string $name): ?SimpleXMLElement
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            return null;
        }
        if ($stat['size'] > self::MAX_PART_BYTES) {
            self::refuse();
        }

        return simplexml_load_string($zip->getFromName($name)) ?: self::refuse();
    }

    /** Plain or rich text of a string item. */
    private static function text(SimpleXMLElement $item): string
    {
        $text = (string) $item->t;
        foreach ($item->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    private static function refuse(): never
    {
        throw ValidationException::withMessages(['file' => 'This file could not be read. Save it as .xlsx or CSV and try again.']);
    }
}
