<?php

namespace App\Jobs\Sis;

use App\Models\School;
use App\Services\Sis\Notices;
use App\Support\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Messages the families of some students, outside the request. Retries are safe because of the dedupe keys. */
class MessageFamilies implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600];

    public function __construct(
        public int $schoolId,
        public string $kind,
        public string $templateKey,
        public array $studentIds,
        public array $values,
        public string $dedupePrefix,
    ) {}

    public function handle(): void
    {
        $school = School::find($this->schoolId);
        if (! $school) {
            return;
        }

        $previous = Tenant::school();
        Tenant::set($school);
        try {
            Notices::messageStudentsFamilies($this->kind, $this->templateKey, $this->studentIds, $this->values, $this->dedupePrefix);
        } finally {
            $previous ? Tenant::set($previous) : Tenant::clear();
        }
    }
}
