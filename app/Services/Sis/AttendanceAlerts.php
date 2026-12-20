<?php

namespace App\Services\Sis;

use App\Models\Sis\AttendanceMark;
use App\Models\Student;
use App\Services\MessageTemplates;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Same-day absence alerts to families, at the school's alert time (default 10:00 school local), one message
 * per guardian per kind per day. Settings: sis.alerts.absence.enabled (off for real schools by default),
 * sis.alerts.absence.time, sis.alerts.late.enabled (off by default). Runs from sis:absence-alerts, which only
 * acts on schools with SIS on, and each delivery is deduplicated so a repeat run sends nothing new.
 */
class AttendanceAlerts
{
    /**
     * Sends the alerts for the school that is current (the tenant), if it is the alert time yet.
     *
     * @return array{absence: int, late: int}
     */
    public static function runForCurrentSchool(?Carbon $now = null): array
    {
        Sis::assertEnabled();
        $school = Tenant::school();
        $sent = ['absence' => 0, 'late' => 0];

        $now = ($now ?? Carbon::now())->setTimezone(AttendanceSchemes::timezone());
        $date = $now->toDateString();
        $absenceOn = (bool) $school->setting('sis.alerts.absence.enabled', false);
        $lateOn = (bool) $school->setting('sis.alerts.late.enabled', false);
        if (! $absenceOn && ! $lateOn) {
            return $sent;
        }
        if (! SchoolCalendar::isSchoolDay($date)) {
            return $sent;
        }

        $time = (string) $school->setting('sis.alerts.absence.time', '10:00');
        if ($now->format('H:i') < $time) {
            return $sent;
        }

        Notices::ensureAlertTemplates();

        if ($absenceOn) {
            $sent['absence'] = self::send('absence', ['absent'], $date);
        }
        if ($lateOn) {
            $sent['late'] = self::send('late', ['late'], $date);
        }

        return $sent;
    }

    /** @param list<string> $categories */
    private static function send(string $kind, array $categories, string $date): int
    {
        $marks = AttendanceMark::with(['student:id,first_name,last_name,family_id', 'code:id,category', 'register:id,date,status'])
            ->whereHas('code', fn ($q) => $q->whereIn('category', $categories))
            ->whereHas('register', fn ($q) => $q->where('status', 'submitted')->whereDate('date', $date))
            ->get();

        $byStudent = $marks->filter(fn (AttendanceMark $m) => $m->student !== null)->groupBy('student_id');
        if ($byStudent->isEmpty()) {
            return 0;
        }

        $sent = 0;
        $pairs = Notices::guardiansFor($byStudent->keys()->map(fn ($id) => (int) $id));
        foreach ($pairs->groupBy(fn ($row) => $row[0]->id) as $rows) {
            $guardian = $rows->first()[0];
            $students = $rows->map(fn ($row) => $byStudent->get($row[1])?->first()?->student)->filter()->unique('id')->values();
            if ($students->isEmpty()) {
                continue;
            }

            $family = $guardian->family;
            $channel = $family ? Notices::alertChannel($family) : 'email';
            if (Notices::addressFor($channel, $guardian, null) === null) {
                $channel = 'email';
            }

            $values = [
                'family.name' => $family?->name ?? $guardian->name,
                'student.names' => $students->map(fn (Student $s) => $s->fullName())->implode(', '),
                'school.name' => Tenant::school()->name,
                'absence.date' => $date,
            ];
            $message = MessageTemplates::render('sis_'.$kind, $values, ['en', 'ar']);

            $delivery = Notices::deliver($kind, $channel, $guardian, null, null, $message['subject'], $message['body'], $kind.':'.$date.':guardian:'.$guardian->id);
            if ($delivery->status === 'sent') {
                $sent++;
            }
        }

        return $sent;
    }
}
