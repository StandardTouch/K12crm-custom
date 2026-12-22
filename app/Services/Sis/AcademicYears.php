<?php

namespace App\Services\Sis;

use App\Models\Sis\AcademicYear;
use App\Models\Sis\Assessment;
use App\Models\Sis\GradingPeriod;
use App\Models\Sis\PeriodLock;
use App\Models\Sis\ReportCard;
use App\Models\Sis\StudentTarget;
use App\Models\Sis\Term;
use App\Models\Sis\TermResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves an academic year with its terms and grading periods (the Setup wizard). Business rules live here:
 * dates in order, terms and periods inside their parent, no overlapping terms, a unique name per campus,
 * and at most one active year per campus (an all-campus active year conflicts with every campus).
 */
class AcademicYears
{
    /**
     * @param  array{campus_id: ?int, name: string, starts_on: string, ends_on: string, status: string, terms: array}  $data
     */
    public static function save(array $data, ?AcademicYear $year = null): AcademicYear
    {
        Sis::assertEnabled();
        $campusId = $data['campus_id'] ?? null;
        $starts = Carbon::parse($data['starts_on'])->startOfDay();
        $ends = Carbon::parse($data['ends_on'])->startOfDay();

        if ($ends->lt($starts)) {
            throw ValidationException::withMessages(['ends_on' => __('sis_setup.error_dates_order')]);
        }
        self::checkTerms($data['terms'] ?? [], $starts, $ends);

        return DB::transaction(function () use ($data, $year, $campusId, $starts, $ends) {
            $nameTaken = AcademicYear::query()
                ->where('name', $data['name'])
                ->when($campusId === null, fn ($q) => $q->whereNull('campus_id'), fn ($q) => $q->where('campus_id', $campusId))
                ->when($year, fn ($q) => $q->where('id', '!=', $year->id))
                ->lockForUpdate()
                ->exists();
            if ($nameTaken) {
                throw ValidationException::withMessages(['name' => __('sis_setup.error_name_taken')]);
            }

            if ($data['status'] === 'active') {
                $activeClash = AcademicYear::query()
                    ->where('status', 'active')
                    ->when($year, fn ($q) => $q->where('id', '!=', $year->id))
                    ->when($campusId !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('campus_id')->orWhere('campus_id', $campusId)))
                    ->lockForUpdate()
                    ->exists();
                if ($activeClash) {
                    throw ValidationException::withMessages(['status' => __('sis_setup.error_active_clash')]);
                }
            }

            $before = $year?->load('terms.gradingPeriods')->toArray();
            $year ??= new AcademicYear;
            $year->fill([
                'campus_id' => $campusId,
                'name' => $data['name'],
                'starts_on' => $starts->toDateString(),
                'ends_on' => $ends->toDateString(),
                'status' => $data['status'],
            ])->save();

            $keptTermIds = [];
            foreach (array_values($data['terms'] ?? []) as $i => $t) {
                $term = ! empty($t['id']) ? Term::where('academic_year_id', $year->id)->findOrFail($t['id']) : new Term(['academic_year_id' => $year->id]);
                $term->fill([
                    'name' => $t['name'],
                    'starts_on' => Carbon::parse($t['starts_on'])->toDateString(),
                    'ends_on' => Carbon::parse($t['ends_on'])->toDateString(),
                    'sort' => $i + 1,
                ])->save();
                $keptTermIds[] = $term->id;

                $keptPeriodIds = [];
                foreach (array_values($t['grading_periods'] ?? []) as $j => $p) {
                    $period = ! empty($p['id']) ? GradingPeriod::where('term_id', $term->id)->findOrFail($p['id']) : new GradingPeriod(['term_id' => $term->id]);
                    $period->fill([
                        'name' => $p['name'],
                        'starts_on' => Carbon::parse($p['starts_on'])->toDateString(),
                        'ends_on' => Carbon::parse($p['ends_on'])->toDateString(),
                        'sort' => $j + 1,
                    ])->save();
                    $keptPeriodIds[] = $period->id;
                }
                $removed = GradingPeriod::where('term_id', $term->id)->whereNotIn('id', $keptPeriodIds)->get();
                foreach ($removed as $p) {
                    if (($n = self::periodUsage($p->id)) > 0) {
                        throw ValidationException::withMessages(["terms.$i.grading_periods" => __('sis_setup.error_period_in_use', ['name' => $p->name, 'count' => $n])]);
                    }
                    SisAudit::record('setup.period.remove', $p, $p->toArray(), null);
                    $p->delete();
                }
            }
            foreach (Term::with('gradingPeriods')->where('academic_year_id', $year->id)->whereNotIn('id', $keptTermIds)->get() as $gone) {
                if (($n = self::termUsage($gone)) > 0) {
                    throw ValidationException::withMessages(['terms' => __('sis_setup.error_term_in_use', ['name' => $gone->name, 'count' => $n])]);
                }
                SisAudit::record('setup.term.remove', $gone, $gone->toArray(), null);
                $gone->delete();
            }

            $year->load('terms.gradingPeriods');
            SisAudit::record($before ? 'setup.year.update' : 'setup.year.create', $year, $before, $year->toArray());

            return $year;
        });
    }

    /** How many marks, locks, results, targets and report cards hang off a grading period. */
    public static function periodUsage(int $periodId): int
    {
        return Assessment::where('grading_period_id', $periodId)->count()
            + PeriodLock::where('grading_period_id', $periodId)->count()
            + TermResult::where('grading_period_id', $periodId)->count()
            + ReportCard::where('grading_period_id', $periodId)->count()
            + StudentTarget::where('grading_period_id', $periodId)->count();
    }

    public static function termUsage(Term $term): int
    {
        return $term->gradingPeriods->sum(fn ($p) => self::periodUsage($p->id)) + ReportCard::where('term_id', $term->id)->count();
    }

    /** Terms fall inside the year, do not overlap, and their grading periods fall inside their term. */
    private static function checkTerms(array $terms, Carbon $yearStart, Carbon $yearEnd): void
    {
        $previousEnd = null;
        foreach (array_values($terms) as $i => $t) {
            $start = Carbon::parse($t['starts_on'])->startOfDay();
            $end = Carbon::parse($t['ends_on'])->startOfDay();
            $field = "terms.$i.ends_on";
            if ($end->lt($start)) {
                throw ValidationException::withMessages([$field => __('sis_setup.error_term_order')]);
            }
            if ($start->lt($yearStart) || $end->gt($yearEnd)) {
                throw ValidationException::withMessages([$field => __('sis_setup.error_term_outside_year')]);
            }
            if ($previousEnd && $start->lte($previousEnd)) {
                throw ValidationException::withMessages([$field => __('sis_setup.error_term_overlap')]);
            }
            $previousEnd = $end;

            foreach (array_values($t['grading_periods'] ?? []) as $j => $p) {
                $ps = Carbon::parse($p['starts_on'])->startOfDay();
                $pe = Carbon::parse($p['ends_on'])->startOfDay();
                if ($pe->lt($ps) || $ps->lt($start) || $pe->gt($end)) {
                    throw ValidationException::withMessages(["terms.$i.grading_periods.$j.ends_on" => __('sis_setup.error_period_outside_term')]);
                }
            }
        }
    }
}
