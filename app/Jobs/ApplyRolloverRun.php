<?php

namespace App\Jobs;

use App\Models\School;
use App\Models\Sis\RolloverRun;
use App\Services\Sis\Rollover;
use App\Services\Sis\SisAudit;
use App\Support\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Str;

/** Applies a rollover run in chunks, dispatching itself again until no item is waiting. */
class ApplyRolloverRun implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const CHUNK = 25;

    public int $tries = 3;

    public int $timeout = 50;

    public function __construct(public int $schoolId, public int $runId)
    {
    }

    public function handle(): void
    {
        $this->inSchool(function () {
            $run = RolloverRun::find($this->runId);
            if ($run && $run->status === 'applying' && Rollover::processChunk($run, self::CHUNK)) {
                self::dispatch($this->schoolId, $this->runId);
            }
        });
    }

    public function failed(\Throwable $e): void
    {
        $this->inSchool(function () use ($e) {
            $run = RolloverRun::find($this->runId);
            if ($run && RolloverRun::whereKey($run->id)->where('status', 'applying')->update(['status' => 'failed', 'finished_at' => now()])) {
                SisAudit::record('rollover.failed', $run, ['status' => 'applying'], ['status' => 'failed', 'error' => Str::limit($e->getMessage(), 300)], 'system');
            }
        });
    }

    /** The previous tenant is put back, not cleared: with a sync queue the job runs inside the request. */
    private function inSchool(callable $fn): void
    {
        $school = School::find($this->schoolId);
        if (! $school) {
            return;
        }

        $previous = Tenant::school();
        Tenant::set($school);
        try {
            $fn();
        } finally {
            $previous ? Tenant::set($previous) : Tenant::clear();
        }
    }
}
