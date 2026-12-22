<?php

namespace App\Console\Commands;

use App\Models\Sis\LifecycleEvent;
use App\Models\Student;
use App\Models\School;
use App\Services\Sis\Lifecycle;
use App\Services\Sis\Sis;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Retention (SIS-20, decision 18): students who left more than N years ago (school setting sis.retention_years,
 * default 7) are archived. Archive is the default and changes no personal data. Anonymising removes names and IDs,
 * is off by default, and needs both --anonymize and --confirm. Only schools with SIS on are processed.
 */
class SisRetentionCommand extends Command
{
    protected $signature = 'sis:retention
        {--school= : School id or slug (default: every school with SIS on)}
        {--dry-run : List what would change, write nothing}
        {--anonymize : Also remove names and IDs of archived leavers (needs --confirm)}
        {--confirm : Confirms an anonymising run}';

    protected $description = 'Archive students who left more than the retention period ago. Anonymising is optional and needs --confirm.';

    public function handle(): int
    {
        if ($this->option('anonymize') && ! $this->option('confirm')) {
            $this->error('Anonymising removes names and IDs. Add --confirm to go ahead.');

            return self::FAILURE;
        }

        $schools = School::query()->where('sis_enabled', true)
            ->when($this->option('school'), fn ($q, $s) => $q->whereKey($s)->orWhere('slug', $s))
            ->orderBy('id')->get();

        foreach ($schools as $school) {
            Tenant::set($school);
            try {
                $this->runFor($school);
            } finally {
                Tenant::clear();
            }
        }

        return self::SUCCESS;
    }

    private function runFor(School $school): void
    {
        Sis::assertEnabled($school);
        $years = max(1, (int) $school->setting('sis.retention_years', 7));
        $cutoff = Carbon::today()->subYears($years);

        $leavers = LifecycleEvent::whereIn('type', ['withdraw', 'graduate', 'transfer'])
            ->where('effective_on', '<', $cutoff->toDateString())
            ->pluck('student_id')->unique()
            ->filter()
            ->values();

        $students = Student::whereIn('id', $leavers)->whereIn('sis_status', ['withdrawn', 'graduated', 'transferred'])->orderBy('id')->get();
        $this->line("{$school->name}: {$students->count()} student(s) left before {$cutoff->toDateString()} (retention {$years} years).");

        if ($this->option('dry-run')) {
            return;
        }

        foreach ($students as $student) {
            Lifecycle::apply($student, 'archive', ['effective_on' => Carbon::today()->toDateString(), 'reason' => __('ui.retention.retention_years', ['years' => $years], in_array($school->default_locale, ['en', 'ar'], true) ? $school->default_locale : 'en')]);
            if ($this->option('anonymize')) {
                $student->forceFill([
                    'first_name' => 'Former', 'last_name' => 'student '.$student->id, 'first_name_ar' => null, 'last_name_ar' => null,
                    'national_id' => null, 'passport_no' => null, 'photo_path' => null,
                ])->save();
            }
        }
    }
}
