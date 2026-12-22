<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Encrypts health and safeguarding narratives at rest. Columns become text first (ciphertext is long), then
 * existing rows are encrypted. Rows that already decrypt are skipped, so it is safe to run again.
 */
return new class extends Migration
{
    public const MAP = [
        'sis_medical_alerts' => ['condition', 'medication', 'instructions_en', 'instructions_ar'],
        'sis_clinic_visits' => ['reason', 'treatment', 'medication_given'],
        'sis_safeguarding_cases' => ['summary'],
        'sis_safeguarding_entries' => ['body'],
        'sis_safety_incidents' => ['description', 'actions'],
        'sis_support_plans' => ['needs'],
    ];

    public function up(): void
    {
        Schema::table('sis_medical_alerts', function (Blueprint $t) {
            $t->text('condition')->change();
            $t->text('medication')->nullable()->change();
        });
        Schema::table('sis_clinic_visits', function (Blueprint $t) {
            $t->text('reason')->change();
            $t->text('medication_given')->nullable()->change();
        });

        $this->encryptRows();
    }

    /** Column types stay text. */
    public function down(): void
    {
        $this->decryptRows();
    }

    public function encryptRows(): void
    {
        $this->eachValue(function (string $value): ?string {
            try {
                Crypt::decryptString($value);

                return null;
            } catch (DecryptException) {
                return Crypt::encryptString($value);
            }
        });
    }

    public function decryptRows(): void
    {
        $this->eachValue(function (string $value): ?string {
            try {
                return Crypt::decryptString($value);
            } catch (DecryptException) {
                return null;
            }
        });
    }

    /** Runs $convert on every filled narrative value and writes back the ones it returns. */
    private function eachValue(Closure $convert): void
    {
        foreach (self::MAP as $table => $columns) {
            DB::table($table)->orderBy('id')->chunkById(200, function ($rows) use ($table, $columns, $convert) {
                foreach ($rows as $row) {
                    $set = [];
                    foreach ($columns as $column) {
                        $value = $row->$column;
                        if ($value === null || $value === '') {
                            continue;
                        }
                        $new = $convert($value);
                        if ($new !== null) {
                            $set[$column] = $new;
                        }
                    }
                    if ($set) {
                        DB::table($table)->where('id', $row->id)->update($set);
                    }
                }
            });
        }
    }
};
