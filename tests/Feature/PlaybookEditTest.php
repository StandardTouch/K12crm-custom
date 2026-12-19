<?php

use App\Models\Playbook;
use App\Support\Tenant;

it('edits a playbook and sends it back to draft for approval', function () {
    $school = makeSchool('pb-edit');
    $admin = staffIn($school, 'School administrator');
    Tenant::set($school);
    $pb = Playbook::create(['stage' => 'qualification', 'title_en' => 'Old', 'body_en' => 'Old body', 'status' => 'approved']);

    $this->actingAs($admin, 'web')->put('/playbooks/'.$pb->id, [
        'stage' => 'pre_tour', 'title_en' => 'New title', 'body_en' => 'New body', 'title_ar' => 'عنوان', 'body_ar' => 'نص',
    ])->assertRedirect();

    $pb->refresh();
    expect($pb->title_en)->toBe('New title')->and($pb->stage)->toBe('pre_tour')->and($pb->status)->toBe('draft')->and($pb->approved_by)->toBeNull();
});

it('does not let a playbook from another school be edited', function () {
    $home = makeSchool('pb-home');
    $other = makeSchool('pb-other');
    $admin = staffIn($home, 'School administrator');
    Tenant::set($other);
    $pb = Playbook::create(['stage' => 'qualification', 'title_en' => 'Theirs', 'body_en' => 'x']);

    $this->actingAs($admin, 'web')->put('/s/pb-home/playbooks/'.$pb->id, ['stage' => 'pre_tour', 'title_en' => 'Hacked', 'body_en' => 'x'])->assertNotFound();
    expect($pb->fresh()->title_en)->toBe('Theirs');
});
