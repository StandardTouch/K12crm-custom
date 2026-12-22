<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Support\Tenant;

beforeEach(function () {
    $this->a = makeSchool('line-a');
    $this->b = makeSchool('line-b');
    [$family, , $student] = familyIn($this->a, 'Line');
    $app = inSchool($this->a, fn () => Application::create([
        'ref_no' => 'APP-LINE-A', 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => inSchool($this->a, fn () => Campus::query()->value('id')),
        'grade_id' => inSchool($this->a, fn () => Grade::query()->value('id')),
        'academic_year' => '2027', 'stage' => 'Application Started',
    ]));
    $this->invoice = inSchool($this->a, fn () => Invoice::create([
        'application_id' => $app->id, 'number' => 'INV-LINE-A', 'currency' => 'AED', 'subtotal_minor' => 10000, 'vat_minor' => 500, 'total_minor' => 10500, 'status' => 'Unpaid',
    ]));
});

it('stamps the school from the tenant when one is set', function () {
    $line = inSchool($this->a, fn () => InvoiceLine::create([
        'invoice_id' => $this->invoice->id, 'description' => 'Tuition', 'amount_minor' => 10000,
    ]));

    expect($line->school_id)->toBe($this->a->id);
});

it('takes the school from the invoice when no tenant is set', function () {
    Tenant::clear();
    $line = InvoiceLine::create([
        'invoice_id' => $this->invoice->id, 'description' => 'Fallback fee', 'amount_minor' => 500,
    ]);

    expect($line->fresh()->school_id)->toBe($this->a->id);
});

it('keeps invoice lines inside their own school', function () {
    inSchool($this->a, fn () => InvoiceLine::create([
        'invoice_id' => $this->invoice->id, 'description' => 'Tuition', 'amount_minor' => 10000,
    ]));

    expect(inSchool($this->a, fn () => InvoiceLine::count()))->toBe(1)
        ->and(inSchool($this->b, fn () => InvoiceLine::count()))->toBe(0);
});
