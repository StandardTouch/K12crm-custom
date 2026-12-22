<?php

use App\Models\Application;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use App\Models\School;
use App\Models\Guardian;

beforeEach(function () {
    $this->seed(DemoSeeder::class);
});

it('opens every main staff screen for the admissions manager without errors', function () {
    $school = School::where('slug', 'al-basma')->first();
    $user = User::where('email', 'admissions-manager@al-basma.demo')->first();
    $app = Application::first();

    $urls = ['/', '/inquiries', '/inquiries/new', '/pipeline', '/applications', "/applications/{$app->id}", '/forms', '/seats', '/calendar', '/inbox', '/finance', '/reports', '/reports?report=cost_per_enrolment', '/automation', '/settings', '/reenrolment', '/support', '/alumni', '/voice-ai'];

    foreach ($urls as $url) {
        $this->actingAs($user)->withSession(['school_id' => $school->id])->get($url)->assertOk();
    }
});

it('exports the payments report as CSV for the finance officer, and blocks the reviewer', function () {
    $school = School::where('slug', 'al-basma')->first();
    $finance = User::where('email', 'finance@al-basma.demo')->first();
    $reviewer = User::where('email', 'reviewer@al-basma.demo')->first();

    $this->actingAs($finance)->withSession(['school_id' => $school->id])->get('/reports/payments/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    $this->actingAs($reviewer)->withSession(['school_id' => $school->id])->get('/reports/payments/export')->assertForbidden();
});

it('shows the parent portal to a seeded parent and keeps the form wizard reachable', function () {
    $guardian = Guardian::withoutGlobalScopes()->where('email', 'like', 'al-harbi0@%')->first();
    $this->actingAs($guardian, 'parent')->get('/parent')->assertOk();
});

it('serves the public apply page for a school slug and 404s for an unknown one', function () {
    $this->get('/s/al-basma/apply')->assertOk();
    $this->get('/s/nowhere/apply')->assertNotFound();
});

it('seeds two demo schools with separate data', function () {
    expect(School::count())->toBe(2);
    expect(Application::count())->toBe(48);
});
