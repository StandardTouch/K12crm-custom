<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ApplicationForm;
use App\Models\SensitiveAccessLog;
use Illuminate\Support\Facades\Auth;

/**
 * Sensitive form answers stay masked on screen. Opening one needs students.view_sensitive, and every
 * opening is written to the access log, so the school can see who looked at what.
 */
class SensitiveAccess
{
    public const PERMISSION = 'students.view_sensitive';

    /** The fields the application's form marks as sensitive, keyed by field key with their labels. */
    public static function fields(Application $application): array
    {
        $form = $application->form ?? ApplicationForm::where('audience', 'parent')->where('status', 'published')->latest('version')->first();
        $out = [];
        foreach ($form?->schema['steps'] ?? [] as $step) {
            foreach ($step['fields'] ?? [] as $field) {
                if (! empty($field['sensitive'])) {
                    $out[$field['key']] = $field['label'] ?? $field['key'];
                }
            }
        }

        return $out;
    }

    /** Returns the value and logs the opening. Null-safe: a field with no answer returns null but is still logged. */
    public static function reveal(Application $application, string $key, ?string $ip): ?string
    {
        $fields = self::fields($application);
        abort_unless(array_key_exists($key, $fields), 404);

        SensitiveAccessLog::create([
            'school_id' => $application->school_id,
            'user_id' => Auth::id(),
            'subject_type' => SensitiveAccessLog::SUBJECT_APPLICATION,
            'subject_id' => $application->id,
            'field' => mb_substr($key, 0, 40),
            'ip' => $ip,
        ]);

        $value = $application->answers[$key] ?? null;

        return $value === null ? null : (string) $value;
    }
}
