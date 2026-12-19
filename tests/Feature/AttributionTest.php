<?php

use App\Services\Attribution;
use App\Models\Touchpoint;
use App\Models\Inquiry;
use App\Support\Tenant;
use Illuminate\Support\Collection;

it('splits credit by the four models and always adds to one per enrolment', function () {
    expect(Attribution::weights(3, 'first'))->toBe([1.0, 0.0, 0.0])
        ->and(Attribution::weights(3, 'last'))->toBe([0.0, 0.0, 1.0])
        ->and(array_sum(Attribution::weights(4, 'linear')))->toBeGreaterThan(0.999)->toBeLessThan(1.001)
        ->and(Attribution::weights(4, 'position'))->toBe([0.4, 0.1, 0.1, 0.4])
        ->and(Attribution::weights(1, 'position'))->toBe([1.0]);
});

it('credits the sources an enrolled family came through', function () {
    $school = makeSchool('attr');
    Tenant::set($school);
    $inquiry = inquiryIn($school);
    Touchpoint::where('inquiry_id', $inquiry->id)->delete(); // only the two touches below
    Touchpoint::create(['school_id' => $school->id, 'inquiry_id' => $inquiry->id, 'source' => 'meta-lead-ad', 'touched_at' => now()->subDays(10)]);
    Touchpoint::create(['school_id' => $school->id, 'inquiry_id' => $inquiry->id, 'source' => 'whatsapp', 'touched_at' => now()->subDays(2)]);

    $touches = Touchpoint::all()->groupBy('inquiry_id');
    $enrolled = collect([$inquiry->id]);

    expect(Attribution::credit($touches, $enrolled, 'first'))->toBe(['meta-lead-ad' => 1.0])
        ->and(Attribution::credit($touches, $enrolled, 'last'))->toBe(['whatsapp' => 1.0])
        ->and(Attribution::credit($touches, collect(), 'linear'))->toBe([]);
});

it('records a touchpoint when a lead is created', function () {
    $school = makeSchool('attr-create');
    Tenant::set($school);
    \App\Services\Inquiries::create(['parent_name' => 'A', 'child_name' => 'B', 'phone' => '+971500000001', 'utm_campaign' => 'spring'], 'website');

    expect(Touchpoint::count())->toBe(1)->and(Touchpoint::first()->campaign)->toBe('spring');
});
