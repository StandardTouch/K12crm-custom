<?php

namespace App\Jobs\Sis;

use App\Models\School;
use App\Models\Sis\ImportBatch;
use App\Models\User;
use App\Services\Sis\Imports;
use App\Support\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Runs one queued import batch. */
class RunImportBatch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $schoolId, public int $batchId, public ?int $userId) {}

    public function handle(): void
    {
        $this->inSchool(function () {
            $batch = ImportBatch::find($this->batchId);
            if ($batch && $batch->status === 'queued') {
                Imports::run($batch, $this->userId ? User::find($this->userId) : null);
            }
        });
    }

    public function failed(?Throwable $e): void
    {
        $this->inSchool(fn () => ImportBatch::find($this->batchId)?->forceFill(['status' => 'failed', 'finished_at' => now()])->save());
    }

    private function inSchool(callable $work): void
    {
        $school = School::find($this->schoolId);
        if (! $school) {
            return;
        }
        $previous = Tenant::school();
        Tenant::set($school);
        try {
            $work();
        } finally {
            $previous ? Tenant::set($previous) : Tenant::clear();
        }
    }
}
