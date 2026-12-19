<?php

use App\Services\LeadImport;
use App\Services\XlsxReader;
use App\Support\Tenant;

/** Builds a minimal workbook: one sheet, shared strings, one inline string and a numeric cell. */
function miniWorkbook(): string
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst><si><t>parent_name</t></si><si><t>child_name</t></si><si><t>phone</t></si><si><t>Huda Saleh</t></si><si><t>Yousef</t></si></sst>');
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet><sheetData>'
        .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row>'
        .'<row r="2"><c r="A2" t="s"><v>3</v></c><c r="B2" t="s"><v>4</v></c><c r="D2" t="inlineStr"><is><t>+966503333333</t></is></c></row>'
        .'</sheetData></worksheet>');
    $zip->close();

    return $path;
}

it('reads the first sheet of an xlsx file into CSV rows, keeping empty cells in place', function () {
    $csv = XlsxReader::toCsv(miniWorkbook());

    expect(str_getcsv(strtok($csv, "\n")))->toBe(['parent_name', 'child_name', 'phone'])
        ->and(str_getcsv(explode("\n", $csv)[1]))->toBe(['Huda Saleh', 'Yousef', '', '+966503333333']);
});

it('imports an xlsx lead file through the same preview as CSV', function () {
    $school = makeSchool('xlsx-imp');
    Tenant::set($school);
    $id = LeadImport::store(miniWorkbook(), $school->id, 'xlsx');

    $preview = LeadImport::preview($id, $school->id);

    expect($preview['counts']['New'])->toBe(0)
        ->and($preview['counts']['Rejected'])->toBe(1);
});
