<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Application;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\School;
use App\Models\Sis\AuditLog;
use App\Models\Student;
use App\Services\Sis\StudentProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

/** A UAE school with SIS on, one year, one campus, one student with an application, and a registrar. */
function s2Fixture(): array
{
    $school = s1School('s2a', true);
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $registrar = staffIn($school, 'Registrar', 'reg-s2@s2a.test');
    [$family] = s1Family($school, 'Profile', '0520000001');
    $student = s1Child($school, $family, 'Layla', 'Profile');
    $application = s1Application($school, $student, $campus);

    return compact('school', 'year', 'campus', 'registrar', 'family', 'student', 'application');
}

function s2Post(array $fx, string $path, array $data)
{
    return test()->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])->post($path, $data);
}

it('updates identity and writes an audit row with before and after', function () {
    $fx = s2Fixture();
    $student = $fx['student'];

    s2Post($fx, "/sis/students/{$student->id}/profile", [
        'first_name' => 'Layla', 'last_name' => 'Profile', 'first_name_ar' => 'ليلى', 'last_name_ar' => 'ملف',
        'preferred_name' => 'Lolo', 'date_of_birth' => '2018-02-02', 'gender' => 'female', 'nationality' => 'Emirati',
        'id_type' => '', 'national_id' => '', 'legacy_ids' => "OLD-1\nOLD-2", 'previous_school' => 'Old School', 'custom' => [],
    ])->assertRedirect();

    inSchool($fx['school'], function () use ($student, $fx) {
        $fresh = Student::find($student->id);
        expect($fresh->first_name_ar)->toBe('ليلى')
            ->and($fresh->preferred_name)->toBe('Lolo')
            ->and($fresh->legacy_ids)->toBe(['OLD-1', 'OLD-2'])
            ->and($fresh->previous_school)->toBe('Old School');

        $log = AuditLog::where('action', 'student.identity')->where('subject_id', $student->id)->firstOrFail();
        expect($log->before['first_name_ar'] ?? null)->toBeNull()
            ->and($log->after['first_name_ar'])->toBe('ليلى')
            ->and($log->user_id)->toBe($fx['registrar']->id);
    });
});

it('validates a national ID against the school country and masks it in the audit', function () {
    $fx = s2Fixture();
    $student = $fx['student'];
    $base = ['first_name' => 'Layla', 'last_name' => 'Profile', 'date_of_birth' => '2018-02-02', 'legacy_ids' => '', 'custom' => []];

    s2Post($fx, "/sis/students/{$student->id}/profile", $base + ['id_type' => 'emirates_id', 'national_id' => '123'])
        ->assertSessionHasErrors('national_id');
    s2Post($fx, "/sis/students/{$student->id}/profile", $base + ['id_type' => 'iqama', 'national_id' => '784123456789012'])
        ->assertSessionHasErrors('id_type');

    s2Post($fx, "/sis/students/{$student->id}/profile", $base + ['id_type' => 'emirates_id', 'national_id' => '784-1234-5678901-2'])
        ->assertSessionHasNoErrors();

    inSchool($fx['school'], function () use ($student) {
        $fresh = Student::find($student->id);
        expect($fresh->id_type)->toBe('emirates_id')
            ->and($fresh->national_id)->toBe('784123456789012');
        $log = AuditLog::where('action', 'student.identity')->where('subject_id', $student->id)->latest('id')->firstOrFail();
        expect($log->after['national_id'])->toBe('…9012')
            ->and(json_encode($log->after))->not->toContain('784');
    });
});

it('keeps the stored ID number when the field is left empty', function () {
    $fx = s2Fixture();
    $student = $fx['student'];
    inSchool($fx['school'], fn () => $student->forceFill(['id_type' => 'emirates_id', 'national_id' => '784123456789012'])->save());

    s2Post($fx, "/sis/students/{$student->id}/profile", [
        'first_name' => 'Layla', 'last_name' => 'Profile', 'date_of_birth' => '2018-02-02', 'id_type' => 'emirates_id',
        'national_id' => '', 'legacy_ids' => '', 'custom' => [],
    ])->assertSessionHasNoErrors();

    inSchool($fx['school'], fn () => expect(Student::find($student->id)->national_id)->toBe('784123456789012'));
});

