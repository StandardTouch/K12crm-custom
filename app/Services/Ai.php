<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Inquiry;
use App\Models\KnowledgeEntry;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * AI features. Answers only from the school knowledge base. If ANTHROPIC_API_KEY
 * is set, the knowledge base is passed to Claude; otherwise the best matching
 * knowledge entry is returned (canned mode). It never makes an admission decision.
 */
class Ai
{
    public static function usingLlm(): bool
    {
        return (bool) config('services.anthropic.key');
    }

    public static function answer(string $question, string $language = 'en'): array
    {
        $entries = KnowledgeEntry::where('language', $language)->get();
        if ($entries->isEmpty()) {
            $entries = KnowledgeEntry::all();
        }

        $best = $entries->sortByDesc(fn ($e) => self::similarity($question, $e->question.' '.$e->topic))->first();
        $score = $best ? self::similarity($question, $best->question.' '.$best->topic) : 0;

        if (!$best || $score < 0.15) {
            return [
                'answer' => $language === 'ar'
                    ? 'لست متأكداً من هذه المعلومة. سأحوّلك إلى فريق القبول.'
                    : "I'm not sure about that one. I'll pass you to our admissions team.",
                'handover' => true,
                'mode' => 'canned',
            ];
        }

        if (self::usingLlm()) {
            $llm = self::callClaude($question, $entries, $language);
            if ($llm) {
                return ['answer' => $llm, 'handover' => false, 'mode' => 'llm'];
            }
        }

        return ['answer' => $best->answer, 'handover' => false, 'mode' => 'canned'];
    }

    /** Short summary of an inquiry or application timeline. */
    public static function summarise(Inquiry|Application $record): string
    {
        $acts = $record->activities()->take(8)->get()->reverse();
        if ($acts->isEmpty()) {
            return 'No activity yet.';
        }
        $lines = $acts->map(fn ($a) => '- '.$a->created_at->format('d M').': '.$a->body)->implode("\n");

        if (self::maySendRecords()) {
            $text = self::complete(
                'You summarise an admissions timeline for staff in five short bullet points. Use only the events given. Do not decide on admission.',
                $lines,
                200,
            );
            if ($text) {
                return $text;
            }
        }

        return "Summary of the last {$acts->count()} events:\n".$lines;
    }

    /** Suggested reply for staff to review. Never sent automatically. */
    public static function draftReply(Inquiry $inquiry): string
    {
        if (self::maySendRecords()) {
            $text = self::complete(
                'Write a short, warm reply from a school admissions office to a parent. Two or three sentences. No promises about admission or fees. Sign off as the admissions team. Reply in the language of the enquiry.',
                "Parent: {$inquiry->parent_name}\nChild: {$inquiry->child_name}\nLanguage: {$inquiry->language}",
                220,
            );
            if ($text) {
                return $text;
            }
        }

        return "Dear {$inquiry->parent_name},\n\nThank you for getting in touch about {$inquiry->child_name}. "
            ."I would be happy to arrange a school tour for you. Could you let me know two or three times that suit you this week?\n\n"
            .'Kind regards';
    }

    /** Simple translation stand-in: returns the Arabic phrasebook line when available. */
    public static function translate(string $text, string $to): string
    {
        return $to === 'ar'
            ? '[ترجمة تجريبية] '.$text
            : '[Mock translation] '.$text;
    }

    /** Next-step suggestions for a record. */
    public static function nextSteps(Inquiry|Application $record): array
    {
        if ($record instanceof Inquiry) {
            return array_values(array_filter([
                $record->status === 'New' ? 'Call the parent and log the outcome' : null,
                !$record->tasks()->whereNull('done_at')->exists() ? 'Create a follow-up task for tomorrow' : null,
                'Book a school tour',
            ]));
        }

        return array_values(array_filter([
            $record->stage === 'Documents Pending' ? 'Request the missing documents from the parent' : null,
            $record->stage === 'Under Review' ? 'Assign two reviewers for the assessment' : null,
            $record->stage === 'Admission Approved' ? 'Generate and send the offer for principal approval' : null,
            'Check the application checklist',
        ]));
    }

