<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use Throwable;

/**
 * Joins uploaded PDF documents after the application cover page, in one file. A PDF that cannot be
 * read (encrypted, or a layout the free reader does not support) gets a note page instead, and its
 * name is returned so the caller can say so.
 */
class ApplicationPdfMerger
{
    /**
     * @param  list<array{name: string, file: string, path: string}>  $pdfs
     * @return array{0: string, 1: list<string>} the joined PDF bytes, and the names that could not be added
     */
    public static function merge(string $coverPdf, array $pdfs): array
    {
        $pdf = new Fpdi;
        $failed = [];
        $tmp = tempnam(sys_get_temp_dir(), 'appcover');
        file_put_contents($tmp, $coverPdf);
        self::importAll($pdf, $tmp);

        foreach ($pdfs as $doc) {
            $source = tempnam(sys_get_temp_dir(), 'appdoc');
            try {
                file_put_contents($source, Storage::disk('local')->get(self::relative($doc['path'])));
                self::importAll($pdf, $source);
            } catch (Throwable) {
                $failed[] = $doc['name'];
                $pdf->AddPage();
                $pdf->SetFont('Helvetica', '', 12);
                $pdf->MultiCell(0, 8, 'The document "'.$doc['name'].'" ('.$doc['file'].') could not be added to this file. Open it from the CRM.');
            } finally {
                @unlink($source);
            }
        }

        @unlink($tmp);

        return [$pdf->Output('S'), $failed];
    }

    private static function importAll(Fpdi $pdf, string $path): void
    {
        $count = $pdf->setSourceFile($path);
        for ($page = 1; $page <= $count; $page++) {
            $template = $pdf->importPage($page);
            $size = $pdf->getTemplateSize($template);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($template);
        }
    }

    /** Document paths are stored relative to the local disk root. The export gives the absolute path. */
    private static function relative(string $absolute): string
    {
        return ltrim(str_replace(Storage::disk('local')->path(''), '', $absolute), '/');
    }
}