it('stores only school-defined custom fields and checks select options', function () {
    $fx = s2Fixture();
    $student = $fx['student'];
    inSchool($fx['school'], function () use ($fx) {
        $fx['school']->forceFill(['settings' => ['sis' => ['custom_fields' => [
            ['key' => 'bus_route', 'label_en' => 'Bus route', 'label_ar' => 'خط الحافلة', 'type' => 'select', 'options' => ['North', 'South']],
            ['key' => 'joined_on', 'label_en' => 'Joined', 'label_ar' => 'تاريخ الالتحاق', 'type' => 'date'],
            ['key' => 'Bad Key', 'label_en' => 'Skipped', 'type' => 'text'],
        ]]]])->save();
    });
    $fx['school'] = $fx['school']->fresh();

    s2Post($fx, "/sis/students/{$student->id}/profile", [
        'first_name' => 'Layla', 'last_name' => 'Profile', 'date_of_birth' => '2018-02-02', 'legacy_ids' => '',
        'custom' => ['bus_route' => 'West', 'joined_on' => '2026-08-30', 'sneaky' => 'x'],
    ])->assertSessionHasErrors('custom.bus_route');

    s2Post($fx, "/sis/students/{$student->id}/profile", [
        'first_name' => 'Layla', 'last_name' => 'Profile', 'date_of_birth' => '2018-02-02', 'legacy_ids' => '',
        'custom' => ['bus_route' => 'North', 'joined_on' => '2026-08-30', 'sneaky' => 'x'],
    ])->assertSessionHasNoErrors();

    inSchool($fx['school'], function () use ($student) {
        expect(Student::find($student->id)->custom)->toBe(['bus_route' => 'North', 'joined_on' => '2026-08-30']);
    });
});

it('stores a photo on the private disk and serves it only through a signed URL to someone who may see the student', function () {
    Storage::fake('local');
    $fx = s2Fixture();
    $student = $fx['student'];

    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/students/{$student->id}/photo", ['photo' => UploadedFile::fake()->image('face.jpg', 200, 200)])
        ->assertRedirect();

    $fresh = inSchool($fx['school'], fn () => Student::find($student->id));
    expect($fresh->photo_path)->toStartWith("sis/photos/{$fx['school']->id}/{$student->id}/");
    Storage::disk('local')->assertExists($fresh->photo_path);

    $signed = inSchool($fx['school'], fn () => StudentProfile::photoUrl(Student::find($student->id)));
    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])->get($signed)->assertOk();
    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])->get($signed)->assertOk();

    // Unsigned link is refused, and a link with another student's signature too.
    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->get("/sis/students/{$student->id}/photo")->assertForbidden();
    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->get(str_replace('/photo?', '/photo?x=1&', $signed).'0')->assertForbidden();

    // A teacher with no link to the student gets 404 even with a valid signature.
    $teacher = staffIn($fx['school'], 'Teacher', 'teach-s2@s2a.test');
    $this->actingAs($teacher)->withSession(['school_id' => $fx['school']->id])->get($signed)->assertNotFound();
});

it('lists only approved documents on the documents tab and uploads new ones as approved', function () {
    Storage::fake('local');
    $fx = s2Fixture();
    $student = $fx['student'];
    $type = inSchool($fx['school'], fn () => DocumentType::create(['name' => 'Birth certificate']));
    inSchool($fx['school'], function () use ($fx, $type) {
        Document::create(['application_id' => $fx['application']->id, 'document_type_id' => $type->id, 'file_name' => 'bc.pdf', 'storage_path' => 'x/bc.pdf', 'status' => 'Verified']);
        Document::create(['application_id' => $fx['application']->id, 'document_type_id' => $type->id, 'file_name' => 'old.pdf', 'storage_path' => 'x/old.pdf', 'status' => 'Pending']);
    });

    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->get("/sis/students/{$student->id}?tab=documents")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'documents')
            ->where('slotData.documents', fn ($docs) => count($docs) === 1 && $docs[0]['fileName'] === 'bc.pdf'));

    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/students/{$student->id}/documents", [
            'document_type_id' => $type->id, 'document' => UploadedFile::fake()->create('passport.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

    inSchool($fx['school'], function () use ($student) {
        $uploaded = Document::where('file_name', 'passport.pdf')->firstOrFail();
        expect($uploaded->status)->toBe('Verified')
            ->and($uploaded->reviewed_by)->not->toBeNull()
            ->and(StudentProfile::approvedDocuments(Student::find($student->id)))->toHaveCount(2);
    });
});

it('shows the audit tab only to people with sis_audit.view', function () {
    $fx = s2Fixture();
    $student = $fx['student'];
    $admin = staffIn($fx['school'], 'School administrator', 'admin-s2@s2a.test');

    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->get("/sis/students/{$student->id}?tab=audit")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'overview'));

    $this->actingAs($admin)->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/students/{$student->id}/profile", [
            'first_name' => 'Layla', 'last_name' => 'Renamed', 'date_of_birth' => '2018-02-02', 'legacy_ids' => '', 'custom' => [],
        ])->assertRedirect();

    $this->actingAs($admin)->withSession(['school_id' => $fx['school']->id])
        ->get("/sis/students/{$student->id}?tab=audit")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'audit')
            ->where('slotData.rows', fn ($rows) => count($rows) >= 1 && $rows[0]['action'] === 'student.identity'));
});

it('refuses a teacher the edit page of a student they cannot see', function () {
    $fx = s2Fixture();
    $teacher = staffIn($fx['school'], 'Teacher', 'teach2-s2@s2a.test');

    $this->actingAs($teacher)->withSession(['school_id' => $fx['school']->id])
        ->get("/sis/students/{$fx['student']->id}/edit")->assertForbidden();
});
