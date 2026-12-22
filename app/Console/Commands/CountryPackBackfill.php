<?php

namespace App\Console\Commands;

use App\Models\ApplicationForm;
use App\Models\ContactPreference;
use App\Models\DocumentType;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Inquiry;
use App\Models\School;
use App\Services\Activities;
use App\Services\SchoolSetup;
use App\Support\Countries;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Corrects phone numbers stored with the wrong country code, adds missing document types and replaces the old
 * ID labels, using each school's country. Safe to run again: a second run changes nothing.
 */
class CountryPackBackfill extends Command
{
    private const OLD_ID_TYPE = 'Emirates ID or Iqama';

    private const OLD_ID_LABEL = 'National ID / Iqama / Emirates ID';

    protected $signature = 'country-pack:backfill {--school= : Only this school id} {--apply : Write changes; without it this is a dry run} {--fix-ae-mobiles : With --apply, also rewrite +9665 numbers to +9715 in UAE schools. Check the list first: +9665 is a real Saudi prefix}';

    protected $description = 'Fix phone numbers, document types and ID labels to match each school\'s country.';

    public function handle(): int
    {
        $schools = School::query()->when($this->option('school'), fn ($q, $id) => $q->whereKey($id))->get();

        foreach ($schools as $school) {
            Tenant::set($school);
            try {
                $this->backfill($school);
            } finally {
                Tenant::clear();
            }
        }

        return self::SUCCESS;
    }

    private function backfill(School $school): void
    {
        $country = strtoupper((string) $school->country);
        $pack = Countries::pack($country);
        if (! $pack) {
            return;
        }

        $phones = 0;
        $columns = [
            'inquiries' => [Inquiry::class, 'phone'],
            'families' => [Family::class, 'primary_phone'],
            'guardians' => [Guardian::class, 'phone'],
            'contact_preferences' => [ContactPreference::class, 'contact'],
        ];
        foreach ($columns as $table => [$class, $column]) {
            $class::query()->chunkById(200, function ($models) use ($school, $country, $pack, $table, $column, &$phones) {
                foreach ($models as $model) {
                    $old = $model->{$column};
                    if (str_contains((string) $old, '@')) {
                        continue;
                    }
                    // A +9665 number in a UAE school may be a Saudi parent, so it is only reported unless asked for.
                    if ($country === 'AE' && preg_match('/^\+9665\d{8}$/', (string) $old) && ! $this->option('fix-ae-mobiles')) {
                        $note = "{$school->id} {$table} #{$model->id} ...".substr($old, -4).' needs checking: Saudi prefix in a UAE school';
                        $this->warn($note);
                        Log::warning('country-pack:backfill '.$note);
                        continue;
                    }
                    $new = $this->fixPhone($old, $country, $pack);
                    if ($new === null) {
                        continue;
                    }
                    // Only the last four digits are printed, never the full number.
                    $this->line("{$school->id} {$table} #{$model->id} ...".substr($old, -4).' -> ...'.substr($new, -4));
                    $phones++;
                    if ($this->option('apply')) {
                        $model->forceFill([$column => $new])->saveQuietly();
                        if ($model instanceof Inquiry) {
                            Activities::log($model, 'system', __('country_pack.backfill_phone_note'));
                        }
                    }
                }
            });
        }

        $seeded = 0;
        $renamed = 0;
        $forms = 0;
        if ($this->option('apply')) {
            if (DocumentType::count() === 0) {
                $seeded = SchoolSetup::seedDocumentTypes($school);
            }
            if (! in_array($country, ['AE', 'SA'], true)) {
                $renamed = DocumentType::where('name', self::OLD_ID_TYPE)
                    ->update(['name' => Countries::documentLabel('id_card', $country, $school->default_locale)]);
                $forms = $this->relabelForms(Countries::idFieldLabel($country, $school->default_locale));
            }
        }

        $this->info("School {$school->id}: phones {$phones}, document types added {$seeded}, renamed {$renamed}, forms relabelled {$forms}");
    }

    /** The corrected number, or null when nothing should change. */
    private function fixPhone(?string $value, string $country, array $pack): ?string
    {
        if (! $value) {
            return null;
        }
        // UAE mobiles that the old code wrote as Saudi.
        if ($country === 'AE' && preg_match('/^\+9665\d{8}$/', $value)) {
            return '+9715'.substr($value, 5);
        }
        // Eight digit national numbers that lost their country code.
        if ($pack['phone']['national_lengths'] === [8] && preg_match('/^\+\d{8}$/', $value)) {
            return '+'.$pack['phone']['dial_code'].substr($value, 1);
        }
        if (! str_starts_with($value, '+')) {
            $normal = Phone::normalise($value, $country);

            return $normal !== null && $normal !== $value ? $normal : null;
        }

        return null;
    }

    private function relabelForms(string $label): int
    {
        $changedForms = 0;
        foreach (ApplicationForm::where('audience', 'parent')->get() as $form) {
            $schema = $form->schema;
            $changed = false;
            foreach ($schema['steps'] ?? [] as $s => $step) {
                foreach ($step['fields'] ?? [] as $f => $field) {
                    if (($field['label'] ?? null) === self::OLD_ID_LABEL) {
                        $schema['steps'][$s]['fields'][$f]['label'] = $label;
                        $changed = true;
                    }
                }
            }
            if ($changed) {
                $form->forceFill(['schema' => $schema])->saveQuietly();
                $changedForms++;
            }
        }

        return $changedForms;
    }
}
