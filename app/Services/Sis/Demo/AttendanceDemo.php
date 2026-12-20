<?php

namespace App\Services\Sis\Demo;

use App\Models\School;
use App\Models\Sis\AbsenceRequest;
use App\Models\Sis\AttendanceCode;
use App\Models\Sis\ConsentForm;
use App\Models\Sis\ConsentResponse;
use App\Models\Sis\Notice;
use App\Models\Sis\SectionPlacement;
use App\Models\Student;
use App\Services\Sis\AttendanceCodes;
use App\Services\Sis\Notices;
use App\Services\Sis\Sis;
use Illuminate\Support\Carbon;

/**
 * Demo attendance and family items (order 40). Idempotent: rows with is_demo are created once.
 *  - Codes: the five defaults plus M (medical appointment), which the excused categories use.
 *  - Absence alerts are switched on for the demo school only, at 10:00.
 *  - Two absence requests (one waiting, one accepted for a future day, so it pre-fills new registers).
 *  - Two school notices, sent to families on the portal and by email.
 *  - One consent form for the first students in the school (three responses, one signed).
 */
class AttendanceDemo implements SisDemoPart
{
    public function order(): int
    {
        return 40;
    }

    public function load(School $school): void
    {
        $year = Sis::currentYear();
        if (! $year) {
            return;
        }

        AttendanceCodes::forSchool($school->id);
        AttendanceCode::firstOrCreate(
            ['school_id' => $school->id, 'code' => 'M'],
            ['label_en' => 'Medical appointment', 'label_ar' => 'موعد طبي', 'category' => 'excused', 'counts_present' => false, 'sort' => 6, 'is_active' => true, 'is_demo' => true]
        );

        $settings = $school->settings ?? [];
        data_set($settings, 'sis.alerts.absence.enabled', true);
        data_set($settings, 'sis.alerts.absence.time', '10:00');
        $school->forceFill(['settings' => $settings])->save();

        $students = Student::whereIn('id', SectionPlacement::query()->pluck('student_id'))->orderBy('id')->limit(6)->get();
        if ($students->count() >= 2 && ! AbsenceRequest::where('is_demo', true)->exists()) {
            $this->absenceRequests($students);
        }

        if (! Notice::where('is_demo', true)->exists()) {
            $this->notices();
        }

        if ($students->isNotEmpty() && ! ConsentForm::where('is_demo', true)->exists()) {
            $this->consent($students->take(3));
        }
    }

    /** @param \Illuminate\Support\Collection<int, Student> $students */
    private function absenceRequests($students): void
    {
        $waitingGuardian = $students[0]->family?->guardians()->first();
        $acceptedGuardian = $students[1]->family?->guardians()->first();
        if ($waitingGuardian) {
            AbsenceRequest::create([
                'student_id' => $students[0]->id, 'guardian_id' => $waitingGuardian->id,
                'date_from' => Carbon::today()->addDays(3)->toDateString(), 'date_to' => Carbon::today()->addDays(3)->toDateString(),
                'sessions' => 'all', 'reason' => 'appointment', 'note' => 'Dentist appointment in the morning.', 'status' => 'pending', 'is_demo' => true,
            ]);
        }
        if ($acceptedGuardian) {
            AbsenceRequest::create([
                'student_id' => $students[1]->id, 'guardian_id' => $acceptedGuardian->id,
                'date_from' => Carbon::today()->addDays(7)->toDateString(), 'date_to' => Carbon::today()->addDays(8)->toDateString(),
                'sessions' => 'all', 'reason' => 'family', 'note' => 'Family travel.', 'status' => 'approved',
                'decision_note' => 'Approved. Have a good trip.', 'decided_at' => now(), 'is_demo' => true,
            ]);
        }
    }

    private function notices(): void
    {
        $items = [
            ['Parent evening on Thursday', 'Join us on Thursday at 17:30 in the main hall to meet the leadership team.', 'الاجتماع المسائي للأسر يوم الخميس الساعة 5:30 في القاعة الرئيسية.'],
            ['Uniform reminder', 'Please check that name labels are on all uniform items before the next week.', 'يرجى التأكد من وضع الأسماء على جميع قطع الزي قبل الأسبوع القادم.'],
        ];
        foreach ($items as [$title, $en, $ar]) {
            $notice = Notice::create([
                'title' => $title, 'body_en' => $en, 'body_ar' => $ar, 'audience_type' => 'school', 'audience_ids' => [],
                'recipients' => ['guardians'], 'channels' => ['portal', 'email'], 'status' => 'draft', 'is_demo' => true,
            ]);
            Notices::send($notice);
        }
    }

    /** @param \Illuminate\Support\Collection<int, Student> $students */
    private function consent($students): void
    {
        $form = ConsentForm::create([
            'title' => 'Trip to the science centre', 'body_en' => 'Your child will visit the science centre on 14 January. The trip is free and the school bus is included.',
            'body_ar' => 'سيزور طفلكم مركز العلوم يوم 14 يناير. الرحلة مجانية ويشمل ذلك الحافلة المدرسية.',
            'audience_type' => 'school', 'audience_ids' => [], 'due_on' => Carbon::today()->addDays(10)->toDateString(),
            'status' => 'open', 'is_demo' => true,
        ]);
        foreach ($students as $i => $student) {
            ConsentResponse::create([
                'form_id' => $form->id, 'student_id' => $student->id,
                'status' => $i === 0 ? 'signed' : 'pending',
                'signed_name' => $i === 0 ? $student->family?->name : null,
                'signed_at' => $i === 0 ? now() : null,
                'guardian_id' => $i === 0 ? $student->family?->guardians()->first()?->id : null,
            ]);
        }
    }
}
