<?php

namespace App\Jobs\Sis;

use App\Models\School;
use App\Services\Sis\ReportCards;
use App\Support\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Tells families that report cards are published. Retries are safe because of the dedupe keys. */
class NotifyReportCardsPublished implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public int $schoolId, public array $cardIds) {}

    public function handle(): void
    {
        $school = School::find($this->schoolId);
        if (! $school) {
            return;
        }

        $previous = Tenant::school();
        Tenant::set($school);
        try {
            ReportCards::notifyPublished($this->cardIds);
        } finally {
            $previous ? Tenant::set($previous) : Tenant::clear();
        }
    }
}
