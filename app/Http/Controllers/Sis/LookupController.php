<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\SisPolicy;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** Small JSON lookups for pickers. Students are limited to those the user may see; staff to this school. */
class LookupController extends Controller
{
    public function students(Request $request)
    {
        $this->must('sis.access');
        [$ids, $q] = $this->terms($request);
        $query = SisPolicy::scopeStudents(Student::query(), $request->user('web'));

        if ($ids !== []) {
            $query->whereIn('students.id', $ids);
        } elseif (mb_strlen($q) < 2) {
            return response()->json([]);
        } else {
            $query->where(fn ($w) => $w->where('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%")
                ->orWhere('first_name_ar', 'like', "%{$q}%")->orWhere('student_no', 'like', "%{$q}%"));
        }

        return response()->json($query->orderBy('first_name')->limit($ids !== [] ? 50 : 20)->get(['id', 'first_name', 'last_name', 'student_no'])
            ->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->fullName(), 'studentNo' => $s->student_no])->values());
    }

    public function staff(Request $request)
    {
        $this->must('sis.access');
        [$ids, $q] = $this->terms($request);
        $query = User::whereIn('id', Tenant::school()->users()->select('users.id'));

        if ($ids !== []) {
            $query->whereIn('id', $ids);
        } elseif (mb_strlen($q) < 2) {
            return response()->json([]);
        } else {
            $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"));
        }

        return response()->json($query->orderBy('name')->limit($ids !== [] ? 50 : 20)->get(['id', 'name'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values());
    }

    /** @return array{0: list<int>, 1: string} */
    private function terms(Request $request): array
    {
        return [
            array_slice(array_map('intval', (array) $request->query('ids', [])), 0, 50),
            trim((string) $request->query('q', '')),
        ];
    }
}
