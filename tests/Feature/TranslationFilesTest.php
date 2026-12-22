<?php

use Illuminate\Support\Arr;

$json = fn (string $lang, string $file) => json_decode(file_get_contents(base_path("resources/js/lang/$lang/$file.json")), true);

it('namespaces integrations.json and escapes the Hermes {id} token', function () use ($json) {
    foreach (['en', 'ar'] as $lang) {
        expect($json($lang, 'integrations')['integrations'])->toHaveKey('intro');
        expect($json($lang, 'aiSales')['aiSales']['hermesRoute'])->toContain("{'{id}'}");
    }
});

it('keeps en and ar JSON keys the same', function (string $file) use ($json) {
    expect(array_keys(Arr::dot($json('ar', $file))))->toEqualCanonicalizing(array_keys(Arr::dot($json('en', $file))));
})->with(['settingsTabs', 'settingsPages', 'platform', 'integrations']);

// ops.json shares its namespaces with en.json and ar.json, so the merged result is what has to match.
it('keeps the merged settings namespace the same in en and ar', function () use ($json) {
    $merged = fn (string $lang) => array_keys(Arr::dot(array_replace_recursive(
        json_decode(file_get_contents(base_path("resources/js/lang/$lang.json")), true)['settings'] ?? [],
        $json($lang, 'ops')['settings'],
    )));

    expect($merged('ar'))->toEqualCanonicalizing($merged('en'));
});

it('keeps en and ar PHP keys the same', function (string $file) {
    expect(array_keys(Arr::dot(require lang_path("ar/$file.php"))))->toEqualCanonicalizing(array_keys(Arr::dot(require lang_path("en/$file.php"))));
})->with(['aiSales', 'integrations_hub', 'settings', 'platform']);
