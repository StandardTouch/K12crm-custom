<?php

use App\Models\Inquiry;
use App\Models\InquiryStatusHistory;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
    $this->lead = inquiryIn($this->alpha);
});

it('moves a card on the board and writes one history row with the officer', function () {
    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$this->lead->id}/stage", ['stage' => 'School Visit Booked'])
        ->assertRedirect();

    expect($this->lead->fresh()->status)->toBe('Tour Booked');
    $row = InquiryStatusHistory::withoutGlobalScopes()->where('inquiry_id', $this->lead->id)->sole();
    expect($row->user_id)->toBe($this->officer->id)->and($row->from_status)->toBe('New')->and($row->to_status)->toBe('Tour Booked');
});

it('refuses a board move to Enrolled when the lead has no application', function () {
    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$this->lead->id}/stage", ['stage' => 'Enrolled'])
        ->assertSessionHasErrors('status');

    expect($this->lead->fresh()->status)->toBe('New');
    expect(InquiryStatusHistory::withoutGlobalScopes()->where('inquiry_id', $this->lead->id)->count())->toBe(0);
});

it('refuses a board move to Rejected without a reason from the list', function () {
    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$this->lead->id}/stage", ['stage' => 'Rejected'])
        ->assertSessionHasErrors('lost_reason');

    expect($this->lead->fresh()->status)->toBe('New');
});

it('refuses a status that is not on the fixed list', function () {
    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$this->lead->id}/status", ['status' => 'Banana'])
        ->assertSessionHasErrors('status');

    expect($this->lead->fresh()->status)->toBe('New');
});

it('records the lost reason in the history', function () {
    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$this->lead->id}/status", ['status' => 'Lost', 'lost_reason' => 'fees'])
        ->assertRedirect();

    $row = InquiryStatusHistory::withoutGlobalScopes()->where('inquiry_id', $this->lead->id)->sole();
    expect($row->to_status)->toBe('Lost')->and($row->reason)->toContain('Fees');
});

it('moves a new lead to Contacted with a history row on the first logged call', function () {
    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$this->lead->id}/activity", ['type' => 'call', 'body' => 'Spoke to the parent.'])
        ->assertRedirect();

    expect($this->lead->fresh()->status)->toBe('Contacted');
    $row = InquiryStatusHistory::withoutGlobalScopes()->where('inquiry_id', $this->lead->id)->sole();
    expect($row->from_status)->toBe('New')->and($row->to_status)->toBe('Contacted')->and($row->user_id)->toBe($this->officer->id);
});

it('stops a user without inquiries.edit from moving cards', function () {
    $finance = staffIn($this->alpha, 'Finance officer');
    $this->actingAs($finance)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$this->lead->id}/stage", ['stage' => 'School Visit Booked'])
        ->assertForbidden();
});

it('returns 404 to another school for status and stage changes', function () {
    $bravoOfficer = staffIn($this->bravo, 'Admissions officer');
    $this->actingAs($bravoOfficer)->withSession(['school_id' => $this->bravo->id])
        ->post("/inquiries/{$this->lead->id}/stage", ['stage' => 'School Visit Booked'])
        ->assertNotFound();
    $this->actingAs($bravoOfficer)->withSession(['school_id' => $this->bravo->id])
        ->post("/inquiries/{$this->lead->id}/status", ['status' => 'Contacted'])
        ->assertNotFound();
    expect(Inquiry::withoutGlobalScopes()->find($this->lead->id)->status)->toBe('New');
});

it('lists the status history on the inquiry page', function () {
    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->post("/inquiries/{$this->lead->id}/status", ['status' => 'Contacted']);

    $this->actingAs($this->officer)->withSession(['school_id' => $this->alpha->id])
        ->get("/inquiries/{$this->lead->id}")
        ->assertInertia(fn ($page) => $page->has('histories', 1));
});
