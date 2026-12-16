<?php

namespace App\Jobs;

use App\Models\School;
use App\Services\Automation;
use App\Support\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Runs the active workflows for one trigger, outside the request.
 * The school is set first, so every query inside a workflow stays in that school.
 * Retries are safe: each workflow run has an idempotency key, so nothing is sent or created twice.
 */
class RunWorkflows implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> seconds to wait before each retry */
    public array $backoff = [30, 120, 600];

    public function __construct(
        public int $schoolId,
        public string $trigger,
        public string $subjectClass,
        public int|string $subjectId,
        public array $context = [],
    ) {}

    public function handle(): void
    {
        $school = School::find($this->schoolId);
        if (!$school) {
            return;
        }

        Tenant::set($school);
        try {
            $subject = $this->subjectClass::query()->find($this->subjectId);
            if (!$subject) {
                Log::info('Workflow subject no longer exists', ['trigger' => $this->trigger, 'id' => $this->subjectId]);

                return;
            }

            Automation::run($this->trigger, $subject, $this->context);
        } finally {
            Tenant::clear();
        }
    }
}