    /** Draft a form from a plain-language request (for the form builder). */
    public static function draftForm(string $request, string $audience): array
    {
        $fields = [
            ['key' => 'student_first_name', 'label' => 'Student first name', 'type' => 'text', 'required' => true],
            ['key' => 'student_last_name', 'label' => 'Student last name', 'type' => 'text', 'required' => true],
            ['key' => 'date_of_birth', 'label' => 'Date of birth', 'type' => 'date', 'required' => true],
            ['key' => 'nationality', 'label' => 'Nationality', 'type' => 'text', 'required' => false],
        ];
        $lower = Str::lower($request);
        if (Str::contains($lower, ['id', 'passport', 'iqama', 'emirates'])) {
            $fields[] = ['key' => 'national_id', 'label' => 'National ID / Iqama / Emirates ID', 'type' => 'text', 'required' => false, 'sensitive' => true];
            $fields[] = ['key' => 'passport_no', 'label' => 'Passport number', 'type' => 'text', 'required' => false, 'sensitive' => true];
        }
        if (Str::contains($lower, ['health', 'medical', 'allerg'])) {
            $fields[] = ['key' => 'health_notes', 'label' => 'Health notes', 'type' => 'textarea', 'required' => false, 'sensitive' => true];
        }
        if (Str::contains($lower, ['previous', 'school'])) {
            $fields[] = ['key' => 'previous_school', 'label' => 'Previous school', 'type' => 'text', 'required' => false];
        }
        if (Str::contains($lower, ['review', 'score', 'assessment'])) {
            $fields[] = ['key' => 'academic_score', 'label' => 'Academic score (0-10)', 'type' => 'number', 'required' => true];
        }

        return [
            'name' => Str::title(Str::limit($request, 40, '')) ?: 'Draft form',
            'audience' => $audience,
            'steps' => [
                ['id' => 'step_1', 'title' => 'Student', 'fields' => array_slice($fields, 0, 4)],
                ['id' => 'step_2', 'title' => 'Details', 'optional' => true, 'fields' => array_slice($fields, 4)],
            ],
        ];
    }

    /** Record text may go to Claude only when the school has switched it on (AI_SEND_RECORDS). */
    public static function maySendRecords(): bool
    {
        return self::usingLlm() && (bool) config('services.anthropic.send_records');
    }

    /**
     * One call to Claude. Returns null when there is no key, the call fails or times out,
     * so every caller falls back to its canned text and the app keeps working.
     */
    public static function complete(string $system, string $prompt, int $maxTokens = 300): ?string
    {
        if (!self::usingLlm()) {
            return null;
        }

        try {
            $res = Http::withHeaders([
                'x-api-key' => config('services.anthropic.key'),
                'anthropic-version' => '2023-06-01',
            ])->timeout((int) config('services.anthropic.timeout', 20))->post('https://api.anthropic.com/v1/messages', [
                'model' => config('services.anthropic.model'),
                'max_tokens' => $maxTokens,
                'system' => $system,
                'messages' => [['role' => 'user', 'content' => $prompt]],
            ]);

            $text = $res->successful() ? data_get($res->json(), 'content.0.text') : null;

            return filled($text) ? trim($text) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private static function similarity(string $a, string $b): float
    {
        $wa = array_unique(array_filter(preg_split('/\W+/u', Str::lower($a))));
        $wb = array_unique(array_filter(preg_split('/\W+/u', Str::lower($b))));
        if (!$wa || !$wb) {
            return 0;
        }

        return count(array_intersect($wa, $wb)) / max(1, sqrt(count($wa) * count($wb)));
    }

    private static function callClaude(string $question, $entries, string $language): ?string
    {
        $kb = $entries->map(fn ($e) => "Q: {$e->question}\nA: {$e->answer}")->implode("\n\n");
        $system = 'You are the admissions assistant for '.Tenant::school()?->name.'. Answer only from this approved knowledge base. '
            .'If the answer is not there, say you will pass the parent to the admissions team. Never share student data. '
            .'Never decide on admission. Reply in '.($language === 'ar' ? 'Arabic' : 'English').".\n\nKnowledge base:\n".$kb;

        return self::complete($system, $question, 300);
    }
}
