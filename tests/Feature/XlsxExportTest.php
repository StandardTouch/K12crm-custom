<?php

use App\Services\XlsxReader;
use App\Support\XlsxWriter;

it('writes a real xlsx file that Excel-style readers can open, with Arabic text and numbers kept', function () {
    $bytes = XlsxWriter::make(['Name', 'Amount', 'Note'], [
        ['أحمد & "Sara"', 1250.5, '<b>x</b>'],
        ['Lina', 0, null],
    ]);

    $path = tempnam(sys_get_temp_dir(), 'test-xlsx').'.xlsx';
    file_put_contents($path, $bytes);

    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    expect($zip->locateName('xl/worksheets/sheet1.xml'))->not->toBeFalse();
    $zip->close();

    // Round trip through the importer we already ship.
    $csv = XlsxReader::toCsv($path);
    expect($csv)->toContain('أحمد')
        ->and($csv)->toContain('1250.5')
        ->and($csv)->toContain('<b>x</b>');

    unlink($path);
});

it('uses the Excel content type constant', function () {
    expect(XlsxWriter::MIME)->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});
