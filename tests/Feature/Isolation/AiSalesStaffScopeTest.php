<?php

use App\Models\User;

beforeEach(function () {
    $this->a = makeSchool('ai-sales-a');
    $this->b = makeSchool('ai-sales-b');
    $this->manager = staffIn($this->a, 'Admissions manager', 'manager@ai-sales-a.test');
    $this->manager->update(['name' => 'Alpha Manager']);

    $bravo = staffIn($this->b, 'Admissions officer', 'officer@ai-sales-b.test');
    $bravo->update(['name' => 'Bravo Staff']);

    $root = User::create(['name' => 'Root', 'email' => 'root@ai-sales.test', 'password' => bcrypt('secret'), 'is_super_admin' => true]);
    $root->schools()->attach($this->a->id);

    $this->session = ['school_id' => $this->a->id];
});

it('GET /leads staff prop has only this school\'s staff', function () {
    $response = $this->actingAs($this->manager)->withSession($this->session)->get('/leads');

    $response->assertOk();
    $names = collect($response->viewData('page')['props']['staff'])->pluck('name')->all();

    expect($names)->toContain('Alpha Manager')
        ->and($names)->not->toContain('Bravo Staff', 'Root');
});
