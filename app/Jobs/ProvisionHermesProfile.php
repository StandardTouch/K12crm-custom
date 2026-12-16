<?php

namespace App\Jobs;

use App\Models\School;
use App\Services\AiSales\Hermes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Sets up the school's Hermes profile. Safe to run twice: it reuses the profile and its key. */
class ProvisionHermesProfile implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [60, 300, 900];

    public function __construct(public int $schoolId) {}

    public function handle(): void
    {
        if ($school = School::find($this->schoolId)) {
            Hermes::provision($school);
        }
    }
}
