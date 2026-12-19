<?php

use App\Models\Application;

it('has an Arabic and an English label for every stage, status and source the app stores', function () {
    $ar = json_decode(file_get_contents(resource_path('js/lang/ar/data.json')), true)['data'];
    $en = json_decode(file_get_contents(resource_path('js/lang/en/data.json')), true)['data'];

    $wanted = [
        'stages' => Application::STAGES,
        'statuses' => ['New', 'Contacted', 'Follow-up', 'Tour Booked', 'Application Started', 'Waitlisted', 'Lost', 'Enrolled'],
        'sources' => ['website', 'whatsapp', 'google', 'meta', 'referral', 'walk-in', 'open day', 'call'],
    ];

    foreach ($wanted as $group => $values) {
        foreach ($values as $value) {
            expect(array_key_exists($value, $ar[$group]))->toBeTrue("Arabic label missing: {$group}.{$value}");
            expect(array_key_exists($value, $en[$group]))->toBeTrue("English label missing: {$group}.{$value}");
        }
    }
});
