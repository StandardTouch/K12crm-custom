<?php

use App\Services\GoLive;
use App\Support\Tenant;

it('gives every open go-live check a link to the page that fixes it', function () {
    $school = makeSchool('golive-links');
    Tenant::set($school);
    $open = collect(GoLive::checks($school))->reject(fn ($c) => $c['done']);

    expect($open)->not->toBeEmpty()
        ->and($open->every(fn ($c) => str_starts_with($c['href'], '/') && filled($c['action'])))->toBeTrue();
    Tenant::clear();
});
