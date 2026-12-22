<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Inquiry;
use App\Models\School;
use App\Models\Task;
use App\Models\User;
use App\Services\CrmNotify;
use App\Services\ResponseTime;
use App\Support\Tenant;
use Illuminate\Console\Command;

/**
 * Finds inquiries that are overdue for a reply or a follow-up, and escalates them.
 * Each change of level creates one task, so running it again does nothing new.
 */
class CheckOverdueInquiries extends Command
{
    protected $signature = 'inquiries:overdue {--school= : Only this school id}';

    protected $description = 'Flag overdue inquiries, create one task per change of level, and escalate to the admissions manager.';

    public function handle(): int
    {
        $total = 0;
        $schools = School::query()->where('crm_enabled', true)->when($this->option('school'), fn ($q, $id) => $q->whereKey($id))->get();

        foreach ($schools as $school) {
            Tenant::set($school);
            try {
                $total += $this->checkSchool();
            } finally {
                Tenant::clear();
            }
        }

        $this->info("Overdue changes: {$total}");

        return self::SUCCESS;
    }

    private function checkSchool(): int
    {
        $changed = 0;
        $now = now();

        Inquiry::whereNotIn('status', ResponseTime::CLOSED)->chunkById(200, function ($inquiries) use (&$changed, $now) {
            foreach ($inquiries as $inquiry) {
                $state = ResponseTime::overdue($inquiry, $now);
                $level = $state['level'] ?? null;

                if ($level === $inquiry->overdue_level) {
                    continue;
                }

                $inquiry->update([
                    'overdue_level' => $level,
                    'overdue_since' => $level ? $now : null,
                ]);
                if ($level) {
                    $this->raise($inquiry, $level, $state['due_at']);
                }
                $changed++;
            }
        });

        return $changed;
    }

    private function raise(Inquiry $inquiry, string $level, $dueAt): void
    {
        $label = match ($level) {
            'first_reply' => 'First reply overdue',
            'follow_up' => 'Follow-up overdue',
            default => 'Escalated: overdue with no action',
        };

        // Escalations go to the admissions managers; the first two levels go to the assigned officer.
        $assignees = $level === 'escalated'
            ? User::role('Admissions manager')->whereHas('schools', fn ($q) => $q->where('schools.id', Tenant::id()))->pluck('id')
            : collect([$inquiry->assignee_id])->filter();

        if ($assignees->isEmpty()) {
            $assignees = collect([null]);
        }

        foreach ($assignees as $userId) {
            Task::create([
                'school_id' => Tenant::id(),
                'subject_type' => $inquiry->getMorphClass(),
                'subject_id' => $inquiry->id,
                'assignee_id' => $userId,
                'title' => "{$label}: {$inquiry->child_name} ({$inquiry->ref_no})",
                'due_at' => now(),
            ]);
        }

        CrmNotify::inquiryOverdue($inquiry, $level, $assignees);

        Activity::create([
            'school_id' => Tenant::id(),
            'subject_type' => $inquiry->getMorphClass(),
            'subject_id' => $inquiry->id,
            'user_id' => null,
            'type' => 'system',
            'body' => $label.' (due '.$dueAt->format('d M H:i').')',
        ]);
    }
}
