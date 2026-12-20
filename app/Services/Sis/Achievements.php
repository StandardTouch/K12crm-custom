<?php

namespace App\Services\Sis;

use App\Models\Sis\Achievement;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;

/** Achievements (SIS-36): awards, clubs, sport, volunteer hours and participation. */
class Achievements
{
    public const KINDS = ['award', 'club', 'sport', 'volunteer', 'participation'];

    public static function add(Student $student, array $data, User $by): Achievement
    {
        Sis::assertEnabled();
        $row = Achievement::create([
            'student_id' => $student->id, 'kind' => $data['kind'], 'title' => $data['title'],
            'organisation' => $data['organisation'] ?? null, 'occurred_on' => $data['occurred_on'] ?? null,
            'hours' => $data['kind'] === 'volunteer' ? ($data['hours'] ?? null) : null, 'notes' => $data['notes'] ?? null,
            'recorded_by' => $by->id,
        ]);
        SisAudit::record('achievement.add', $student, null, ['achievement_id' => $row->id, 'kind' => $row->kind], 'ui', $by);

        return $row;
    }

    /** @return Collection<int, Achievement> */
    public static function forStudent(Student $student): Collection
    {
        return Achievement::where('student_id', $student->id)->orderByDesc('occurred_on')->orderByDesc('id')->limit(100)->get();
    }

    public static function volunteerHours(Student $student): float
    {
        return (float) Achievement::where('student_id', $student->id)->where('kind', 'volunteer')->sum('hours');
    }
}
