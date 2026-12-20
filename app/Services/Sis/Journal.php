<?php

namespace App\Services\Sis;

use App\Models\Sis\JournalEntry;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * EY family journal (SIS-33). Staff write observations; a second person approves them. Parents see only approved entries.
 * Photos are private files, linked with a short HMAC token (like student photos), and only for approved entries
 * when a parent asks.
 */
class Journal
{
    public const STATUSES = ['draft', 'approved'];

    public static function add(Student $student, array $data, User $by, ?UploadedFile $photo = null): JournalEntry
    {
        Sis::assertEnabled();
        $entry = JournalEntry::create([
            'student_id' => $student->id, 'author_id' => $by->id, 'observed_on' => $data['observed_on'],
            'milestone' => $data['milestone'] ?? null, 'observation' => $data['observation'], 'status' => 'draft',
        ]);
        if ($photo) {
            $entry->forceFill(['photo_path' => $photo->storeAs(
                "sis/journal/{$student->school_id}/{$student->id}", 'journal-'.Str::random(12).'.'.($photo->extension() ?: 'jpg'), 'local'
            )])->save();
        }
        SisAudit::record('journal.add', $student, null, ['entry_id' => $entry->id, 'milestone' => $entry->milestone], 'ui', $by);

        return $entry;
    }

    public static function approve(JournalEntry $entry, User $by): void
    {
        if ($entry->status === 'approved') {
            return;
        }
        $entry->forceFill(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()])->save();
        SisAudit::record('journal.approve', $entry->student, ['status' => 'draft'], ['entry_id' => $entry->id, 'status' => 'approved'], 'ui', $by);
    }

    /** Every entry for staff, newest first. */
    public static function forStaff(Student $student): Collection
    {
        return JournalEntry::where('student_id', $student->id)->orderByDesc('observed_on')->orderByDesc('id')->limit(100)->get();
    }

    /** Approved entries only, for parents. */
    public static function forParents(Student $student): Collection
    {
        return JournalEntry::where('student_id', $student->id)->where('status', 'approved')
            ->orderByDesc('observed_on')->orderByDesc('id')->limit(50)->get();
    }

    /** Short-lived link to a journal photo. The route still checks the login and who may see the entry. */
    public static function photoUrl(JournalEntry $entry, string $routeName, int $minutes = 30): ?string
    {
        if (! $entry->photo_path) {
            return null;
        }
        $expires = Carbon::now()->addMinutes($minutes)->timestamp;

        return route($routeName, ['entry' => $entry->id, 'e' => $expires, 's' => self::signature((int) $entry->school_id, (int) $entry->id, $expires)], false);
    }

    public static function photoLinkValid(JournalEntry $entry, mixed $expires, mixed $signature): bool
    {
        if (! is_numeric($expires) || (int) $expires < now()->timestamp || ! is_string($signature)) {
            return false;
        }

        return hash_equals(self::signature((int) $entry->school_id, (int) $entry->id, (int) $expires), $signature);
    }

    private static function signature(int $schoolId, int $entryId, int $expires): string
    {
        return hash_hmac('sha256', "journal|{$schoolId}|{$entryId}|{$expires}", (string) config('app.key'));
    }
}
