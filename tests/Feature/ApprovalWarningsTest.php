<?php

use App\Models\ApplicationStatusHistory;

it('needs an acknowledgement to approve with open items and records them', function () {
    $school = makeSchool('warn');
    $principal = staffIn($school, 'Principal');
    $app = applicationIn($school, 'Under Review');
    $this->actingAs($principal)->withSession(['school_id' => $school->id]);

    $this->post("/applications/{$app->id}/decision", ['decision' => 'approve'])->assertSessionHasErrors('decision');
    inSchool($school, fn () => expect($app->fresh()->stage)->toBe('Under Review'));

    $this->post("/applications/{$app->id}/decision", ['decision' => 'approve', 'acknowledge_warnings' => true])->assertSessionHasNoErrors();
    inSchool($school, fn () => expect($app->fresh()->stage)->toBe('Admission Approved')
        ->and(ApplicationStatusHistory::first()->reason)->toContain('no_reviews'));
    expect($this->get("/applications/{$app->id}")->viewData('page')['props']['transitions'])->not->toContain('Admission Approved');
});
