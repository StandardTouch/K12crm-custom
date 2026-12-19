<?php

use App\Services\Pdf;
use App\Support\Tenant;

it('leaves English text alone and shapes Arabic into presentation forms', function () {
    expect(Pdf::shape('Receipt 1,250.000 OMR'))->toBe('Receipt 1,250.000 OMR');
    expect(Pdf::shape(''))->toBe('');
    expect(Pdf::shape('مرحبا'))->not->toBe('مرحبا');
});

it('renders a PDF for the current school in a tenant request', function () {
    $school = makeSchool('alpha');
    Tenant::set($school);
    $response = Pdf::render('pdf.layout', ['title' => 'Test'], 'test.pdf');
    Tenant::clear();

    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect($response->headers->get('content-disposition'))->toContain('test.pdf');
});
