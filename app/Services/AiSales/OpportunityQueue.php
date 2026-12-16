<?php

namespace App\Services\AiSales;

use App\Models\Inquiry;
use App\Models\Task;

/** Daily queue from plain rules: every item says why it is there and what to do next. Staff can act without AI on. */
class OpportunityQueue
{
    public static function forUser(?int $userId, int $limit = 25): array
    {
        $open = Inquiry::whereNotIn('status', ['Lost', 'Converted', 'Enrolled'])
            ->when($userId, fn ($q) => $q->where('assignee_id', $userId))->get();

        $items = [];
        foreach ($open as $lead) {
            $idle = $lead->last_parent_contact_at ? $lead->last_parent_contact_at->diffInDays(now()) : $lead->created_at->diffInDays(now());
            $overdue = Task::where('subject_type', $lead->getMorphClass())->where('subject_id', $lead->id)->whereNull('done_at')->where('due_at', '<', now())->exists();
            $reason = null; $action = null; $rank = 0;
            if (!$lead->first_response_at) { $reason = 'no_first_response'; $action = 'call_now'; $rank = 90; }
            elseif ($overdue) { $reason = 'task_overdue'; $action = 'do_overdue_task'; $rank = 80; }
            elseif ($idle >= 7) { $reason = 'gone_quiet'; $action = 'follow_up'; $rank = 60 + min($idle, 20); }
            elseif ($lead->status === 'Tour Booked') { $reason = 'tour_follow_up'; $action = 'confirm_tour'; $rank = 50; }
            if (!$reason) { continue; }
            $items[] = ['id' => $lead->id, 'ref_no' => $lead->ref_no, 'child_name' => $lead->child_name, 'parent_name' => $lead->parent_name,
                'reason' => $reason, 'action' => $action, 'rank' => $rank, 'idle_days' => $idle, 'url' => '/inquiries/'.$lead->id];
        }

        return collect($items)->sortByDesc('rank')->take($limit)->values()->all();
    }
}
