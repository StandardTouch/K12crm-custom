<?php

use Illuminate\Http\UploadedFile;

afterEach(function () {
    foreach (glob(public_path('uploads/logos/*')) ?: [] as $file) {
        @unlink($file);
    }
});

it('stores an uploaded school logo under public uploads and shows it for the school', function () {
    $school = makeSchool('logo-school');
    $admin = staffIn($school, 'School administrator');

    $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->post('/settings/setup/profile', ['name' => $school->name, 'logo' => UploadedFile::fake()->image('logo.png', 120, 120)])
        ->assertSessionHasNoErrors();

    $school->refresh();
    expect($school->logo_path)->toStartWith('/uploads/logos/school-'.$school->id.'-');
    expect(public_path(ltrim($school->logo_path, '/')))->toBeFile();
});

it('replaces the previous uploaded logo and leaves seeded brand logos alone', function () {
    $school = makeSchool('logo-replace');
    $admin = staffIn($school, 'School administrator');

    $school->update(['logo_path' => '/brand/al-basma.png']);
    $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->post('/settings/setup/profile', ['name' => $school->name, 'logo' => UploadedFile::fake()->image('a.png')]);
    $first = $school->refresh()->logo_path;

    $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->post('/settings/setup/profile', ['name' => $school->name, 'logo' => UploadedFile::fake()->image('b.jpg')]);
    $second = $school->refresh()->logo_path;

    expect($second)->not->toBe($first);
    expect(public_path(ltrim($first, '/')))->not->toBeFile();
    expect(public_path(ltrim($second, '/')))->toBeFile();
});

it('rejects a logo that is not an image', function () {
    $school = makeSchool('logo-bad');
    $admin = staffIn($school, 'School administrator');
    $before = $school->logo_path;

    $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->post('/settings/setup/profile', ['name' => $school->name, 'logo' => UploadedFile::fake()->create('evil.php', 4)])
        ->assertSessionHasErrors('logo');

    expect($school->refresh()->logo_path)->toBe($before);
});
