<?php

require_once __DIR__.'/../Support/SisS1Helpers.php';

use App\Models\Sis\StudentAccount;
use Illuminate\Support\Facades\Hash;

it('signs a student out after the idle limit and sends them to /student/login', function () {
    $school = s1School('idle-student', true);
    [$family] = s1Family($school, 'Idle Family', '0530000111');
    $student = s1Child($school, $family, 'Sami', 'Idle');
    $account = inSchool($school, fn () => StudentAccount::create([
        'school_id' => $school->id, 'student_id' => $student->id, 'username' => 'idle'.$student->id,
        'password' => Hash::make('demo1234'), 'enabled' => true,
    ]));

    $this->actingAs($account, 'student')->withSession([
        'school_id' => $school->id,
        'last_active_at' => now()->subMinutes(config('session.idle_minutes') + 5)->timestamp,
    ])->get('/student')->assertRedirect('/student/login');

    expect(auth('student')->check())->toBeFalse();
});
