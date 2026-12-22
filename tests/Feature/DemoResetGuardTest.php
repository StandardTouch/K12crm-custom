<?php

it('refuses demo:reset when a live school sits in a demo group', function () {
    $school = makeSchool('dr');
    $school->update(['is_demo' => false]);

    $this->artisan('demo:reset', ['--force' => true])->assertFailed();
    expect($school->fresh())->not->toBeNull();
});
