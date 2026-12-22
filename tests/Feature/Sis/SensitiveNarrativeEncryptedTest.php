<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\AuditLog;
use App\Services\Sis\Clinic;
use App\Services\Sis\Safeguarding;
use App\Services\Sis\Safety;
use App\Services\Sis\Wellbeing;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

function narrativeMigration(): object
{
    return require database_path('migrations/2026_12_23_000200_encrypt_sis_sensitive_narratives.php');
}

it('stores medical, clinic, safeguarding, incident and support plan narratives encrypted', function () {
    $school = s1School('alpha', true);
    $staff = staffIn($school, 'School administrator');
    [$family] = s1Family($school, 'Enc', '0511111111');
    $student = s1Child($school, $family, 'Amal', 'Enc');

    inSchool($school, function () use ($student, $staff) {
        $alert = Safety::addAlert($student, ['severity' => 'high', 'condition' => 'Asthma', 'medication' => 'Inhaler', 'instructions_en' => 'Sit down', 'visible_to' => 'all_staff'], $staff);
        $visit = Clinic::addVisit($student, ['visited_at' => now(), 'reason' => 'Headache', 'treatment' => 'Rest', 'medication_given' => 'None'], $staff);
        $case = Safeguarding::openCase($student, ['category' => 'neglect', 'summary' => 'Private summary'], $staff);
        $entry = Safeguarding::addEntry($case, ['kind' => 'note', 'occurred_at' => now(), 'body' => 'Private body'], $staff);
        $incident = Safety::addIncident($student, ['occurred_at' => now(), 'type' => 'injury', 'description' => 'Fell', 'actions' => 'Ice'], $staff);
        $plan = Wellbeing::saveSupportPlan($student, ['needs' => 'Reading help'], $staff);

        $values = [
            ['sis_medical_alerts', $alert, ['condition' => 'Asthma', 'medication' => 'Inhaler', 'instructions_en' => 'Sit down']],
            ['sis_clinic_visits', $visit, ['reason' => 'Headache', 'treatment' => 'Rest', 'medication_given' => 'None']],
            ['sis_safeguarding_cases', $case, ['summary' => 'Private summary']],
            ['sis_safeguarding_entries', $entry, ['body' => 'Private body']],
            ['sis_safety_incidents', $incident, ['description' => 'Fell', 'actions' => 'Ice']],
            ['sis_support_plans', $plan, ['needs' => 'Reading help']],
        ];
        foreach ($values as [$table, $model, $columns]) {
            $row = DB::table($table)->find($model->id);
            foreach ($columns as $column => $plain) {
                expect($row->$column)->not->toBe($plain)
                    ->and(Crypt::decryptString($row->$column))->toBe($plain)
                    ->and($model->fresh()->$column)->toBe($plain);
            }
        }

        // Saving the same plan text again is not reported as a change.
        Wellbeing::saveSupportPlan($student, ['needs' => 'Reading help'], $staff);
        expect(AuditLog::where('action', 'support.save')->latest('id')->first()->after['changed'])->toBe([]);
    });
});

it('encrypts existing plain rows, is safe to run twice, and can be reversed', function () {
    $school = s1School('alpha', true);
    [$family] = s1Family($school, 'Old', '0511111111');
    $student = s1Child($school, $family, 'Amal', 'Old');
    $id = DB::table('sis_medical_alerts')->insertGetId([
        'school_id' => $school->id, 'student_id' => $student->id, 'severity' => 'high', 'condition' => 'Plain condition',
        'visible_to' => 'all_staff', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $migration = narrativeMigration();

    $migration->encryptRows();
    $migration->encryptRows();
    expect(Crypt::decryptString(DB::table('sis_medical_alerts')->find($id)->condition))->toBe('Plain condition');

    $migration->decryptRows();
    expect(DB::table('sis_medical_alerts')->find($id)->condition)->toBe('Plain condition');
});
