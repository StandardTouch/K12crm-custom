<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Inquiry;
use App\Models\KnowledgeEntry;
use App\Models\AiAction;
use App\Models\School;
use App\Support\Tenant;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * AI features. Answers only from the school knowledge base. If ANTHROPIC_API_KEY
 * is set, the knowledge base is passed to Claude; otherwise the best matching
 * knowledge entry is returned (canned mode). It never makes an admission decision.
 */
class Ai
{
    /** Defaults for a school's AI settings. Everything is off until a school admin turns it on. */
    public const AI_DEFAULTS = [
        'enabled' => false,   // AI features on at all (coach and replies)
        'coach' => false,     // the assistant answers with the model, from the knowledge base
        'records' => false,   // summaries and reply drafts may send record text to the model
        'provider' => 'anthropic', // anthropic | openrouter
        'model' => null,      // empty means the provider's default model
        'features' => [],     // per-feature switches, see FEATURES. All off until the admin turns them on.
    ];

    /** Feature switches shown under the master AI engine switch. Mode is shown on the settings screen. */
    public const FEATURES = [
        'briefing' => 'coach', 'reply_feedback' => 'coach', 'stage_coaching' => 'coach', 'role_play' => 'coach',
        'manager_review' => 'coach', 'reply_drafts' => 'assistant', 'tasks_tags_facts' => 'assistant',
        'handover_notes' => 'assistant', 'kb_assistant' => 'assistant', 'queue' => 'assistant',
        'forecast' => 'assistant', 'autopilot' => 'autopilot', 'send_records' => 'privacy',
        // SIS (phase 5, lane C): comment drafts and attendance summaries. Off by default, first names and marks only.
        'sis_report_comments' => 'assistant', 'sis_attendance_summary' => 'assistant',
    ];

    /** Master switch on, this feature switch on, and the engine's feature flag. Every endpoint checks this on the server. */
    public static function feature(string $name, ?School $school = null): bool
    {
        $s = self::aiSettings($school);

        return (bool) $s['enabled'] && (bool) ($s['features'][$name] ?? false);
    }

    public static function aiSettings(?School $school = null): array
    {
        $school ??= Tenant::school();

        return array_merge(self::AI_DEFAULTS, $school?->setting('ai', []) ?? []);
    }

    /** The school's AI master switch. */
    public static function enabled(?School $school = null): bool
    {
        return (bool) self::aiSettings($school)['enabled'];
    }

    /** True when the school has turned AI on and the chosen provider has a key on the server. */
    public static function usingLlm(): bool
    {
        $settings = self::aiSettings();

        return (bool) $settings['enabled'] && self::providerKeyConfigured($settings['provider']);
    }

    /** Cost reported by the last OpenRouter call, in USD. Read by AiGateway to record spend. */
    private static ?float $lastCost = null;

    public static function lastCost(): ?float
    {
        return self::$lastCost;
    }

    /** The school's own OpenRouter key (encrypted in settings), or the server default. */
    public static function openrouterKey(?School $school = null): ?string
    {
        $school ??= Tenant::school();
        $enc = $school?->setting('ai_keys.openrouter');
        if ($enc) {
            try {
                return Crypt::decryptString($enc);
            } catch (\Throwable) {
                return null;
            }
        }

        if (! \App\Services\Integrations\Defaults::isEnabled($school, 'openrouter')) {
            return null;
        }

        return \App\Services\Integrations\Defaults::effective($school, 'openrouter', 'api_key') ?: (config('services.openrouter.key') ?: null);
    }

    /** The Anthropic key for this school: its own override, else the platform default, else the server's key. */
    public static function anthropicKey(?School $school = null): ?string
    {
        $school ??= Tenant::school();
        if (! \App\Services\Integrations\Defaults::isEnabled($school, 'anthropic')) {
            return null;
        }

        return \App\Services\Integrations\Defaults::effective($school, 'anthropic', 'api_key') ?: (config('services.anthropic.key') ?: null);
    }

    public static function providerKeyConfigured(string $provider): bool
    {
        return (bool) match ($provider) {
            'openrouter' => self::openrouterKey(),
            default => self::anthropicKey(),
        };
    }

    /** Money spent through the model this calendar month, from recorded call costs. */
    public static function monthSpend(?School $school = null): float
    {
        $school ??= Tenant::school();

        return (float) AiAction::where('school_id', $school?->id)->where('created_at', '>=', now()->startOfMonth())->sum('cost');
    }

    /** The monthly cap in USD. Unset uses the platform default (AI_DEFAULT_SPEND_CAP_USD); an explicit 0 means no cap. */
    public static function spendCapUsd(?School $school = null): float
    {
        $school ??= Tenant::school();
        $value = $school?->setting('ai.spend_cap_usd');

        return $value === null ? (float) config('services.ai.default_spend_cap_usd', 25) : (float) $value;
    }

