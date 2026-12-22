<?php

use Illuminate\Support\Arr;

function jsLang(string $locale): array
{
    $all = json_decode(file_get_contents(resource_path("js/lang/{$locale}.json")), true);
    foreach (glob(resource_path("js/lang/{$locale}/*.json")) as $file) {
        $all = array_replace_recursive($all, json_decode(file_get_contents($file), true));
    }

    return Arr::dot($all);
}

/** @return list<string> the placeholder names in a string */
function placeholders(mixed $text, string $pattern): array
{
    preg_match_all($pattern, is_string($text) ? $text : '', $m);
    $found = array_values(array_unique($m[1]));
    sort($found);

    return $found;
}

it('has the same keys in the en and ar JS lang files', function () {
    [$en, $ar] = [jsLang('en'), jsLang('ar')];
    expect(implode(', ', array_keys(array_diff_key($en, $ar))))->toBe('')
        ->and(implode(', ', array_keys(array_diff_key($ar, $en))))->toBe('');
});

it('has an ar PHP lang file with the same keys for every en file', function () {
    foreach (glob(lang_path('en/*.php')) as $file) {
        $twin = lang_path('ar/'.basename($file));
        expect(file_exists($twin))->toBeTrue('missing '.basename($file));
        $en = array_keys(Arr::dot(require $file));
        $ar = array_keys(Arr::dot(require $twin));
        expect(basename($file).': '.implode(', ', array_diff($en, $ar)))->toBe(basename($file).': ')
            ->and(basename($file).': '.implode(', ', array_diff($ar, $en)))->toBe(basename($file).': ');
    }
});

it('keeps the same placeholders in en and ar', function () {
    $bad = [];
    [$en, $ar] = [jsLang('en'), jsLang('ar')];
    foreach (array_intersect_key($en, $ar) as $key => $value) {
        if (placeholders($value, '/\{(\w+)\}/') !== placeholders($ar[$key], '/\{(\w+)\}/')) {
            $bad[] = $key;
        }
    }
    foreach (glob(lang_path('en/*.php')) as $file) {
        $other = Arr::dot(require lang_path('ar/'.basename($file)));
        foreach (Arr::dot(require $file) as $key => $value) {
            // Laravel's validation messages may word a rule without one of the optional parts.
            if (basename($file) !== 'validation.php' && isset($other[$key])
                && placeholders($value, '/(?<![\w\/]):([a-z_]+)/') !== placeholders($other[$key], '/(?<![\w\/]):([a-z_]+)/')) {
                $bad[] = basename($file).':'.$key;
            }
        }
    }
    expect(implode(', ', $bad))->toBe('');
});
