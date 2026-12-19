<?php

namespace App\Services;

use ZipArchive;

/**
 * Reads the first sheet of an .xlsx file into CSV text, so lead imports handle Excel the same as CSV.
 * Reads the workbook XML directly (no extra library). Formulas are read as their stored values.
 */
class XlsxReader
{
    public static function toCsv(string $path): string
    {
        $zip = new ZipArchive;
        abort_unless($zip->open($path) === true, 422, 'That file is not a readable Excel workbook.');

        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $sst = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
            foreach ($sst?->si ?? [] as $si) {
                $shared[] = self::text($si);
            }
        }

        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        abort_if($sheet === false, 422, 'The workbook has no first sheet.');

        $ws = simplexml_load_string($sheet, \SimpleXMLElement::class, LIBXML_NONET);
        $out = fopen('php://temp', 'r+');
        foreach ($ws?->sheetData->row ?? [] as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $col = self::columnIndex((string) $c['r']);
                $cells[$col] = self::cellValue($c, $shared);
            }
            if (!$cells) {
                continue;
            }
            $line = [];
            for ($i = 0, $max = max(array_keys($cells)); $i <= $max; $i++) {
                $line[] = $cells[$i] ?? '';
            }
            fputcsv($out, $line);
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    private static function cellValue(\SimpleXMLElement $c, array $shared): string
    {
        $type = (string) $c['t'];
        if ($type === 's') {
            return $shared[(int) $c->v] ?? '';
        }
        if ($type === 'inlineStr') {
            return self::text($c->is);
        }

        return (string) ($c->v ?? '');
    }

    /** Joins the text runs of a shared string or inline string. */
    private static function text(\SimpleXMLElement $node): string
    {
        if (isset($node->t)) {
            return (string) $node->t;
        }

        return collect($node->r ?? [])->map(fn ($r) => (string) $r->t)->implode('');
    }

    /** "C5" => 2 (zero-based). */
    private static function columnIndex(string $ref): int
    {
        preg_match('/^([A-Z]+)/', $ref, $m);
        $letters = $m[1] ?? 'A';
        $n = 0;
        foreach (str_split($letters) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }
}
