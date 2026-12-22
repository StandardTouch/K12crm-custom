<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\AuditLog;
use App\Models\Student;

beforeEach(function () {
    $this->school = s1School('alpha', true);
    s1Year($this->school);
    $this->campusId = s1MainCampus($this->school);
    $this->gradeId = inSchool($this->school, fn () => \App\Models\Grade::first()->id);
    $this->registrar = staffIn($this->school, 'Registrar', 'reg@alpha.test');
    [$this->family] = s1Family($this->school, 'Hamid', '0515555555');
    [$this->otherFamily] = s1Family($this->school, 'Other', '0516666666');
    $this->existing = s1Child($this->school, $this->family, 'Sara', 'Ali', '2018-05-04');
});

function registerPayload(array $overrides = []): array
{
    return array_merge([
        'family_mode' => 'existing', 'family_id' => test()->otherFamily->id,
        'first_name' => 'Sara', 'last_name' => 'Ali', 'date_of_birth' => '2018-05-04',
        'campus_id' => test()->campusId, 'grade_id' => test()->gradeId,
    ], $overrides);
}

it('asks for a reason when a student with the same name and birth date already exists', function () {
    $before = Student::withoutGlobalScopes()->count();

    $this->actingAs($this->registrar)->withSession(['school_id' => $this->school->id])
        ->post('/sis/students', registerPayload())
        ->assertSessionHasErrors('duplicate');

    expect(Student::withoutGlobalScopes()->count())->toBe($before);
});

it('asks for a reason when the national id matches a student with another name', function () {
    s1Child($this->school, $this->family, 'Yusuf', 'Omar', '2016-01-01', '784-1111');

    $this->actingAs($this->registrar)->withSession(['school_id' => $this->school->id])
        ->post('/sis/students', registerPayload(['first_name' => 'Nour', 'last_name' => 'Khalid', 'date_of_birth' => '2019-02-02', 'national_id' => '784-1111']))
        ->assertSessionHasErrors('duplicate');
});

it('registers the student when a reason is given and records it in the audit log', function () {
    $before = Student::withoutGlobalScopes()->count();

    $this->actingAs($this->registrar)->withSession(['school_id' => $this->school->id])
        ->post('/sis/students', registerPayload(['duplicate_reason' => 'Different child, same name']))
        ->assertSessionHasNoErrors();

    expect(Student::withoutGlobalScopes()->count())->toBe($before + 1);
    $log = AuditLog::withoutGlobalScopes()->where('action', 'student.register')->latest('id')->first();
    expect(json_encode($log->after ?? $log->toArray()))->toContain('Different child, same name');
});

it('does not treat a same-name student in another school as a match', function () {
    $bravo = s1School('bravo', true);
    s1Year($bravo);
    $bravoFamily = s1Family($bravo, 'Bravo', '0517777777')[0];
    s1Child($bravo, $bravoFamily, 'Lina', 'Ali', '2018-05-04');

    $this->actingAs($this->registrar)->withSession(['school_id' => $this->school->id])
        ->post('/sis/students', registerPayload(['first_name' => 'Lina']))
        ->assertSessionHasNoErrors();
});
