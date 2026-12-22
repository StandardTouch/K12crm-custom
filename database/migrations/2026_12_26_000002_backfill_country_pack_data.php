<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

// Data only. Runs once on deploy; `php artisan country-pack:backfill --apply` is safe to re-run by hand.
return new class extends Migration
{
    public function up(): void
    {
        // The deploy migrates before config:cache, so a stale cached config has no 'countries' key yet.
        config(['countries' => require config_path('countries.php')]);

        Artisan::call('country-pack:backfill', ['--apply' => true]);
    }

    public function down(): void
    {
    }
};
