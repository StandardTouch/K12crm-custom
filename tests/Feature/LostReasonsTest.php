<?php

use App\Models\Inquiry;
use App\Services\Lookups;
use App\Support\Tenant;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
    $this->lead = inquiryIn($this->alpha);
});

it('lists the default lost reasons when the school has not edited them', function () {
    Tenant::set($this->alpha);
    $keys = collect(Lookups::options('lost_reason'))->pluck('key')->all();
    expect($keys)->toContain('fees', 'no_seats', 'other');
    Tenant::clear();
});

it('requires a reason from the list when a lead is marked lost', function () {
    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$this->lead->id}/status", ['status' => 'Lost'])
        ->assertSessionHasErrors('lost_reason');

    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$this->lead->id}/status", ['status' => 'Lost', 'lost_reason' => 'made-up'])
        ->assertSessionHasErrors('lost_reason');

    expect($this->lead->fresh()->status)->not->toBe('Lost');
});

it('stores the reason and logs it on the timeline', function () {
    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$this->lead->id}/status", ['status' => 'Lost', 'lost_reason' => 'fees'])
        ->assertRedirect();

    $fresh = $this->lead->fresh();
    expect($fresh->status)->toBe('Lost')->and($fresh->lost_reason)->toBe('fees');
    expect($fresh->activities()->latest('id')->first()->body)->toContain('Fees');
});

it('asks for a note when the reason is other', function () {
    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$this->lead->id}/status", ['status' => 'Lost', 'lost_reason' => 'other'])
        ->assertSessionHasErrors('lost_note');

    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$this->lead->id}/status", ['status' => 'Lost', 'lost_reason' => 'other', 'lost_note' => 'Moved abroad'])
        ->assertRedirect();

    expect($this->lead->fresh()->lost_note)->toBe('Moved abroad');
});

it('uses the school\'s own list once it has one, and keeps other schools on the defaults', function () {
    Tenant::set($this->alpha);
    \App\Models\LookupValue::create(['list' => 'lost_reason', 'key' => 'bus', 'label_en' => 'Bus route', 'label_ar' => 'خط الحافلة', 'sort_order' => 1, 'is_active' => true]);
    expect(collect(Lookups::options('lost_reason'))->pluck('key')->all())->toBe(['bus']);
    Tenant::clear();

    Tenant::set($this->bravo);
    expect(collect(Lookups::options('lost_reason'))->pluck('key')->all())->toContain('fees')->not->toContain('bus');
    Tenant::clear();
});

it('keeps lookup lists inside their school', function () {
    $bravoLead = inquiryIn($this->bravo);
    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$bravoLead->id}/status", ['status' => 'Lost', 'lost_reason' => 'fees'])
        ->assertNotFound();
    expect(Inquiry::withoutGlobalScopes()->find($bravoLead->id)->status)->not->toBe('Lost');
});
