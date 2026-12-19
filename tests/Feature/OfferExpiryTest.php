<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Message;
use App\Models\Offer;
use App\Models\Student;
use App\Services\Offers;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

function sentOffer(string $slug, string $expires): Offer
{
    $school = makeSchool($slug);
    [$family] = familyIn($school, 'Alpha');
    Tenant::set($school);
    $student = Student::where('family_id', $family->id)->first();
    $app = Application::create([
        'ref_no' => 'APP-'.$slug, 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => 2027, 'stage' => 'Offer Sent',
    ]);

    return Offer::create(['application_id' => $app->id, 'status' => 'Sent', 'body_en' => 'Offer', 'body_ar' => 'عرض', 'expires_on' => $expires, 'sent_at' => now()]);
}

it('marks a sent offer expired once its date has passed', function () {
    $offer = sentOffer('offer-exp', '2026-12-10');

    expect(Offers::expireDue(Carbon::parse('2026-12-18')))->toBe(1)
        ->and($offer->fresh()->status)->toBe('Expired')
        ->and(Offers::expireDue(Carbon::parse('2026-12-18')))->toBe(0);
});

it('leaves an offer alone on its expiry day and sends a reminder 3 days before', function () {
    $offer = sentOffer('offer-remind', '2026-12-21');

    expect(Offers::expireDue(Carbon::parse('2026-12-21')))->toBe(0)
        ->and(Offers::sendReminders(Carbon::parse('2026-12-18')))->toBe(1)
        ->and(Offers::sendReminders(Carbon::parse('2026-12-18')))->toBe(0)
        ->and(Message::where('idempotency_key', 'offer-remind:'.$offer->id.':2026-12-18')->count())->toBe(1);
});

it('does not remind on a day that is not 3 or 1 before expiry', function () {
    sentOffer('offer-quiet', '2026-12-30');

    expect(Offers::sendReminders(Carbon::parse('2026-12-18')))->toBe(0);
});
