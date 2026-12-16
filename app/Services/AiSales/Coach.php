<?php

namespace App\Services\AiSales;

use App\Models\Inquiry;
use App\Models\Playbook;
use App\Models\Tag;
use App\Services\Ai;

/** Coach mode: internal only. Nothing here ever reaches a parent. Assistant helpers sit beside it (draft, handover). */
class Coach
{
    public static function briefing(Inquiry $lead): array
    {
        $f = Forecast::latest($lead);
        $fallback = fn () => "Tier {$f->tier}. Evidence {$f->completeness}% complete. "
            .($f->missing_question ? "Best next question: {$f->missing_question}" : 'Nothing important is missing.');

        return AiGateway::run('coach', 'briefing', $lead,
            'You coach an admissions officer. Give a 4 line briefing on this lead: where it stands, the main risk, one next step. Internal only. Never decide admission or promise places or fees.',
            '', $fallback, 300);
    }

    public static function replyFeedback(Inquiry $lead, string $draft): array
    {
        $issues = [];
        if (mb_strlen($draft) > 600) { $issues[] = 'Long for a chat message. Try to keep it under 100 words.'; }
        if (preg_match('/guarantee|definitely get a place|100%/i', $draft)) { $issues[] = 'Do not promise a place.'; }
        if (!str_contains($draft, '?')) { $issues[] = 'End with one clear question or next step.'; }

        return AiGateway::run('coach', 'reply_feedback', $lead,
            'Review this draft reply from a school admissions officer. Give at most 3 short improvements. Internal feedback only.',
            "Draft:\n".$draft, fn () => $issues ? implode("\n", $issues) : 'Looks clear.', 250);
    }

    public static function stageCoaching(Inquiry $lead, string $stage): array
    {
        $book = Playbook::where('stage', $stage)->where('status', 'approved')->first();
        $fallback = $book ? (app()->getLocale() === 'ar' && $book->body_ar ? $book->body_ar : $book->body_en) : 'No approved playbook for this stage yet. Ask your admissions manager.';

        return AiGateway::run('coach', 'stage_coaching', $lead,
            'Coach the officer for this stage using only the approved playbook given. Internal only.',
            $book ? 'Playbook: '.$book->body_en : '', $fallback, 300);
    }

    public static function rolePlay(string $scenario, string $message): array
    {
        $fallback = 'Good start. Acknowledge the concern first, then offer one concrete next step. (Practice only: this is a fictional parent.)';

        return AiGateway::run('coach', 'role_play', null,
            'You are a fictional parent in a practice chat with a school admissions trainee. Scenario: '.$scenario.'. Reply in character in two sentences, then add "Feedback:" with one tip. Never use real family data.',
            'Trainee says: '.$message, $fallback, 250);
    }

    public static function managerReview(): array
    {
        $items = [];
        foreach (\App\Models\LeadMemory::where('kind', 'commitment')->where('status', '!=', 'superseded')->latest()->take(20)->get() as $m) {
            $lead = Inquiry::find($m->inquiry_id);
            if ($lead && !\App\Models\Task::where('subject_type', $lead->getMorphClass())->where('subject_id', $lead->id)->whereNull('done_at')->exists()) {
                $items[] = ['lead' => $lead->ref_no, 'url' => '/inquiries/'.$lead->id, 'issue' => 'commitment_without_task', 'text' => $m->text];
            }
        }

        return $items;
    }

    // Assistant helpers
    public static function draftReply(Inquiry $lead, string $channel): array
    {
        $f = Forecast::latest($lead);
        $fallback = fn () => Ai::draftReply($lead);

        return AiGateway::run('assistant', 'reply_drafts', $lead,
            'Write a short, warm '.$channel.' reply from a school admissions office to a parent. Max 3 sentences. No promises about places or fees. Use the language of the enquiry ('.$lead->language.'). A staff member will review before sending.'
            .($f->missing_question ? ' If it fits, ask: '.$f->missing_question : ''),
            '', $fallback, 250);
    }

    public static function handoverNote(Inquiry $lead): array
    {
        $mem = \App\Models\LeadMemory::where('inquiry_id', $lead->id)->where('status', '!=', 'superseded')->get();
        $fallback = fn () => "Handover for {$lead->ref_no}. Stage: {$lead->status}. ".($mem->isEmpty() ? 'No notes in memory yet.' : $mem->map(fn ($m) => "{$m->kind}: {$m->text}")->implode('; '));

        return AiGateway::run('assistant', 'handover_notes', $lead,
            'Write a handover note for a colleague in 5 lines: situation, what the parent wants, objections, commitments made, next step.', '', $fallback, 300);
    }
}
