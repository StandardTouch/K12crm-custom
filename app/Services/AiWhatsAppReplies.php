<?php

namespace App\Services;

use App\Models\Inquiry;
use App\Models\Message;
use App\Services\AiSales\Autopilot;
use App\Support\Tenant;

/**
 * After-hours WhatsApp answers for families who already have a lead. Off by default. Answers come from the
 * knowledge base. Anything the knowledge base cannot answer, or any handover word, goes to a person instead.
 * Every AI reply is marked, so it shows as "AI" in the inbox.
 */
class AiWhatsAppReplies
{
    /** Most AI replies one number can get in a day, so a loop cannot run on. */
    public const DAILY_CAP = 5;

    public static function enabled(): bool
    {
        return (bool) (Tenant::school()?->setting('ai_whatsapp.enabled', false) ?? false);
    }

    /** Sends an answer when the school is closed, the feature is on, and an approval covers this contact. */
    public static function maybeReply(Message $inbound, Inquiry $lead, bool $known = true): ?Message
    {
        if (!self::enabled() || PhoneMenu::inHours(PhoneMenu::current())) {
            return null;
        }
        if (!AiWhatsAppApprovals::allows($lead, $known)) {
            return null;
        }

        $text = (string) $inbound->body;
        $lower = mb_strtolower($text);
        if (collect(Autopilot::HANDOVER_WORDS)->contains(fn ($w) => str_contains($lower, $w))) {
            self::handOver($lead, 'A handover word was used after hours. No AI reply was sent.');

            return null;
        }

        $sentToday = Message::where('to_address', $inbound->to_address)->where('ai_generated', true)
            ->where('created_at', '>=', now()->startOfDay())->count();
        if ($sentToday >= self::DAILY_CAP) {
            return null;
        }

        $language = preg_match('/\p{Arabic}/u', $text) ? 'ar' : ($lead->language === 'ar' ? 'ar' : 'en');
        $answer = Ai::answer($text, $language);
        if ($answer['handover']) {
            self::handOver($lead, 'The knowledge base had no answer after hours.');
        }

        $sent = Messaging::send('whatsapp', $lead, $inbound->to_address, 'Reply', $answer['answer'], 'ai-wa:'.$inbound->id);
        $sent?->update(['ai_generated' => true]);

        return $sent;
    }

    /** A person picks this up. It shows in the lead's tasks and timeline. */
    private static function handOver(Inquiry $lead, string $note): void
    {
        $lead->tasks()->create([
            'school_id' => $lead->school_id, 'title' => 'Reply to WhatsApp message (AI stepped back)',
            'due_at' => now()->addHours(12), 'assignee_id' => $lead->assignee_id,
        ]);
        Activities::log($lead, 'ai', $note);
    }
}
