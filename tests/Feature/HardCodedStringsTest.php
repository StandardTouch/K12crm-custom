<?php

/** Screens made bilingual. Add new ones here; extend $allow only for brand names and codes. */
it('has no hard-coded English text on the bilingual screens', function () {
    $screens = [
        'Admissions/ApplicationShow', 'Admissions/Applications', 'Admissions/ExpiryBoard', 'Admissions/Rubrics', 'AiSales/Accuracy',
        'Alumni/Event', 'Alumni/Events', 'Automation/Index', 'Calendar/Connections', 'Forms/Builder', 'Forms/Index', 'Inbox/Index',
        'Inquiries/Import', 'Marketing/Events', 'Marketing/Index', 'Parent/Dashboard', 'Public/AlumniRsvp', 'Public/Inquiry',
        'Public/Reference', 'Questionnaires/Fill', 'Questionnaires/Index', 'Reports/Attribution', 'Reports/Builder',
        'Reports/Schedules', 'Seats/Forecast', 'Seats/Sections', 'Support/Index', 'Support/Show', 'VoiceAgent/Index',
    ];
    // Names of products, formats, field names and codes, which are the same in both languages.
    $allow = '/\b(WhatsApp|SMS|Email|KHDA|ADEK|CSV|XLSX|PDF|ID|Google|Microsoft|Vapi|x-vapi-secret)\b|\(book_tour:[^)]*\)|&[a-z]+;/';
    $found = [];
    foreach ($screens as $screen) {
        $source = file_get_contents(resource_path("js/Pages/{$screen}.vue"));
        $start = strpos($source, '<template>');
        $template = substr($source, $start + 10, strrpos($source, '</template>') - $start - 10);
        $template = preg_replace(['/<!--.*?-->/s', '/\{\{.*?\}\}/s', '/\s(?:[:@#]|v-)[\w.:\[\]-]+="[^"]*"/'], '', $template);
        preg_match_all('/>([^<>]+?)</', $template, $text);
        preg_match_all('/\s(?:placeholder|title|aria-label)="([^"]*)"/', $template, $attributes);
        foreach (array_merge($text[1], $attributes[1]) as $value) {
            $value = trim(preg_replace($allow, '', $value));
            // A list of source keys typed by the user is not prose.
            if (preg_match('/[A-Za-z]{2,}/', $value) && ! str_starts_with($value, 'instagram,')) {
                $found[] = "{$screen}: {$value}";
            }
        }
    }
    expect(implode("\n", $found))->toBe('');
});
