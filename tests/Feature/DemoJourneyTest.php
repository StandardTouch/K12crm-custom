<?php

use App\Models\Application;
use App\Models\ApplicationStatusHistory;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Offer;
use App\Models\School;
use App\Models\SisSyncLog;
use App\Models\User;
use Database\Seeders\DemoSeeder;

beforeEach(function () {
    $this->seed(DemoSeeder::class);
});

it('runs the new-admission journey from review to enrolment with the right people at each step', function () {
    $school = School::where('slug', 'al-basma')->first();
    $manager = User::where('email', 'admissions-manager@al-basma.demo')->first();
    $principal = User::where('email', 'principal@al-basma.demo')->first();
    $app = Application::where('stage', 'Under Review')->whereHas('family.guardians')->first();
    expect($app)->not->toBeNull();
    $guardian = Guardian::withoutGlobalScopes()->where('family_id', $app->family_id)->first();
    $scope = ['school_id' => $school->id];

    // Principal approves the admission.
    $this->actingAs($principal)->withSession($scope)
        ->post("/applications/{$app->id}/decision", ['decision' => 'approve'])->assertRedirect();
    expect($app->fresh()->stage)->toBe('Admission Approved');

    // Manager drafts the offer, principal approves it, manager sends it.
    $this->actingAs($manager)->withSession($scope)->post("/applications/{$app->id}/offer")->assertRedirect();
    $offer = Offer::where('application_id', $app->id)->firstOrFail();
    expect($offer->status)->toBe('Pending approval');

    // Sending before principal approval is refused.
    $this->actingAs($manager)->withSession($scope)->post("/offers/{$offer->id}/send")->assertSessionHasErrors('offer');
    expect($app->fresh()->stage)->toBe('Admission Approved');
    $this->actingAs($principal)->withSession($scope)->post("/offers/{$offer->id}/approve")->assertRedirect();
    $this->actingAs($manager)->withSession($scope)->post("/offers/{$offer->id}/send")->assertRedirect();
    expect($app->fresh()->stage)->toBe('Offer Sent');

    // Parent accepts on the portal. An invoice is raised.
    $this->actingAs($guardian, 'parent')->post("/parent/offers/{$offer->id}/respond", ['decision' => 'accept'])->assertRedirect();
    expect($app->fresh()->stage)->toBe('Payment Pending');
    $invoice = Invoice::where('application_id', $app->id)->firstOrFail();

    // Parent pays through the fake checkout. A second callback with the same reference adds nothing.
    $res = $this->actingAs($guardian, 'parent')->get("/parent/invoices/{$invoice->id}/pay")->assertOk();
    $attempt = $res->viewData('page')['props']['attempt'];
    $this->actingAs($guardian, 'parent')->post("/parent/invoices/{$invoice->id}/pay", ['result' => 'success', 'attempt' => $attempt])->assertRedirect();
    $this->actingAs($guardian, 'parent')->post("/parent/invoices/{$invoice->id}/pay", ['result' => 'success', 'attempt' => $attempt])->assertRedirect();
    expect($invoice->fresh()->status)->toBe('Paid');
    expect(\App\Models\Payment::where('reference', $attempt)->count())->toBe(1);

    // Staff move to registration, then the principal marks the student enrolled and the SIS log is written.
    $this->actingAs($manager)->withSession($scope)->post("/applications/{$app->id}/stage", ['stage' => 'Registration Pending'])->assertRedirect();
    $this->actingAs($principal)->withSession($scope)->post("/applications/{$app->id}/enrol", ['checklist_confirmed' => true])->assertRedirect();

    expect($app->fresh()->stage)->toBe('Enrolled');
    expect(SisSyncLog::where('application_id', $app->id)->where('status', 'Success')->count())->toBe(1);
    expect(ApplicationStatusHistory::where('application_id', $app->id)->count())->toBeGreaterThanOrEqual(6);
});

it('lets the public web form create an inquiry that is assigned and acknowledged', function () {
    $response = $this->post('/s/al-basma/apply', [
        'parent_name' => 'Journey Parent', 'child_name' => 'Journey Child', 'phone' => '0501112233',
        'email' => 'journey@example.test', 'language' => 'en', 'consent' => '1',
    ]);
    $response->assertRedirect();

    $inquiry = \App\Models\Inquiry::withoutGlobalScopes()->where('parent_name', 'Journey Parent')->first();
    expect($inquiry)->not->toBeNull();
    expect($inquiry->assignee_id)->not->toBeNull();
    expect(\App\Models\Message::withoutGlobalScopes()->where('subject', 'We received your inquiry')->where('subject_id', $inquiry->id)->exists())->toBeTrue();
});