    /** True when a monthly cap is set and reached. Calls then stop and rules or canned text answer. */
    public static function spendCapReached(?School $school = null): bool
    {
        $school ??= Tenant::school();
        $cap = self::spendCapUsd($school);

        return $cap > 0 && self::monthSpend($school) >= $cap;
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

        if (self::usingLlm() && (self::aiSettings()['coach'] || self::feature('kb_assistant'))) {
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
            ['key' => 'nationality', 'label' => __('country_pack.template.nationality'), 'type' => 'country', 'required' => false],
        ];
        $lower = Str::lower($request);
        if (Str::contains($lower, ['id', 'passport', 'iqama', 'emirates'])) {
            $fields[] = ['key' => 'national_id', 'label' => \App\Support\Countries::idFieldLabel(\App\Support\Tenant::school()?->country), 'type' => 'text', 'required' => false, 'sensitive' => true];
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

    /** Record text may go to the model only when the school has switched it on in AI settings. */
    public static function maySendRecords(): bool
    {
        return self::usingLlm() && ((bool) self::aiSettings()['records'] || self::feature('send_records'));
    }

    /**
     * One call to the school's model provider (Claude or OpenRouter). Returns null when AI is off, there is no key,
     * or the call fails or times out, so every caller falls back to its canned text and the app keeps working.
     */
    public static function complete(string $system, string $prompt, int $maxTokens = 300, ?array $settings = null): ?string
    {
        $settings ??= self::aiSettings();
        self::$lastCost = null;
        if (!$settings['enabled']) {
            return null;
        }
        if (!self::providerKeyConfigured($settings['provider'])) {
            \App\Services\Alerts\FailureLog::record('ai', 'No API key set for '.$settings['provider'], 'no_key');

            return null;
        }
        if (self::spendCapReached()) {
            \App\Services\Alerts\FailureLog::record('ai', 'Monthly spend cap reached', 'spend_cap');

            return null;
        }

        $timeout = (int) config('services.anthropic.timeout', 20);

        try {
            if ($settings['provider'] === 'openrouter') {
                $res = Http::withToken(self::openrouterKey())
                    ->acceptJson()
                    ->timeout($timeout)
                    ->post(rtrim(config('services.openrouter.base'), '/').'/chat/completions', [
                        'model' => $settings['model'] ?: config('services.openrouter.default_model'),
                        'max_tokens' => $maxTokens,
                        'messages' => [
                            ['role' => 'system', 'content' => $system],
                            ['role' => 'user', 'content' => $prompt],
                        ],
                    ]);
                $text = $res->successful() ? data_get($res->json(), 'choices.0.message.content') : null;
                self::$lastCost = $res->successful() ? (float) data_get($res->json(), 'usage.cost', 0) : null;
                if (! $res->successful()) {
                    \App\Services\Alerts\FailureLog::record('ai', 'HTTP '.$res->status(), \App\Services\Alerts\FailureLog::aiReason($res->status(), $res->body()), ['provider' => 'openrouter', 'status' => $res->status()]);
                }
            } else {
                $res = Http::withHeaders([
                    'x-api-key' => self::anthropicKey(),
                    'anthropic-version' => '2023-06-01',
                ])->timeout($timeout)->post('https://api.anthropic.com/v1/messages', [
                    'model' => $settings['model'] ?: config('services.anthropic.model'),
                    'max_tokens' => $maxTokens,
                    'system' => $system,
                    'messages' => [['role' => 'user', 'content' => $prompt]],
                ]);
                $text = $res->successful() ? data_get($res->json(), 'content.0.text') : null;
                if (! $res->successful()) {
                    \App\Services\Alerts\FailureLog::record('ai', 'HTTP '.$res->status(), \App\Services\Alerts\FailureLog::aiReason($res->status(), $res->body()), ['provider' => 'anthropic', 'status' => $res->status()]);
                }
            }

            return filled($text) ? trim($text) : null;
        } catch (\Throwable $e) {
            report($e);
            \App\Services\Alerts\FailureLog::record('ai', mb_substr($e->getMessage(), 0, 200), 'provider_down');

            return null;
        }
    }

    /** Checks the saved provider and model with a one-word request. Used by the Settings "Test" button. */
    public static function testConnection(array $settings): array
    {
        if (!self::providerKeyConfigured($settings['provider'])) {
            return ['ok' => false, 'message' => 'no_key'];
        }
        $reply = self::complete('Reply with one word.', 'Say OK.', 10, ['enabled' => true] + $settings);

        return $reply ? ['ok' => true, 'message' => 'ok'] : ['ok' => false, 'message' => 'failed'];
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
