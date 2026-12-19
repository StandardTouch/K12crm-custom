<?php

use App\Services\Connectors\SisWebhook;
use App\Services\Connectors\ErpNext;
use Illuminate\Support\Facades\Http;

it('signs the SIS payload so the school can check it came from us', function () {
    $body = '{"student":"A"}';
    expect(SisWebhook::sign($body, 'sek'))->toBe('sha256='.hash_hmac('sha256', $body, 'sek'));
});

it('posts the SIS payload with its signature and reports a failure without throwing', function () {
    Http::fake(['sis.example.test/*' => Http::response(['ok' => true], 200)]);
    $res = SisWebhook::send('https://sis.example.test/enrol', 'sek', ['student' => 'A']);

    expect($res['ok'])->toBeTrue();
    Http::assertSent(fn ($r) => $r->hasHeader('X-Signature') && str_starts_with($r->header('X-Signature')[0], 'sha256='));
});

it('reports a SIS failure as an error code instead of throwing', function () {
    Http::fake(['sis.example.test/*' => Http::response('down', 503)]);

    expect(SisWebhook::send('https://sis.example.test/enrol', 'sek', [])['error'])->toBe('sis_503');
});

it('pushes a student to ERPNext with token auth and returns its name', function () {
    Http::fake(['erp.example.test/*' => Http::response(['data' => ['name' => 'EDU-STU-0001']], 200)]);
    $res = ErpNext::pushStudent('https://erp.example.test/', 'key1', 'sec1', ['first_name' => 'Sara', 'last_name' => 'Ali']);

    expect($res)->toMatchArray(['ok' => true, 'name' => 'EDU-STU-0001']);
    Http::assertSent(fn ($r) => $r->url() === 'https://erp.example.test/api/resource/Student' && $r->hasHeader('Authorization', 'token key1:sec1'));
});
