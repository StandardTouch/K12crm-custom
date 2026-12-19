<?php

use App\Models\Inquiry;
use App\Models\KnowledgeEntry;
use App\Models\Message;
use App\Services\AiWhatsAppReplies;
use App\Support\Tenant;
use Carbon\Carbon;

beforeEach(function () {
    $this->school = makeSchool('ai-wa');
    $this->admin = staffIn($this->school, 'School administrator', 'admin@ai-wa.test');
    $this->finance = staffIn($this->school, 'Finance officer', 'fin@ai-wa.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    KnowledgeEntry::create(['question' => 'What are the school fees?', 'topic' => 'fees', 'answer' => 'Fees start at 25,000 a year. The fee office can send the full schedule.', 'language' => 'en']);
    $this->lead = Inquiry::create(['parent_name' => 'Rania', 'child_name' => 'Yusuf', 'ref_no' => 'INQ-AI', 'source' => 'Website', 'phone' => '+971500000003', 'language' => 'en']);
    $this->inbound = Message::create([
        'channel' => 'whatsapp', 'direction' => 'in', 'subject_type' => $this->lead->getMorphClass(), 'subject_id' => $this->lead->id,
        'to_address' => '+971500000003', 'body' => 'What are the school fees?', 'status' => 'Read',
    ]);
    Tenant::clear();
});

afterEach(function () {
    Carbon::setTestNow();
    Tenant::clear();
});

function switchAiReplies(bool $on): void
{
    Tenant::set(test()->school);
    // Turning replies on also approves them for the whole account, which is the usual admin choice.
    $approvals = $on ? [['id' => 'all1', 'scope' => 'all', 'after' => null, 'sources' => [], 'lead_ids' => [], 'approved_by' => null, 'approved_at' => now()->toIso8601String()]] : [];
    test()->school->update(['settings' => ['ai_whatsapp' => ['enabled' => $on, 'approvals' => $approvals]]]);
    Tenant::clear();
}

function atDubai(string $when): void
{
    Carbon::setTestNow(Carbon::parse($when, 'Asia/Dubai'));
}

it('stays off until an admin switches it on', function () {
    atDubai('2027-01-09 22:00'); // a Saturday evening: after hours
    Tenant::set($this->school);
    expect(AiWhatsAppReplies::maybeReply($this->inbound, $this->lead))->toBeNull()
        ->and(Message::where('ai_generated', true)->count())->toBe(0);
    Tenant::clear();
});

it('answers after hours from the knowledge base, labelled as AI', function () {
    switchAiReplies(true);
    atDubai('2027-01-09 22:00');
    Tenant::set($this->school);
    $reply = AiWhatsAppReplies::maybeReply($this->inbound, $this->lead);

    expect($reply)->not->toBeNull()
        ->and($reply->ai_generated)->toBeTrue()
        ->and($reply->direction)->toBe('out')
        ->and($reply->body)->toBe('Fees start at 25,000 a year. The fee office can send the full schedule.');
    Tenant::clear();
});

it('stays silent during school hours, when a person is there', function () {
    switchAiReplies(true);
    atDubai('2027-01-11 10:00'); // Monday morning
    Tenant::set($this->school);
    expect(AiWhatsAppReplies::maybeReply($this->inbound, $this->lead))->toBeNull();
    Tenant::clear();
});

it('hands a handover word to a person and sends nothing', function () {
    switchAiReplies(true);
    atDubai('2027-01-09 22:00');
    Tenant::set($this->school);
    $this->inbound->update(['body' => 'I want a refund for the deposit']);
    expect(AiWhatsAppReplies::maybeReply($this->inbound->fresh(), $this->lead))->toBeNull()
        ->and($this->lead->tasks()->count())->toBe(1);
    Tenant::clear();
});

it('passes to a person when the knowledge base has no answer', function () {
    switchAiReplies(true);
    atDubai('2027-01-09 22:00');
    Tenant::set($this->school);
    $this->inbound->update(['body' => 'Do you have a rocket science club?']);
    $reply = AiWhatsAppReplies::maybeReply($this->inbound->fresh(), $this->lead);

    expect($reply->body)->toContain('admissions team')
        ->and($this->lead->tasks()->count())->toBe(1);
    Tenant::clear();
});

it('caps AI replies to one number per day', function () {
    switchAiReplies(true);
    atDubai('2027-01-09 22:00');
    Tenant::set($this->school);
    for ($i = 0; $i < AiWhatsAppReplies::DAILY_CAP; $i++) {
        Message::create(['channel' => 'whatsapp', 'direction' => 'out', 'to_address' => '+971500000003', 'body' => 'earlier', 'status' => 'Sent', 'ai_generated' => true]);
    }
    expect(AiWhatsAppReplies::maybeReply($this->inbound, $this->lead))->toBeNull();
    Tenant::clear();
});

it('lets only admins switch the replies on', function () {
    $this->actingAs($this->finance)->withSession($this->session)
        ->post('/inbox/ai-replies', ['enabled' => true])->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/inbox/ai-replies', ['enabled' => true])->assertRedirect();

    Tenant::set($this->school->fresh());
    expect(AiWhatsAppReplies::enabled())->toBeTrue();
    Tenant::clear();
});
