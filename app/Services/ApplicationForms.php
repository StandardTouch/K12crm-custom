<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ApplicationForm;

/** The form an application is filled in with, and which required answers are still empty. */
class ApplicationForms
{
    public static function formFor(Application $app): ?ApplicationForm
    {
        return $app->form ?? ApplicationForm::where('audience', 'parent')->where('status', 'published')->latest('version')->first();
    }

    /** @return list<string> labels of required fields with no answer */
    public static function missingRequired(Application $app): array
    {
        $missing = [];
        foreach (self::formFor($app)?->schema['steps'] ?? [] as $step) {
            foreach ($step['fields'] ?? [] as $field) {
                if (! empty($field['required']) && empty($app->answers[$field['key']] ?? null)) {
                    $missing[] = \App\Support\FormText::label($field);
                }
            }
        }

        return $missing;
    }
}
