<?php

use App\Models\FailureEvent;
use App\Models\IntegrationSetting;
use App\Models\Message;
use App\Services\Messaging;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

it('marks messages Not configured in a real school with no provider', function () {
    Tenant::set(makeLiveSchool('nullreal'));
    IntegrationSetting::updateOrCreate(['service' => 'whatsapp'], ['driver' => 'fake']);

    foreach (['email' => 'a@example.test', 'whatsapp' => '+966500000001', 'sms' => '+966500000002'] as $channel => $to) {
        $message = Messaging::send($channel, null, $to, 'S', 'B');
        expect($message->status)->toBe('Not configured')->and($message->error)->toBe('not_configured');
    }
    expect(Messaging::send('email', null, null, 'S', 'B')->error)->toBe('no_address');
});

it('keeps the fake driver in demo schools', function () {
    Tenant::set(makeSchool('nulldemo'));

    expect(Messaging::send('email', null, 'a@example.test', 'S', 'B')->status)->toBe('Sent')
        ->and(Messaging::send('whatsapp', null, '+966500000001', 'S', 'B')->provider_message_id)->toStartWith('fake_');
});

it('relabels only messages that never left a real school', function () {
    $live = makeLiveSchool('backfill');
    $demo = makeSchool('backfilldemo');
    $mail = makeLiveSchool('backfillms');
    $row = fn ($school, $provider = null) => DB::table('messages')->insertGetId([
        'school_id' => $school->id, 'channel' => 'email', 'direction' => 'out', 'to_address' => 'a@example.test',
        'body' => 'B', 'status' => 'Sent', 'provider_message_id' => $provider, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('integration_settings')->insert(['school_id' => $mail->id, 'service' => 'email', 'driver' => 'microsoft', 'created_at' => now(), 'updated_at' => now()]);
    $never = $row($live);
    $fake = $row($mail, 'fake_abc');
    $real = $row($mail);
    $demoRow = $row($demo);
    $lookalike = $row($mail, 'fakeXabc');

    (require database_path('migrations/2026_12_23_100000_add_error_to_messages_and_mark_unsent.php'))->markUnsent();

    $status = fn ($id) => DB::table('messages')->where('id', $id)->value('status');
    expect([$status($never), $status($fake), $status($real), $status($demoRow), $status($lookalike)])
        ->toBe(['Not configured', 'Not configured', 'Sent', 'Sent', 'Sent']);
});
