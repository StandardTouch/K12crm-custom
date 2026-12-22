<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\ReferenceRequest;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Confidential references. Staff send a referee a link (no login). The referee answers a short form and
 * may upload a letter. The letter is a confidential document: only documents.view_confidential sees it,
 * and parents never do. The link works for 21 days. A reminder goes once, after 5 days.
 */
class References
{
    public const LINK_DAYS = 21;

    public const REMIND_AFTER_DAYS = 5;

    public const LETTER_TYPE = 'Reference letter';

    /** The questions every referee is asked. Text is in English; the page shows the Arabic line too. */
    public const QUESTIONS = [
        ['key' => 'relationship', 'en' => 'How do you know the student, and for how long?', 'ar' => 'كيف تعرف الطالب ومنذ متى؟'],
        ['key' => 'strengths', 'en' => 'What are the student’s main strengths?', 'ar' => 'ما أبرز نقاط قوة الطالب؟'],
        ['key' => 'support', 'en' => 'What support would the student need in a new school?', 'ar' => 'ما الدعم الذي يحتاجه الطالب في مدرسة جديدة؟'],
        ['key' => 'recommend', 'en' => 'Would you recommend a place for this student? Please say why.', 'ar' => 'هل توصي بقبول هذا الطالب؟ يرجى ذكر السبب.'],
    ];

    /** The questions this school asks referees: its own list from the form builder, or the defaults. */
    public static function questions(): array
    {
        $own = Tenant::school()?->setting('reference_questions', []) ?? [];

        return $own ? array_values($own) : self::QUESTIONS;
    }

    /**
     * Saves the school's list. Each question keeps a stable key made from its English text, so answers
     * already given still match. The list is copied onto each request when it is sent.
     * @param  list<array{en: string, ar: ?string}>  $questions
     */
    public static function saveQuestions(array $questions): array
    {
        $clean = collect($questions)->map(fn ($q) => [
            'key' => 'q_'.substr(md5(trim((string) $q['en'])), 0, 8),
            'en' => trim((string) $q['en']),
            'ar' => trim((string) ($q['ar'] ?? '')),
        ])->unique('key')->values()->all();

        $school = Tenant::school();
        $school->update(['settings' => array_replace($school->settings ?? [], ['reference_questions' => $clean])]);

        return $clean;
    }

    /** @return array{request: ReferenceRequest, link: string} the link is for the email only */
    public static function send(Application $application, string $name, string $email, ?int $userId): array
    {
        $token = Str::random(48);
        $request = ReferenceRequest::create([
            'application_id' => $application->id, 'requested_by' => $userId, 'referee_name' => $name, 'referee_email' => $email,
            'token_hash' => hash('sha256', $token), 'questions' => self::questions(),
            'sent_at' => now(), 'expires_at' => now()->addDays(self::LINK_DAYS),
        ]);

        $link = url('/s/'.Tenant::school()->slug.'/references/'.$token);
        $body = "Dear {$name},\n\nWe would be grateful for a short reference for a student applying to ".Tenant::school()->name.".\n\n"
            ."Please answer here (it takes about five minutes, and the link works for ".self::LINK_DAYS." days):\n{$link}\n\nThank you.";
        Messaging::send('email', $application, $email, 'Reference request', $body, 'reference:'.$request->id.':sent', $userId, purpose: Messaging::TRANSACTIONAL);

        return ['request' => $request, 'link' => $link];
    }

    /** Finds an open request by its link token, within the current school. */
    public static function find(string $token): ?ReferenceRequest
    {
        return ReferenceRequest::where('token_hash', hash('sha256', $token))
            ->where('status', 'Sent')->where('expires_at', '>', now())->first();
    }

    /** @param array<string, string> $answers */
    public static function submit(ReferenceRequest $request, array $answers, ?\Illuminate\Http\UploadedFile $letter): ReferenceRequest
    {
        $missing = [];
        foreach ($request->questions as $q) {
            if (trim((string) ($answers[$q['key']] ?? '')) === '') {
                $missing[] = $q['key'];
            }
        }
        if ($missing) {
            throw ValidationException::withMessages(['answers' => __('ui.references.please_answer_every_question')]);
        }

        return DB::transaction(function () use ($request, $answers, $letter) {
            $documentId = null;
            if ($letter) {
                $type = DocumentType::firstOrCreate(['name' => self::LETTER_TYPE], ['is_confidential' => true]);
                $path = $letter->store('documents/'.Tenant::id(), 'local');
                $documentId = Document::create([
                    'application_id' => $request->application_id, 'document_type_id' => $type->id,
                    'file_name' => $letter->getClientOriginalName(), 'storage_path' => $path, 'status' => 'Verified',
                ])->id;
            }

            $request->update([
                'answers' => array_intersect_key($answers, array_flip(array_column($request->questions, 'key'))),
                'letter_document_id' => $documentId, 'status' => 'Submitted', 'submitted_at' => now(),
            ]);
            // The activity records that a reference arrived, not what it says.
            Activities::log($request->application, 'system', "Reference received from {$request->referee_name}.");

            return $request;
        });
    }

    /** Sends the one reminder for requests still open after 5 days. @return int reminders sent */
    public static function remind(?\Carbon\Carbon $now = null): int
    {
        $now = ($now ?? now())->copy();
        $sent = 0;
        $due = ReferenceRequest::with('application')->where('status', 'Sent')->whereNull('reminded_at')
            ->where('sent_at', '<=', $now->copy()->subDays(self::REMIND_AFTER_DAYS))->where('expires_at', '>', $now)->get();

        foreach ($due as $request) {
            $body = "Dear {$request->referee_name},\n\nA gentle reminder: the reference for a student is still waiting. The link from our earlier email still works until "
                .$request->expires_at->format('d M Y').".\n\nThank you.";
            Messaging::send('email', $request->application, $request->referee_email, 'Reminder: reference request', $body, 'reference:'.$request->id.':reminder', purpose: Messaging::TRANSACTIONAL);
            $request->update(['reminded_at' => $now]);
            $sent++;
        }

        return $sent;
    }
}
