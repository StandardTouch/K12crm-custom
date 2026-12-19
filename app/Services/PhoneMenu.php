<?php

namespace App\Services;

use App\Models\IntegrationSetting;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The phone menu (IVR): greeting per language, numbered options, working hours and the after-hours route.
 * Saved as its own setting, so changing the telephony connection does not wipe it. It can be copied
 * as a plain config sheet for the phone system. Pushing it to ZIWO is not built yet.
 */
class PhoneMenu
{
    public const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    public const AFTER_HOURS = ['voicemail', 'ai_voice', 'number'];

    public static function current(): array
    {
        $saved = IntegrationSetting::where('service', 'phone_menu')->first()?->config;

        return $saved ? array_replace(self::defaults(), $saved) : self::defaults();
    }

    public static function defaults(): array
    {
        return [
            'languages' => ['en'],
            'greeting' => ['en' => 'Thank you for calling. Please choose an option.', 'ar' => ''],
            'options' => [],
            'hours' => ['start' => '08:00', 'end' => '16:00', 'days' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri']],
            'after_hours' => ['route' => 'voicemail', 'number' => null],
        ];
    }

    /** Checks the input and returns a clean menu, or throws a validation error. */
    public static function sanitise(array $input): array
    {
        $errors = [];
        $languages = array_values(array_intersect(['en', 'ar'], (array) ($input['languages'] ?? [])));
        if (! in_array('en', $languages, true)) {
            $languages = array_values(array_unique(array_merge(['en'], $languages)));
        }

        $greeting = [];
        foreach (['en', 'ar'] as $lang) {
            $greeting[$lang] = trim((string) ($input['greeting'][$lang] ?? ''));
        }
        if ($greeting['en'] === '') {
            $errors['greeting.en'] = 'The English greeting is needed.';
        }

        $options = [];
        $seen = [];
        foreach ((array) ($input['options'] ?? []) as $i => $opt) {
            $key = trim((string) ($opt['key'] ?? ''));
            $label = trim((string) ($opt['label'] ?? ''));
            $target = trim((string) ($opt['target'] ?? ''));
            if ($key === '' && $label === '' && $target === '') {
                continue;
            }
            if (! preg_match('/^[0-9]$/', $key)) {
                $errors["options.$i.key"] = 'Use a single digit from 0 to 9.';
            } elseif (isset($seen[$key])) {
                $errors["options.$i.key"] = 'Each digit can be used once.';
            }
            if ($label === '') {
                $errors["options.$i.label"] = 'Give the option a label.';
            }
            if ($target === '') {
                $errors["options.$i.target"] = 'Say where the call goes (a queue or an officer group).';
            }
            $seen[$key] = true;
            $options[] = ['key' => $key, 'label' => $label, 'target' => $target, 'department' => trim((string) ($opt['department'] ?? '')) ?: null];
        }

        $start = (string) ($input['hours']['start'] ?? '');
        $end = (string) ($input['hours']['end'] ?? '');
        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end)) {
            $errors['hours.start'] = 'Use times like 08:00 and 16:00.';
        } elseif ($start >= $end) {
            $errors['hours.end'] = 'The end time must be after the start time.';
        }
        $days = array_values(array_intersect(self::DAYS, (array) ($input['hours']['days'] ?? [])));
        if (! $days) {
            $errors['hours.days'] = 'Pick at least one working day.';
        }

        $route = (string) ($input['after_hours']['route'] ?? 'voicemail');
        $number = trim((string) ($input['after_hours']['number'] ?? '')) ?: null;
        if (! in_array($route, self::AFTER_HOURS, true)) {
            $errors['after_hours.route'] = 'Pick voicemail, the AI voice assistant, or a number.';
        }
        if ($route === 'number' && ! $number) {
            $errors['after_hours.number'] = 'Enter the number to transfer to.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'languages' => $languages,
            'greeting' => $greeting,
            'options' => $options,
            'hours' => ['start' => $start, 'end' => $end, 'days' => $days],
            'after_hours' => ['route' => $route, 'number' => $route === 'number' ? $number : null],
        ];
    }

    public static function save(array $menu): void
    {
        IntegrationSetting::updateOrCreate(['service' => 'phone_menu'], ['driver' => 'config', 'config' => $menu]);
    }

    /** Whether a call at this moment gets the working-hours menu, in the school's timezone. */
    public static function inHours(array $menu, ?Carbon $at = null): bool
    {
        $tz = Tenant::school()->timezone;
        $at = ($at ?? now())->copy()->setTimezone($tz);
        $day = $at->format('D');
        $time = $at->format('H:i');

        return in_array($day, $menu['hours']['days'], true)
            && $time >= $menu['hours']['start'] && $time < $menu['hours']['end'];
    }

    /** A plain text sheet to copy into the phone system's settings. */
    public static function sheet(array $menu): string
    {
        $lines = ['PHONE MENU', 'Languages: '.implode(', ', $menu['languages'])];
        foreach ($menu['languages'] as $lang) {
            $lines[] = strtoupper($lang).' greeting: '.$menu['greeting'][$lang];
        }
        $lines[] = 'Options:';
        foreach ($menu['options'] as $opt) {
            $lines[] = "  {$opt['key']} - {$opt['label']} -> {$opt['target']}".($opt['department'] ? " ({$opt['department']})" : '');
        }
        $lines[] = "Working hours: {$menu['hours']['start']} to {$menu['hours']['end']}, ".implode(' ', $menu['hours']['days']);
        $after = $menu['after_hours']['route'] === 'number' ? 'transfer to '.$menu['after_hours']['number'] : $menu['after_hours']['route'];
        $lines[] = "After hours: {$after}";

        return implode("\n", $lines)."\n";
    }
}
