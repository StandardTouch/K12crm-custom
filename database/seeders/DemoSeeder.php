<?php

namespace Database\Seeders;

use App\Http\Controllers\FormController;
use App\Models\ApplicationForm;
use App\Models\Appointment;
use App\Models\Campus;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\EducationGroup;
use App\Models\FeeItem;
use App\Models\Grade;
use App\Models\Guardian;
use App\Models\IntegrationSetting;
use App\Models\KnowledgeEntry;
use App\Models\MarketingCampaign;
use App\Models\Application;
use App\Models\Family;
use App\Models\Inquiry;
use App\Models\School;
use App\Models\SeatCapacity;
use App\Models\Student;
use App\Models\User;
use App\Models\Workflow;
use App\Services\Inquiries;
use App\Services\Pipeline;
use App\Services\Sis\Sis;
use App\Services\Sis\SisDemo;
use App\Services\Sequences;
use App\Support\Access;
use App\Support\SisAccess;
use App\Support\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Faker\Factory as FakerFactory;
use Illuminate\Support\Str;

/**
 * Demo data: one fictional education group with three schools.
 * Every row carries is_demo = true. Names and numbers are obviously fake.
 * Run with: php artisan demo:reset
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'demo1234';

    /** Sections an admin can load into a school from Settings. Keys are stable; labels are English defaults. */
    public const SECTIONS = [
        'structure' => 'Campuses, grades and integrations',
        'staff' => 'Staff sign-in accounts for each role',
        'setup' => 'Workflows and knowledge base',
        'forms' => 'Application forms',
        'finance' => 'Fee items and document types',
        'admissions' => 'Families, inquiries and applications',
        'capacity' => 'Seat capacity',
        'calendar' => 'Calendar bookings and marketing',
    ];

    private const WORKFLOW_NAME = 'New inquiry: callback task and welcome WhatsApp';

    private const SCHOOLS = [
        [
            'name' => 'Al-Basma', 'slug' => 'al-basma', 'city' => 'Dubai', 'country' => 'AE',
            'currency' => 'AED', 'vat' => 500, 'theme' => 'standard', 'locale' => 'en', 'tz' => 'Asia/Dubai',
            'tagline' => 'Demo school, Dubai',
            'campuses' => ['Al Barsha', 'Mirdif'], 'logo' => '/brand/al-basma.png',
        ],
        [
            'name' => 'Tarbiyah al-Islamiyah', 'slug' => 'tarbiyah-al-islamiyah', 'city' => 'Riyadh', 'country' => 'SA',
            'currency' => 'SAR', 'vat' => 1500, 'theme' => 'ocean', 'locale' => 'ar', 'tz' => 'Asia/Riyadh',
            'tagline' => 'Demo school, Riyadh',
            'campuses' => ['North', 'Al Malqa'], 'logo' => '/brand/tarbiyah-al-islamiyah.png',
        ],
    ];

    private const STAFF = [
        'School administrator' => 'admin',
        'Principal' => 'principal',
        'Admissions manager' => 'admissions-manager',
        'Admissions officer' => 'officer',
        'Marketing manager' => 'marketing',
        'Finance officer' => 'finance',
        'Academic reviewer' => 'reviewer',
        'Support agent' => 'support',
    ];

    public function run(): void
    {
        $faker = FakerFactory::create('en_US');
        $faker->seed(20261216);

        // Permissions are global; roles are per school.
        foreach (Access::allPermissions() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $group = EducationGroup::create(['name' => 'Standard Touch demo group', 'is_demo' => true]);

        $schools = [];
        foreach (self::SCHOOLS as $def) {
            $school = School::create([
                'education_group_id' => $group->id,
                'name' => $def['name'], 'slug' => $def['slug'], 'city' => $def['city'], 'country' => $def['country'],
                'currency' => $def['currency'], 'vat_basis_points' => $def['vat'], 'timezone' => $def['tz'],
                'default_locale' => $def['locale'], 'theme' => $def['theme'], 'logo_path' => $def['logo'],
                'tagline' => $def['tagline'], 'is_demo' => true,
                'settings' => ['setup' => []],
            ]);
            $schools[] = $school;
            Tenant::set($school);
            app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);

            $this->seedSchoolStructure($school, $def);
            $users = $this->seedStaff($school, $faker);
            $this->seedWorkflowsAndKnowledge($school);
            $this->seedForms($school);
            $this->seedFinance($school);
            $this->seedFamiliesAndInquiries($school, $faker, $users);
            $this->seedDocumentTypes($school);
            $this->seedCapacity($school);
            $this->seedAppointmentsAndMarketing($school, $users);
            Tenant::clear();
        }

        // Group administrator: sees all three demo schools.
        $groupAdmin = User::create(['name' => 'Group Administrator', 'email' => 'group@demo.test', 'password' => Hash::make(self::PASSWORD), 'is_demo' => true]);
        foreach ($schools as $school) {
            $groupAdmin->schools()->attach($school->id);
            app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);
            $groupAdmin->assignRole(Role::where('name', 'Group administrator')->where('school_id', $school->id)->first());
        }
        DB::table('education_group_admins')->insertOrIgnore(['education_group_id' => $group->id, 'user_id' => $groupAdmin->id, 'created_at' => now(), 'updated_at' => now()]);
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        Tenant::clear();

        // StandardTouch super admin (the SaaS operator). The flag gives no school data access on its own.
        // Attached to the demo schools so the account can sign in and open the platform page.
        $super = User::create([
            'name' => 'Standard Touch Super Admin', 'email' => 'super@standardtouch.demo', 'password' => Hash::make(self::PASSWORD),
            'is_super_admin' => true, 'is_demo' => true,
        ]);
        foreach ($schools as $school) {
            $super->schools()->attach($school->id);
            Sis::enable($school, $super);
            SisDemo::load($school);
        }
    }

    private function seedSchoolStructure(School $school, array $def): void
    {
        $this->ensureRoles($school);
        $this->seedCampusesAndGrades($school, $def);
    }

    /** Roles are per school. Safe to call again: existing roles get their permissions refreshed. */
    private function ensureRoles(School $school): void
    {
        \App\Services\BuiltInRoles::sync($school);
    }

    private function seedCampusesAndGrades(School $school, array $def): void
    {
        foreach ($def['campuses'] as $name) {
            Campus::create(['name' => $name, 'address' => $school->city, 'is_demo' => true]);
        }

        $names = ['KG1', 'KG2'];
        for ($g = 1; $g <= 12; $g++) {
            $names[] = 'Grade '.$g;
        }
        foreach ($names as $i => $name) {
            $minAge = $i < 2 ? 3 + $i : 5 + ($i - 2);
            Grade::create(['name' => $name, 'sort_order' => $i + 1, 'min_age' => $minAge, 'max_age' => $minAge + 1]);
        }

        IntegrationSetting::insert(collect(\App\Http\Controllers\SettingsController::WIZARD_SERVICES)
            ->map(fn ($s) => ['school_id' => $school->id, 'service' => $s, 'driver' => 'fake', 'created_at' => now(), 'updated_at' => now()])->all());
    }

    /** Creates 8 staff per school, each with one-click login. Returns them keyed by role. */
    private function seedStaff(School $school, $faker): array
    {
        $out = [];
        if ($this->sectionLoaded($school, 'staff')) {
            $this->seedSisStaff($school);

            return $this->staffByRole($school);
        }
        foreach (self::STAFF as $roleName => $slug) {
            $user = User::create([
                'name' => $faker->firstName().' '.$faker->lastName(),
                'email' => $slug.'@'.$school->slug.'.demo',
                'password' => Hash::make(self::PASSWORD),
                'locale' => $school->default_locale,
                'title' => $roleName,
                'is_demo' => true,
            ]);
            $user->schools()->attach($school->id);
            $user->assignRole(Role::where('name', $roleName)->where('school_id', $school->id)->first());
            $out[$roleName][] = $user;
        }

        // A second officer so round-robin has someone to share work with.
        $officer2 = User::create([
            'name' => $faker->firstName().' '.$faker->lastName(), 'email' => 'officer-2@'.$school->slug.'.demo',
            'password' => Hash::make(self::PASSWORD), 'locale' => $school->default_locale, 'title' => 'Admissions officer', 'is_demo' => true,
        ]);
        $officer2->schools()->attach($school->id);
        $officer2->assignRole(Role::where('name', 'Admissions officer')->where('school_id', $school->id)->first());
        $out['Admissions officer'][] = $officer2;

        $this->seedSisStaff($school);

        return $out;
    }

    /** One demo sign-in per SIS role, with the same email pattern as the other roles. Safe to run again. */
    private function seedSisStaff(School $school): void
    {
        foreach (array_keys(SisAccess::ROLES) as $roleName) {
            $email = Str::slug($roleName).'@'.$school->slug.'.demo';
            if (User::where('email', $email)->exists()) {
                continue;
            }
            $user = User::create([
                'name' => $roleName.' (demo)', 'email' => $email, 'password' => Hash::make(self::PASSWORD),
                'locale' => $school->default_locale, 'title' => $roleName, 'is_demo' => true,
            ]);
            $user->schools()->attach($school->id);
            $user->assignRole(Role::where('name', $roleName)->where('school_id', $school->id)->first());
        }
    }

    private function seedWorkflowsAndKnowledge(School $school): void
    {
        Workflow::create([
            'name' => 'New inquiry: callback task and welcome WhatsApp', 'trigger' => 'inquiry.created', 'is_active' => true,
            'actions' => [
                ['type' => 'create_task', 'title' => 'Call the parent within 24 hours', 'due_hours' => 24],
                ['type' => 'send_whatsapp', 'subject_en' => 'Welcome', 'body_en' => 'Hello {parent}, thank you for your interest. Our team will call you soon.', 'subject_ar' => 'أهلًا بكم', 'body_ar' => 'مرحبًا {parent}، شكرًا لاهتمامكم. سيتصل بكم فريقنا قريبًا.'],
            ],
        ]);
        Workflow::create([
            'name' => 'Documents pending: remind the parent', 'trigger' => 'application.stage_changed', 'is_active' => true,
            'actions' => [['type' => 'send_whatsapp', 'subject_en' => 'Documents', 'body_en' => 'Hello {parent}, please upload the documents for {ref}.', 'subject_ar' => 'المستندات', 'body_ar' => 'مرحبًا {parent}، يرجى رفع مستندات الطلب {ref}.']],
        ]);
        Workflow::create([
            'name' => 'Document rejected: notify the parent', 'trigger' => 'document.rejected', 'is_active' => true,
            'actions' => [['type' => 'send_email', 'subject_en' => 'Please re-upload', 'body_en' => 'Hello {parent}, one of your documents needs a new upload.', 'subject_ar' => 'يرجى إعادة الرفع', 'body_ar' => 'مرحبًا {parent}، أحد مستنداتكم يحتاج إلى رفع جديد.']],
        ]);
        Workflow::create([
            'name' => 'Invoice paid: create enrolment task', 'trigger' => 'payment.received', 'is_active' => true,
            'actions' => [['type' => 'create_task', 'title' => 'Issue receipt and start registration', 'due_hours' => 4]],
        ]);

        $en = [
            ['fees', 'What are the fees?', 'The registration fee is shown on your offer letter. Our finance team can send a full fee schedule on request.'],
            ['seats', 'Do you have seats in Grade 3?', 'Seat availability changes through the year. Our admissions team will confirm the current position for the grade you need.'],
            ['admissions', 'How do I apply?', 'Send an inquiry through this page, book a school visit, then complete the application form in the parent portal.'],
            ['campuses', 'Which campuses do you have?', 'We have the campuses listed on our website. Tell us which one is closest and we will suggest a tour.'],
            ['documents', 'Which documents do I need?', 'You will need a birth certificate, a passport copy, your Emirates ID or Iqama, and the previous school report.'],
            ['general', 'What curriculum do you follow?', 'Each school follows its own curriculum. Ask the admissions team for the details that match your child.'],
        ];
        foreach ($en as [$topic, $q, $a]) {
            KnowledgeEntry::create(['language' => 'en', 'topic' => $topic, 'question' => $q, 'answer' => $a]);
        }
        KnowledgeEntry::create(['language' => 'ar', 'topic' => 'admissions', 'question' => 'كيف أقدم طلب التسجيل؟', 'answer' => 'أرسل استفساراً من هذه الصفحة، ثم احجز زيارة للمدرسة، ثم أكمل نموذج الطلب في بوابة ولي الأمر.']);
        KnowledgeEntry::create(['language' => 'ar', 'topic' => 'documents', 'question' => 'ما المستندات المطلوبة؟', 'answer' => 'ستحتاج إلى شهادة الميلاد، ونسخة من جواز السفر، والهوية الوطنية أو الإقامة، وتقرير المدرسة السابقة.']);
    }

    private function seedForms(School $school): void
    {
        foreach (array_keys(FormController::AUDIENCES) as $audience) {
            $form = ApplicationForm::create([
                'name' => FormController::AUDIENCES[$audience],
                'audience' => $audience,
                'status' => $audience === 'parent' ? 'published' : 'draft',
                'version' => $audience === 'parent' ? 1 : 1,
                'schema' => FormController::templateFor($audience),
                'is_demo' => true,
            ]);
            unset($form);
        }
    }

    private function seedFinance(School $school): void
    {
        $amount = $school->currency === 'AED' ? 150000 : 60000;
        FeeItem::create(['name' => 'Registration fee', 'amount_minor' => $amount, 'taxable' => true]);
        FeeItem::create(['name' => 'Application fee', 'amount_minor' => (int) ($amount / 6), 'taxable' => true]);
    }

    private function seedDocumentTypes(School $school): void
    {
        DocumentType::create(['name' => 'Birth certificate']);
        DocumentType::create(['name' => 'Passport copy', 'is_confidential' => true, 'requires_expiry' => true]);
        DocumentType::create(['name' => 'Emirates ID or Iqama', 'is_confidential' => true, 'requires_expiry' => true]);
        DocumentType::create(['name' => 'Previous school report']);
        DocumentType::create(['name' => 'Vaccination record']);
    }

    private function seedFamiliesAndInquiries(School $school, $faker, array $users): void
    {
        $campusIds = Campus::pluck('id')->all();
        $gradeIds = Grade::pluck('id')->all();
        $sources = ['website', 'whatsapp', 'google', 'meta', 'referral', 'walk-in', 'open day'];
        $stages = Application::STAGES;

        // Demo family: Al Harbi, used in the demo script.
        $families = [];
        for ($i = 0; $i < 22; $i++) {
            $surname = $i === 0 ? 'Al Harbi' : $faker->lastName();
            $father = $i === 0 ? 'Faisal Al Harbi' : $faker->firstName().' '.$surname;
            $phone = '05'.str_pad((string) (10000000 + $i * 137), 8, '0', STR_PAD_LEFT);
            $email = Str::slug($surname).$i.'@'.$school->slug.'.example.test';

            $family = Family::create(['name' => $father, 'primary_phone' => $phone, 'primary_email' => $email, 'preferred_language' => $i % 4 === 0 ? 'ar' : 'en', 'is_demo' => true]);
            Guardian::create([
                'family_id' => $family->id, 'name' => $father, 'relationship' => 'Father', 'phone' => $phone, 'email' => $email,
                'password' => Hash::make(self::PASSWORD), 'is_primary' => true, 'is_demo' => true,
            ]);
            $kids = $i % 5 === 0 ? 2 : 1;
            for ($k = 0; $k < $kids; $k++) {
                $dob = now()->subYears(rand(5, 11))->subDays(rand(0, 300));
                Student::create([
                    'family_id' => $family->id, 'first_name' => $i === 0 && $k === 0 ? 'Sara' : $faker->firstName(), 'last_name' => $surname,
                    'date_of_birth' => $dob, 'gender' => $k ? 'Male' : 'Female', 'nationality' => 'Demo',
                    'national_id' => '1000000000', 'passport_no' => 'X0000000', 'is_demo' => true,
                ]);
            }
            $families[] = ['family' => $family, 'student' => Student::where('family_id', $family->id)->first()];
        }

        $officers = $users['Admissions officer'] ?? [];

        // 70 inquiries spread over the last 6 months.
        for ($i = 0; $i < 70; $i++) {
            $f = $families[$i % count($families)];
            $result = Inquiries::create([
                'parent_name' => $f['family']->name,
                'child_name' => $f['student']->first_name.' '.$f['student']->last_name,
                'child_dob' => $i < 22 ? $f['student']->date_of_birth?->format('Y-m-d') : null,
                'phone' => $i < 22 ? $f['family']->primary_phone : '05'.str_pad((string) (50000000 + $i), 8, '0', STR_PAD_LEFT),
                'email' => $i < 22 ? $f['family']->primary_email : null,
                'campus_id' => $campusIds[$i % count($campusIds)],
                'grade_id' => $gradeIds[$i % count($gradeIds)],
                'language' => $f['family']->preferred_language,
                'message' => 'Interested in a place next year.',
            ], $sources[$i % count($sources)]);
            $inquiry = $result['inquiry'];
            $inquiry->update(['created_at' => now()->subDays(rand(0, 180)), 'status' => ['New', 'Contacted', 'Follow-up', 'Tour Booked'][$i % 4], 'is_demo' => true]);
            if ($i % 3 === 0) {
                $inquiry->update(['first_response_at' => now()]);
            }
        }

        // 24 applications across the stages. Each is tied to one student in the school.
        $students = Student::orderBy('id')->get();
        foreach (range(0, 23) as $i) {
            $student = $students[$i % $students->count()];
            $stage = $stages[$i % count($stages)];
            $ref = Sequences::next('APP');
            $app = Application::create([
                'ref_no' => $ref,
                'student_id' => $student->id,
                'family_id' => $student->family_id,
                'campus_id' => $campusIds[$i % count($campusIds)],
                'grade_id' => $gradeIds[$i % count($gradeIds)],
                'form_id' => ApplicationForm::where('audience', 'parent')->value('id'),
                'assignee_id' => $officers[$i % max(1, count($officers))]->id ?? null,
                'academic_year' => 2027,
                'stage' => 'Application Started',
                'answers' => ['student_first_name' => $student->first_name, 'student_last_name' => $student->last_name, 'date_of_birth' => $student->date_of_birth?->format('Y-m-d'), 'nationality' => 'Demo'],
                'submitted_at' => now()->subDays(20),
                'is_demo' => true,
            ]);
            // Walk the application through allowed stages up to the target stage.
            $this->walkTo($app, $stage);
        }

        // Documents for the demo family's application and a handful of others.
        foreach (Application::limit(8)->get() as $idx => $app) {
            foreach (DocumentType::all() as $type) {
                Document::create([
                    'application_id' => $app->id, 'document_type_id' => $type->id,
                    'file_name' => $type->name.'.pdf', 'status' => $idx % 3 === 0 && $type->id === 1 ? 'Rejected' : 'Pending',
                    'reason' => $idx % 3 === 0 && $type->id === 1 ? 'Scan is blurred. Please upload a clear copy.' : null,
                ]);
            }
        }
    }

    /** Moves an application through the allowed path to the target stage, writing history. */
    private function walkTo(Application $app, string $target): void
    {
        $path = [
            'Application Submitted', 'Under Review', 'Admission Approved', 'Offer Sent', 'Offer Accepted',
            'Payment Pending', 'Registration Pending', 'Enrolled',
        ];
        $order = array_merge(['Application Started'], $path);
        $targetIdx = array_search($target, $order, true);
        if ($targetIdx === false) {
            return;
        }
        foreach (array_slice($order, 1, $targetIdx) as $stage) {
            if ($app->canMoveTo($stage)) {
                Pipeline::move($app, $stage, null, 'Demo data', true);
            }
        }
        if ($target === 'Enrolled' || $target === 'Registration Pending') {
            $app->refresh();
        }
    }

    private function seedCapacity(School $school): void
    {
        $year = 2027;
        foreach (Campus::all() as $campus) {
            foreach (Grade::all() as $grade) {
                $max = $grade->sort_order <= 3 ? 3 : 24;
                SeatCapacity::create([
                    'campus_id' => $campus->id, 'grade_id' => $grade->id, 'academic_year' => $year,
                    'max_seats' => $max, 'enrolled' => $max === 3 ? 2 : 4,
                ]);
            }
        }
    }

    private function seedAppointmentsAndMarketing(School $school, array $users): void
    {
        $campus = Campus::orderBy('id')->first();
        $officer = $users['Admissions officer'][0] ?? null;
        foreach (range(1, 6) as $d) {
            $start = now()->addDays($d)->setTime(9 + ($d % 3), 0);
            Appointment::create([
                'type' => 'tour', 'campus_id' => $campus->id, 'title' => 'School tour',
                'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(45), 'capacity' => 6,
                'assignee_id' => $officer?->id,
            ]);
        }
        foreach (['Google search', 'Meta lead ads', 'School fair'] as $i => $name) {
            MarketingCampaign::create(['name' => $name, 'channel' => ['google', 'meta', 'events'][$i], 'spend_minor' => (5000 + $i * 2500) * 100]);
        }
    }

    /**
     * Loads the chosen sections into one existing school. Sections that are already there are skipped.
     * A section that needs another one (for example admissions needs structure and staff) brings it in first.
     *
     * @return array{loaded: string[], skipped: string[]}
     */
    public function loadSections(School $school, array $sections): array
    {
        if (! $school->isDemo()) {
            throw new \DomainException('Demo data can only be loaded into a demo school.');
        }
        $wanted = array_flip($sections);
        if (isset($wanted['admissions']) || isset($wanted['capacity']) || isset($wanted['calendar'])) {
            $wanted['structure'] = true;
        }
        if (isset($wanted['admissions']) || isset($wanted['calendar'])) {
            $wanted['staff'] = true;
        }
        $order = array_values(array_intersect(array_keys(self::SECTIONS), array_keys($wanted)));

        $faker = FakerFactory::create('en_US');
        $faker->seed(20261216);
        $def = collect(self::SCHOOLS)->firstWhere('slug', $school->slug) ?? ['campuses' => ['Main campus']];

        $report = ['loaded' => [], 'skipped' => []];
        $previous = Tenant::school();
        Tenant::set($school);
        app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);
        try {
            $this->ensureRoles($school);
            foreach ($order as $key) {
                if ($this->sectionLoaded($school, $key)) {
                    $report['skipped'][] = $key;

                    continue;
                }
                match ($key) {
                    'structure' => $this->seedCampusesAndGrades($school, $def),
                    'staff' => $this->seedStaff($school, $faker),
                    'setup' => $this->seedWorkflowsAndKnowledge($school),
                    'forms' => $this->seedForms($school),
                    'finance' => $this->seedFinance($school) ?? $this->seedDocumentTypes($school),
                    'admissions' => $this->seedFamiliesAndInquiries($school, $faker, $this->staffByRole($school)),
                    'capacity' => $this->seedCapacity($school),
                    'calendar' => $this->seedAppointmentsAndMarketing($school, $this->staffByRole($school)),
                };
                $report['loaded'][] = $key;
            }
        } finally {
            Tenant::set($previous);
            app(PermissionRegistrar::class)->setPermissionsTeamId($previous?->id);
        }

        return $report;
    }

    /** Whether the demo rows for a section already exist in a school. Read without the tenant scope. */
    public function sectionLoaded(School $school, string $key): bool
    {
        $inSchool = fn ($model) => $model::withoutGlobalScopes()->where('school_id', $school->id);

        return match ($key) {
            'structure' => $inSchool(Campus::class)->where('is_demo', true)->exists(),
            'staff' => User::where('is_demo', true)->where('email', 'like', '%@'.$school->slug.'.demo')->exists(),
            'setup' => $inSchool(Workflow::class)->where('name', self::WORKFLOW_NAME)->exists(),
            'forms' => $inSchool(ApplicationForm::class)->where('is_demo', true)->exists(),
            'finance' => $inSchool(FeeItem::class)->where('name', 'Registration fee')->exists(),
            'admissions' => $inSchool(Inquiry::class)->where('is_demo', true)->exists(),
            'capacity' => $inSchool(SeatCapacity::class)->exists(),
            'calendar' => $inSchool(Appointment::class)->exists(),
            default => false,
        };
    }

    /** Staff accounts of a school, grouped by role name, in the shape the seeding methods expect. */
    private function staffByRole(School $school): array
    {
        $rows = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.school_id', $school->id)
            ->where('model_has_roles.model_type', User::class)
            ->get(['model_has_roles.model_id', 'roles.name']);

        $users = User::whereIn('id', $rows->pluck('model_id'))->get()->keyBy('id');
        $out = [];
        foreach ($rows as $row) {
            if ($user = $users[$row->model_id] ?? null) {
                $out[$row->name][] = $user;
            }
        }

        return $out;
    }
}
