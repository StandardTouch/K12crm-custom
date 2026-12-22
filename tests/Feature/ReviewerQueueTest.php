<?php

use App\Models\Review;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->school = makeSchool('queue-a');
    $this->manager = staffIn($this->school, 'Admissions manager');
    $this->reviewer = staffIn($this->school, 'Academic reviewer');
    $this->app1 = applicationIn($this->school, 'Under Review');
    $this->actingAs($this->manager)->withSession(['school_id' => $this->school->id]);
});

it('sets the due date, notifies once and lists only this school', function () {
    $body = ['reviewer_ids' => [$this->reviewer->id], 'due_on' => now()->addWeek()->toDateString()];
    $this->post("/applications/{$this->app1->id}/reviewers", $body)->assertSessionHasNoErrors();
    $this->post("/applications/{$this->app1->id}/reviewers", $body)->assertSessionHasNoErrors();
    expect(DB::table('notifications')->where('notifiable_id', $this->reviewer->id)->count())->toBe(1);

    $other = makeSchool('queue-b');
    $theirs = applicationIn($other, 'Under Review');
    inSchool($other, fn () => Review::create(['application_id' => $theirs->id, 'reviewer_id' => $this->reviewer->id, 'scores' => [], 'total' => 0]));

    $this->actingAs($this->reviewer)->withSession(['school_id' => $this->school->id]);
    $rows = $this->get('/reviews/mine')->viewData('page')['props']['reviews']['data'];
    expect($rows)->toHaveCount(1)->and($rows[0]['ref'])->toBe($this->app1->ref_no)->and($rows[0]['due'])->not->toBeNull();
});

it('rejects a user from another school and users without reviews.create', function () {
    $stranger = staffIn(makeSchool('queue-c'), 'Academic reviewer');
    $this->post("/applications/{$this->app1->id}/reviewers", ['reviewer_ids' => [$stranger->id]])->assertSessionHasErrors();
    $finance = staffIn($this->school, 'Finance officer');
    $this->actingAs($finance)->withSession(['school_id' => $this->school->id])->get('/reviews/mine')->assertForbidden();
});
