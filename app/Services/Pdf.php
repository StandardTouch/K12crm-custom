<?php

namespace App\Services;

use App\Support\Tenant;
use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes PDFs (receipts, statements, application exports, offer letters) with the school's name,
 * Arabic-capable font and the footer. Views live in resources/views/pdf.
 */
class Pdf
{
    /**
     * dompdf does not shape Arabic: letters come out separate and in the wrong order.
     * This turns Arabic text into presentation forms in visual order, which dompdf then draws left to right.
     * Text without Arabic letters is returned unchanged.
     */
    public static function shape(?string $text): string
    {
        if ($text === null || $text === '' || ! preg_match('/\p{Arabic}/u', $text)) {
            return (string) $text;
        }

        return (new \ArPHP\I18N\Arabic('Glyphs'))->utf8Glyphs($text, 500);
    }

    /** @param array<string, mixed> $data */
    public static function render(string $view, array $data, string $filename): Response
    {
        return self::make($view, $data)->download($filename);
    }

    /** The PDF as bytes, for files that are joined with other PDFs before they are sent. */
    public static function bytes(string $view, array $data): string
    {
        return self::make($view, $data)->output();
    }

    /** @param array<string, mixed> $data */
    private static function make(string $view, array $data)
    {
        $school = Tenant::school();
        // dompdf caches font metrics here; the folder may not exist on a fresh server.
        if (! is_dir(storage_path('fonts'))) {
            @mkdir(storage_path('fonts'), 0775, true);
        }
        return DomPdf::loadView($view, $data + [
            'school' => $school,
            'lang' => app()->getLocale(),
            'dir' => app()->getLocale() === 'ar' ? 'rtl' : 'ltr',
            'fontPath' => resource_path('fonts/NotoNaskhArabic-Regular.ttf'),
        ])->setPaper('a4');
    }
}
