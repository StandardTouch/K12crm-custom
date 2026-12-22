<?php

namespace App\Jobs;

use App\Models\School;
use App\Models\Sis\Notice;
use App\Services\Sis\Notices;
use App\Support\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Sends a school notice outside the request. Delivery dedupe keys make retries safe. */
class SendNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900];

    public function __construct(public int $schoolId, public int $noticeId) {}

    public function handle(): void
    {
        $school = School::withoutGlobalScopes()->find($this->schoolId);
        if (! $school) {
            return;
        }

        $previous = Tenant::school();
        Tenant::set($school);
        try {
            $notice = Notice::find($this->noticeId);
            if ($notice && in_array($notice->status, ['queued', 'sending'], true)) {
                Notices::send($notice);
            }
        } finally {
            $previous ? Tenant::set($previous) : Tenant::clear();
        }
    }
}
