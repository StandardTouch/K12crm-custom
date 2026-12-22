<?php

namespace App\Services;

use App\Models\ReenrolmentCycle;
use App\Models\ReenrolmentRecord;
use App\Models\Student;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Re-enrolment for the next academic year. One record per student per cycle.
 * A parent confirms once; later attempts are refused so the deposit is never counted twice.
 */
class Reenrolment
{
    public static function openCycle(int $year, ?string $opensOn, ?string $closesOn, int $depositMinor): ReenrolmentCycle
    {
        return DB::transaction(function () use ($year, $opensOn, $closesOn, $depositMinor) {
            $cycle = ReenrolmentCycle::updateOrCreate(
                ['academic_year' => $year],
                ['opens_on' => $opensOn, 'closes_on' => $closesOn, 'deposit_minor' => $depositMinor, 'status' => 'Open'],
            );

            foreach (Student::all() as $student) {
                ReenrolmentRecord::firstOrCreate(
                    ['cycle_id' => $cycle->id, 'student_id' => $student->id],
                    ['school_id' => Tenant::id(), 'family_id' => $student->family_id],
                );
            }

            return $cycle;
        });
    }

    /** Sends the invitation by the family's preferred channel. Idempotent per record. */
    public static function send(ReenrolmentRecord $record, int $userId): void
    {
        $record->loadMissing(['student', 'family']);
        if ($record->status !== 'Not sent') {
            return;
        }
        $email = $record->family->primary_email;
        $m = MessageTemplates::forRecipient('reenrolment.invite', ['family.name' => $record->family->name, 'student.name' => $record->student->first_name], $record->family);
        Messaging::send('email', $record->student, $email, $m['subject'], $m['body'], 'reenrol:'.$record->id, $userId, purpose: Messaging::BULK);

        $record->update(['status' => 'Sent', 'sent_at' => now()]);
        Activities::log($record->student, 'system', 'Re-enrolment invitation sent.', $userId);
    }

    public static function confirm(ReenrolmentRecord $record, bool $needsTransport, ?string $note): ReenrolmentRecord
    {
        return self::respond($record, function (ReenrolmentRecord $r) use ($needsTransport, $note) {
            $r->update([
                'status' => 'Confirmed', 'needs_transport' => $needsTransport, 'note' => $note,
                'deposit_minor' => (int) ($r->cycle->deposit_minor ?? 0),
            ]);
        });
    }

    public static function notReturning(ReenrolmentRecord $record, string $reason): ReenrolmentRecord
    {
        return self::respond($record, fn (ReenrolmentRecord $r) => $r->update(['status' => 'Not returning', 'reason' => mb_substr($reason, 0, 300)]));
    }

    private static function respond(ReenrolmentRecord $record, callable $change): ReenrolmentRecord
    {
        return DB::transaction(function () use ($record, $change) {
            $locked = ReenrolmentRecord::lockForUpdate()->findOrFail($record->id);
            $locked->load('cycle');
            if (in_array($locked->status, ['Confirmed', 'Not returning'], true)) {
                abort(409, 'This family has already answered.');
            }
            if ($locked->cycle->status !== 'Open') {
                abort(422, 'The re-enrolment window is closed.');
            }
            $change($locked);
            $locked->update(['responded_at' => now()]);
            Activities::log($locked->student, 'system', 'Re-enrolment answer: '.$locked->fresh()->status.'.', null);

            return $locked->fresh();
        });
    }
}
