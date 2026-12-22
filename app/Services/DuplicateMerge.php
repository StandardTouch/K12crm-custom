<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Application;
use App\Models\Inquiry;
use App\Models\InquiryMerge;
use App\Models\Message;
use App\Models\Task;
use App\Models\Touchpoint;
use Illuminate\Support\Facades\DB;

/**
 * Merges two leads that are the same family or child. Nothing is deleted: the duplicate stays on record
 * as merged into the winner, its history moves across, and the merge can be undone for 7 days.
 * A duplicate that already has an application is not merged here, because that would move a live application.
 */
class DuplicateMerge
{
    public const UNDO_DAYS = 7;

    /** Fields the merge may copy from the duplicate into the winner. */
    public const FIELDS = ['parent_name', 'child_name', 'child_dob', 'phone', 'email', 'campus_id', 'grade_id', 'language', 'message', 'utm_campaign'];

    /** Pairs of open leads that share a phone or an email. Each pair appears once. */
    public static function pairs(int $limit = 100): array
    {
        $open = Inquiry::whereNull('merged_into_id')->whereNotIn('status', ['Enrolled'])->get(['id', 'ref_no', 'parent_name', 'child_name', 'phone', 'email', 'created_at']);
        $pairs = [];
        $seen = [];
        foreach ($open->filter(fn ($i) => filled($i->phone))->groupBy('phone') as $group) {
            self::addPairs($group, $pairs, $seen);
        }
        foreach ($open->filter(fn ($i) => filled($i->email))->groupBy(fn ($i) => strtolower($i->email)) as $group) {
            self::addPairs($group, $pairs, $seen);
        }

        return array_slice($pairs, 0, $limit);
    }

    private static function addPairs($group, array &$pairs, array &$seen): void
    {
        $items = $group->values();
        for ($a = 0; $a < $items->count(); $a++) {
            for ($b = $a + 1; $b < $items->count(); $b++) {
                [$x, $y] = [$items[$a], $items[$b]];
                $key = min($x->id, $y->id).'-'.max($x->id, $y->id);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $pairs[] = ['a' => $x, 'b' => $y, 'different_child' => self::differentChild($x, $y)];
            }
        }
    }

    /** Two named children that differ are probably siblings, not one lead entered twice. */
    private static function differentChild(Inquiry $a, Inquiry $b): bool
    {
        if (blank($a->child_name) || blank($b->child_name) || in_array(Inquiry::UNKNOWN_CHILD, [$a->child_name, $b->child_name], true)) {
            return false;
        }

        return mb_strtolower(trim($a->child_name)) !== mb_strtolower(trim($b->child_name));
    }

    /** @param array<string, string> $picks field => 'winner'|'duplicate' for fields that differ */
    public static function merge(Inquiry $winner, Inquiry $duplicate, array $picks, ?int $userId): InquiryMerge
    {
        abort_if($winner->id === $duplicate->id, 422, __('ui.duplicates.pick_two_different_leads'));
        abort_if($winner->merged_into_id || $duplicate->merged_into_id, 422, __('ui.duplicates.one_of_these_leads_is'));
        abort_if(in_array($duplicate->status, ['Enrolled'], true), 422, __('ui.duplicates.an_enrolled_lead_cannot_be'));
        abort_if(Application::where('inquiry_id', $duplicate->id)->exists(), 422, __('ui.duplicates.this_duplicate_already_has_an'));

        return DB::transaction(function () use ($winner, $duplicate, $picks, $userId) {
            $before = ['winner' => $winner->only(self::FIELDS), 'duplicate_status' => $duplicate->status];

            // Fill the winner's blanks from the duplicate, then apply explicit choices.
            $changes = [];
            foreach (self::FIELDS as $field) {
                $theirs = $duplicate->{$field};
                $ours = $winner->{$field};
                if (($picks[$field] ?? null) === 'duplicate' && $theirs !== null) {
                    $changes[$field] = $theirs;
                } elseif (($ours === null || $ours === '') && $theirs !== null && $theirs !== '') {
                    $changes[$field] = $theirs;
                }
            }
            if ($changes) {
                $winner->update($changes);
            }

            $moved = [
                'activities' => Activity::where('subject_type', $duplicate->getMorphClass())->where('subject_id', $duplicate->id)->pluck('id')->all(),
                'tasks' => Task::where('subject_type', $duplicate->getMorphClass())->where('subject_id', $duplicate->id)->pluck('id')->all(),
                'touchpoints' => Touchpoint::where('inquiry_id', $duplicate->id)->pluck('id')->all(),
                'messages' => Message::where('subject_type', $duplicate->getMorphClass())->where('subject_id', $duplicate->id)->pluck('id')->all(),
            ];
            Activity::whereIn('id', $moved['activities'])->update(['subject_id' => $winner->id]);
            Task::whereIn('id', $moved['tasks'])->update(['subject_id' => $winner->id]);
            Touchpoint::whereIn('id', $moved['touchpoints'])->update(['inquiry_id' => $winner->id]);
            Message::whereIn('id', $moved['messages'])->update(['subject_id' => $winner->id]);

            $duplicate->update(['merged_into_id' => $winner->id, 'status' => 'Closed', 'lost_reason' => null, 'lost_note' => null]);
            $merge = InquiryMerge::create([
                'school_id' => $winner->school_id, 'winner_id' => $winner->id, 'loser_id' => $duplicate->id,
                'merged_by' => $userId, 'moved' => $moved, 'before' => $before,
            ]);
            Activities::log($winner, 'system', "Merged duplicate {$duplicate->ref_no} into this lead.", $userId);

            return $merge;
        });
    }

    public static function undo(InquiryMerge $merge, ?int $userId): void
    {
        abort_if($merge->undone_at, 422, __('ui.duplicates.this_merge_was_already_undone'));
        abort_if($merge->created_at->lt(now()->subDays(self::UNDO_DAYS)), 422, __('ui.duplicates.a_merge_can_only_be', ['days' => self::UNDO_DAYS]));

        DB::transaction(function () use ($merge, $userId) {
            $moved = $merge->moved;
            Activity::whereIn('id', $moved['activities'] ?? [])->update(['subject_id' => $merge->loser_id]);
            Task::whereIn('id', $moved['tasks'] ?? [])->update(['subject_id' => $merge->loser_id]);
            Touchpoint::whereIn('id', $moved['touchpoints'] ?? [])->update(['inquiry_id' => $merge->loser_id]);
            Message::whereIn('id', $moved['messages'] ?? [])->update(['subject_id' => $merge->loser_id]);

            $merge->winner->update($merge->before['winner']);
            $merge->loser->update(['merged_into_id' => null, 'status' => $merge->before['duplicate_status']]);
            $merge->update(['undone_at' => now()]);
            Activities::log($merge->winner, 'system', "Merge with {$merge->loser->ref_no} was undone.", $userId);
        });
    }
}
