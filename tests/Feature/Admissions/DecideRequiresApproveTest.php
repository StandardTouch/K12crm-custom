<?php

use App\Models\Application;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
    $this->principal = staffIn($this->alpha, 'Principal');
    $this->application = applicationIn($this->alpha, 'Under Review');
});

it('refuses an officer a decision without the approve permission', function () {
    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/applications/{$this->application->id}/decision", ['decision' => 'approve'])
        ->assertForbidden();

    expect($this->application->fresh()->stage)->toBe('Under Review');
});

it('hides the decision moves from an officer on the application page', function () {
    $response = $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->get("/applications/{$this->application->id}");

    $props = $response->viewData('page')['props'];
    expect($props['canApprove'])->toBeFalse();
    expect($props['transitions'])->not->toContain('Admission Approved')->not->toContain('Rejected')->not->toContain('Waitlisted');
});

it('shows the decision error when a refused decision is sent', function () {
    $app = applicationIn($this->alpha, 'Application Started');

    $this->actingAs($this->principal)->withSession(['school_id' => $this->alpha->id])
        ->post("/applications/{$app->id}/decision", ['decision' => 'approve'])
        ->assertSessionHasErrors('decision');

    expect($app->fresh()->stage)->toBe('Application Started');
});

it('lets a principal approve from Under Review', function () {
    $this->actingAs($this->principal)->withSession(['school_id' => $this->alpha->id])
        ->post("/applications/{$this->application->id}/decision", ['decision' => 'approve', 'acknowledge_warnings' => true])
        ->assertRedirect();

    expect($this->application->fresh()->stage)->toBe('Admission Approved');
});

it('returns 404 to a principal of another school', function () {
    $bravoPrincipal = staffIn($this->bravo, 'Principal');
    $this->actingAs($bravoPrincipal)->withSession(['school_id' => $this->bravo->id])
        ->post("/applications/{$this->application->id}/decision", ['decision' => 'approve'])
        ->assertNotFound();
});
