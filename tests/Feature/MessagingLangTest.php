<?php

function langPaths(array $tree, string $prefix = ''): array
{
    $out = [];
    foreach ($tree as $key => $value) {
        $out = array_merge($out, is_array($value) ? langPaths($value, $prefix.$key.'.') : [$prefix.$key]);
    }

    return $out;
}

it('namespaces the alerts file and keeps both languages in step', function () {
    $json = fn (string $p) => json_decode(file_get_contents(resource_path('js/lang/'.$p)), true);
    foreach (['en', 'ar'] as $lang) {
        $alerts = $json($lang.'/alerts.json');
        expect(array_keys($alerts))->toBe(['alerts'])->and(array_keys($alerts['alerts']))->toContain('bell', 'title', 'markAll', 'empty', 'open');
        expect(file_get_contents(resource_path('js/lang/'.$lang.'/messaging.json')))->not->toContain('{parent}');
    }
    expect(langPaths($json('en/messaging.json')))->toBe(langPaths($json('ar/messaging.json')))
        ->and(langPaths(require lang_path('en/messaging.php')))->toBe(langPaths(require lang_path('ar/messaging.php')));
});
