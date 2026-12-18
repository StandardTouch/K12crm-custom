<?php

use App\Models\DiscountRule;
use App\Models\Student;
use App\Services\Fees;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

it('gives the second child the sibling rule, ordered by date of birth', function () {
    $school = makeSchool('fees-sib');
    [$family] = familyIn($school, 'Alpha');
    Tenant::set($school);
    $older = Student::where('family_id', $family->id)->orderBy('date_of_birth')->first();
    DiscountRule::create(['label' => 'Second child', 'kind' => 'sibling', 'child_position' => 2, 'percent_bp' => 1000, 'is_active' => true]);

    // Make a second child in the same family if the seeded family has only one.
    if (Student::where('family_id', $family->id)->count() < 2) {
        $younger = Student::create(['school_id' => $school->id, 'family_id' => $family->id, 'first_name' => 'Second', 'last_name' => 'Child', 'date_of_birth' => '2020-01-01']);
    } else {
        $younger = Student::where('family_id', $family->id)->where('id', '!=', $older->id)->first();
    }

    expect(Fees::childPosition($older))->toBe(1)
        ->and(Fees::siblingDiscount($younger)[0])->toBe(1000);
});

it('rounds discounts to the minor unit, so 3-decimal currencies keep their fils', function () {
    // 12.345 OMR is 12345 baisa. 10% of it is 1234.5, which rounds half up to 1235.
    expect(Fees::applyPercent(12345, 1000))->toBe(1235);
});

it('splits an instalment plan so the parts add back to the exact total', function () {
    // 1000.000 OMR over 3 payments: 333333 + 333333 + 333334 baisa.
    $rows = Fees::split(1000000, 3, Carbon::parse('2027-01-10'));

    expect(array_sum(array_column($rows, 'amount_minor')))->toBe(1000000)
        ->and($rows[2]['amount_minor'])->toBe(333334)
        ->and($rows[1]['due_on'])->toBe('2027-02-10')
        ->and($rows[2]['due_on'])->toBe('2027-03-10');
});

it('does not split a 31st-of-month start into a missing day', function () {
    $rows = Fees::split(3000, 2, Carbon::parse('2027-01-31'));

    expect($rows[1]['due_on'])->toBe('2027-02-28');
});
