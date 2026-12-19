<?php

use App\Models\Family;
use App\Models\MessageTemplate;
use App\Services\MessageTemplates;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('templates');
    $this->other = makeSchool('templates-other');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->reviewer = staffIn($this->school, 'Academic reviewer', 'rev@templates.test');
    $this->session = ['school_id' => $this->school->id];
    Tenant::set($this->school);
    MessageTemplates::ensureDefaults();
});

afterEach(fn () => Tenant::clear());

it('fills merge fields and uses English when the Arabic text is missing', function () {
    $message = MessageTemplates::render('payment.reminder.due', [
        'family.name' => 'Parent A', 'student.name' => 'Sara', 'invoice.number' => 'INV-26-000009',
        'invoice.balance' => 'AED 1,050.00', 'invoice.due_date' => '15 Dec 2026', 'school.name' => 'Al-Basma',
    ], ['en', 'ar']);

    expect($message['subject'])->toBe('Payment reminder INV-26-000009')
        ->and($message['body'])->toContain('AED 1,050.00 is due for Sara on 15 Dec 2026')
        ->and($message['body'])->toContain('مبلغ AED 1,050.00 مستحق عن Sara');

    // No template exists in this language, so the English text is used.
    $english = MessageTemplates::render('payment.reminder.due', ['invoice.number' => 'X'], ['fr']);
    expect($english['subject'])->toBe('Payment reminder X');
});

it('refuses a template with an unknown merge field and saves nothing', function () {
    $before = MessageTemplate::where('key', 'appointment.reminder')->where('language', 'en')->value('body');

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/templates/appointment.reminder', [
            'languages' => ['en' => ['subject' => 'Hi', 'body' => 'Hello {{student.nickname}}']],
        ])->assertSessionHasErrors('languages.en.body');

    expect(MessageTemplate::where('key', 'appointment.reminder')->where('language', 'en')->value('body'))->toBe($before);
});

it('saves a school\'s own wording and leaves other schools alone', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/templates/appointment.reminder', [
            'languages' => ['en' => ['subject' => 'See you soon', 'body' => 'Hello {{family.name}}, {{appointment.title}} is on {{appointment.when}}.']],
        ])->assertRedirect();

    expect(MessageTemplates::render('appointment.reminder', ['family.name' => 'P', 'appointment.title' => 'Visit', 'appointment.when' => 'Mon'])['body'])
        ->toBe('Hello P, Visit is on Mon.');

    Tenant::set($this->other);
    MessageTemplates::ensureDefaults();
    expect(MessageTemplates::render('appointment.reminder', ['student.name' => 'S'])['body'])->toContain('for S is on');
    Tenant::set($this->school);
});

it('needs settings.edit to change a template, and settings.view to see them', function () {
    $this->actingAs($this->reviewer)->withSession($this->session)
        ->post('/settings/templates/appointment.reminder', ['languages' => ['en' => ['body' => 'Hi']]])
        ->assertForbidden();

    $this->actingAs($this->reviewer)->withSession($this->session)
        ->get('/settings/templates')->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)
        ->get('/settings/templates')->assertOk();
});

it('sends WhatsApp only when every language of the template is approved', function () {
    $family = Family::create(['name' => 'Parent W', 'primary_phone' => '0501234567', 'primary_email' => 'w@example.test']);
    $family->preferred_channel = 'whatsapp';

    expect(MessageTemplates::channelFor('payment.reminder.due', 'whatsapp', $family))->toBe('sms');

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/templates/payment.reminder.due/whatsapp', ['language' => 'en', 'status' => 'Approved'])->assertRedirect();
    expect(MessageTemplates::channelFor('payment.reminder.due', 'whatsapp', $family))->toBe('sms');

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/templates/payment.reminder.due/whatsapp', ['language' => 'ar', 'status' => 'Approved'])->assertRedirect();
    expect(MessageTemplates::channelFor('payment.reminder.due', 'whatsapp', $family))->toBe('whatsapp');

    $noPhone = Family::create(['name' => 'Parent E', 'primary_email' => 'e@example.test']);
    MessageTemplate::where('key', 'payment.reminder.due')->update(['wa_status' => 'Rejected']);
    expect(MessageTemplates::channelFor('payment.reminder.due', 'whatsapp', $noPhone))->toBe('email');
});

it('rejects an unknown WhatsApp status', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/templates/appointment.reminder/whatsapp', ['language' => 'en', 'status' => 'Maybe'])
        ->assertSessionHasErrors('status');
});

it('finds unknown fields in both the subject and the body', function () {
    expect(MessageTemplates::unknownFields('Hi {{family.name}}', 'Bye {{nope}} {{student.zip}}'))
        ->toBe(['nope', 'student.zip']);
});
