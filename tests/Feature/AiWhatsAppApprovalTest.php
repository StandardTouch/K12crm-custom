<?php

use App\Models\Inquiry;
use App\Services\AiWhatsAppApprovals;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->school = makeSchool('wa-appr');
    $this->admin = staffIn($this->school, 'School administrator', 'admin@wa-appr.test');
    $this->finance = staffIn($this->school, 'Finance officer', 'fin@wa-appr.test');
    $this->session = ['school_id' => $this->school->id];
    Tenant::set($this->school);
    $this->instagram = inSchool(freshSchool(), fn () => Inquiry::create(['parent_name' => 'A', 'child_name' => 'B', 'ref_no' => 'INQ-IG', 'source' => 'Instagram', 'phone' => '+971500000010']));
    $this->website = inSchool(freshSchool(), fn () => Inquiry::create(['parent_name' => 'C', 'child_name' => 'D', 'ref_no' => 'INQ-WEB', 'source' => 'Website', 'phone' => '+971500000011']));
    Tenant::clear();
});

afterEach(fn () => Tenant::clear());

/** The school as the database has it now. Tests keep the object from setup, whose settings may be stale. */
function freshSchool()
{
    return \App\Models\School::find(test()->school->id);
}

function withApprovals(array $data, Closure $check, bool $newContacts = false)
{
    return inSchool(freshSchool(), function () use ($data, $check, $newContacts) {
        AiWhatsAppApprovals::write(['approvals' => [], 'new_contacts' => false]);
        AiWhatsAppApprovals::setNewContacts($newContacts);
        AiWhatsAppApprovals::approve($data, null);

        return $check();
    });
}

it('answers nobody until an approval covers them', function () {
    expect(inSchool(freshSchool(), fn () => AiWhatsAppApprovals::allows($this->instagram, true)))->toBeFalse();
});

it('approves the whole account in one step', function () {
    expect(withApprovals(['scope' => 'all'], fn () => AiWhatsAppApprovals::allows($this->website, true)))->toBeTrue();
});

it('approves only the chosen sources, such as social media', function () {
    $check = fn () => [AiWhatsAppApprovals::allows($this->instagram, true), AiWhatsAppApprovals::allows($this->website, true)];

    expect(withApprovals(['scope' => 'source', 'sources' => ['Instagram', 'tiktok']], $check))->toBe([true, false]);
});

it('approves leads created on or after a date', function () {
    Carbon::setTestNow(now());
    $since = now()->subDay()->toDateString();
    $later = now()->addDay()->toDateString();

    expect(withApprovals(['scope' => 'after', 'after' => $since], fn () => AiWhatsAppApprovals::allows($this->instagram, true)))->toBeTrue()
        ->and(withApprovals(['scope' => 'after', 'after' => $later], fn () => AiWhatsAppApprovals::allows($this->instagram, true)))->toBeFalse();
    Carbon::setTestNow();
});

it('approves individual leads one by one', function () {
    $check = fn () => [AiWhatsAppApprovals::allows($this->instagram, true), AiWhatsAppApprovals::allows($this->website, true)];

    expect(withApprovals(['scope' => 'lead', 'lead_ids' => [$this->website->id]], $check))->toBe([false, true]);
});

it('answers brand new contacts only when new contacts are switched on and an approval covers them', function () {
    expect(withApprovals(['scope' => 'all'], fn () => AiWhatsAppApprovals::allows($this->website, false)))->toBeFalse()
        ->and(withApprovals(['scope' => 'all'], fn () => AiWhatsAppApprovals::allows($this->website, false), true))->toBeTrue();
});

it('lets an admin approve and remove, and stops a finance officer', function () {
    $this->actingAs($this->finance)->withSession($this->session)
        ->post('/inbox/ai-approvals', ['scope' => 'all'])->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/inbox/ai-approvals', ['scope' => 'source', 'sources' => ['instagram'], 'new_contacts' => true])
        ->assertSessionHasNoErrors();

    $id = inSchool(freshSchool(), fn () => AiWhatsAppApprovals::rules()[0]['id']);
    expect(inSchool(freshSchool(), fn () => AiWhatsAppApprovals::newContactsAllowed()))->toBeTrue();

    $this->actingAs($this->admin)->withSession($this->session)->delete("/inbox/ai-approvals/{$id}")->assertSessionHasNoErrors();
    expect(inSchool(freshSchool(), fn () => AiWhatsAppApprovals::rules()))->toBe([]);
});

it('keeps approvals when the feature is switched on or off', function () {
    $this->actingAs($this->admin)->withSession($this->session)->post('/inbox/ai-approvals', ['scope' => 'all']);
    $this->actingAs($this->admin)->withSession($this->session)->post('/inbox/ai-replies', ['enabled' => true]);
    $this->actingAs($this->admin)->withSession($this->session)->post('/inbox/ai-replies', ['enabled' => false]);

    expect(inSchool(freshSchool(), fn () => AiWhatsAppApprovals::rules()))->toHaveCount(1);
});
