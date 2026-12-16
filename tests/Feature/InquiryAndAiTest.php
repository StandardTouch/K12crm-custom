<?php

use App\Services\Ai;
use App\Services\Inquiries;
use App\Support\Tenant;
use App\Models\KnowledgeEntry;
use App\Models\Inquiry;

it('flags a duplicate when the same phone comes in again, and keeps one inquiry', function () {
    $school = makeSchool('alpha');
    Tenant::set($school);
    $first = Inquiries::create(['parent_name' => 'Dup Parent', 'child_name' => 'Dup Child', 'phone' => '0507000111'], 'website');
    $second = Inquiries::create(['parent_name' => 'Dup Parent', 'child_name' => 'Dup Child', 'phone' => '0507000111'], 'whatsapp');

    expect($second['duplicate'])->toBeTrue()->and($second['inquiry']->id)->toBe($first['inquiry']->id);
    expect(Inquiry::count())->toBe(1);
    Tenant::clear();
});

it('gives each school its own reference numbers', function () {
    $a = makeSchool('alpha');
    $b = makeSchool('bravo');
    $ia = inquiryIn($a);
    $ib = inquiryIn($b);

    expect($ia->ref_no)->toStartWith('INQ-')->and($ib->ref_no)->toStartWith('INQ-');
    expect($ia->ref_no)->toBe('INQ-26-000001')->and($ib->ref_no)->toBe('INQ-26-000001');
});

it('answers from the knowledge base in canned mode and hands over when unsure', function () {
    config(['services.anthropic.key' => null]);
    $school = makeSchool('alpha');
    Tenant::set($school);
    KnowledgeEntry::create(['language' => 'en', 'topic' => 'fees', 'question' => 'What are the fees?', 'answer' => 'The registration fee is on the offer letter.']);

    $known = Ai::answer('What are the fees?', 'en');
    expect($known['mode'])->toBe('canned')->and($known['handover'])->toBeFalse()->and($known['answer'])->toContain('registration fee');

    $unknown = Ai::answer('Do you have a helipad?', 'en');
    expect($unknown['handover'])->toBeTrue();
    Tenant::clear();
});
