<?php

namespace App\Services\Sis;

use App\Models\Sis\House;
use App\Models\Sis\HouseCompetition;
use App\Models\Sis\HouseMember;
use App\Models\Sis\HousePoint;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Houses (SIS-35): each student belongs to one house. Points go into a ledger (who, when, why). A competition sets a date
 * window; the leaderboard counts points in the running competition, or all points when none is running.
 */
class Houses
{
    public const MAX_POINTS = 20;

    public static function runningCompetition(?Carbon $on = null): ?HouseCompetition
    {
        $on = ($on ?? Carbon::today())->toDateString();

        return HouseCompetition::where('starts_on', '<=', $on)->where('ends_on', '>=', $on)->orderByDesc('starts_on')->first();
    }

    /** @return array{competition: ?string, rows: list<array<string, mixed>>} */
    public static function leaderboard(): array
    {
        $competition = self::runningCompetition();
        $points = HousePoint::query()
            ->when($competition, fn ($q) => $q->whereBetween('awarded_on', [$competition->starts_on->toDateString(), $competition->ends_on->toDateString()]))
            ->whereNull('voided_at')->selectRaw('house_id, SUM(points) as total')->groupBy('house_id')->pluck('total', 'house_id');

        $rows = House::withCount('members')->orderBy('sort')->orderBy('name')->get()
            ->map(fn (House $h) => ['id' => $h->id, 'name' => $h->name, 'color' => $h->color, 'members' => $h->members_count, 'points' => (int) ($points[$h->id] ?? 0)])
            ->sortByDesc('points')->values()->all();

        return ['competition' => $competition?->name, 'rows' => $rows];
    }

    public static function addHouse(array $data, User $by): House
    {
        Sis::assertEnabled();
        $house = House::create(['name' => $data['name'], 'color' => $data['color'] ?? '#6b21a8', 'sort' => (int) ($data['sort'] ?? 0)]);
        SisAudit::record('house.create', $house, null, ['name' => $house->name], 'ui', $by);

        return $house;
    }

    public static function assign(Student $student, House $house, User $by): HouseMember
    {
        Sis::assertEnabled();
        $before = HouseMember::where('student_id', $student->id)->value('house_id');
        $member = HouseMember::updateOrCreate(['student_id' => $student->id], ['house_id' => $house->id]);
        SisAudit::record('house.assign', $student, ['house_id' => $before], ['house_id' => $house->id], 'ui', $by);

        return $member;
    }

    public static function award(House $house, ?Student $student, int $points, string $reason, User $by): HousePoint
    {
        Sis::assertEnabled();
        abort_if($points === 0 || abs($points) > self::MAX_POINTS, 422);
        if ($student && self::houseFor($student)?->id !== $house->id) {
            throw new SisRuleException(__('sis_engagement.error_wrong_house'));
        }
        $row = HousePoint::create([
            'house_id' => $house->id, 'student_id' => $student?->id, 'points' => $points, 'reason' => $reason,
            'awarded_by' => $by->id, 'awarded_on' => Carbon::today(),
        ]);
        if ($student) {
            SisAudit::record('house.points', $student, null, ['house_id' => $house->id, 'points' => $points], 'ui', $by);
        }

        return $row;
    }

    public static function addCompetition(array $data, User $by): HouseCompetition
    {
        Sis::assertEnabled();
        $competition = HouseCompetition::create(['name' => $data['name'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on']]);
        SisAudit::record('house.competition', null, null, ['name' => $competition->name], 'ui', $by);

        return $competition;
    }

    /** @return Collection<int, House> */
    public static function all(): Collection
    {
        return House::orderBy('sort')->orderBy('name')->get();
    }

    /** A student's house, or null. */
    public static function houseFor(Student $student): ?House
    {
        return HouseMember::where('student_id', $student->id)->with('house')->first()?->house;
    }
}
