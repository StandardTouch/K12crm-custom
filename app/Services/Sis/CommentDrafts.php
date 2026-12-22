<?php

namespace App\Services\Sis;

use App\Models\Sis\ClassGroup;
use App\Models\Sis\ReportCard;
use App\Models\Sis\TermResult;
use App\Models\Student;
use App\Models\User;
use App\Services\Ai;
use Illuminate\Validation\ValidationException;

/**
 * Draft comments for report cards, written by the Ai service when the school allows it, else from a fixed sentence.
 *
 * What the model is given is deliberately small: the student's first name, the subject, the band, the effort and the
 * attendance percentage. No IDs, no surname, no student number, no notes. The draft is only a suggestion: staff edit
 * it and save it, and nothing is stored until they do. Each draft request is logged in the SIS audit log.
 */
class CommentDrafts
{
    /** The fields a draft may use. Tests check this list. */
    public const FIELDS = ['first_name', 'subject', 'band', 'effort', 'attendance_percent'];

    /**
     * English and Arabic drafts for one subject (ClassGroup) or the homeroom comment (null).
     *
     * @return array{en: string, ar: string, source: string}
     */
    public static function draft(ReportCard $card, ?ClassGroup $group, User $by): array
    {
        Sis::assertEnabled();
        if (! Ai::feature('sis_report_comments')) {
            throw ValidationException::withMessages(['ai' => __('sis_reports.ai_off')]);
        }

        $facts = self::facts($card, $group);
        $source = 'template';
        $drafts = null;

        $reply = Ai::complete(
            'You write short, warm school report comments for a parent. Use only the facts you are given. '
            .'Do not invent results. Reply with JSON only: {"en": "...", "ar": "..."}, one or two sentences each.',
            json_encode($facts, JSON_UNESCAPED_UNICODE),
            220,
        );
        if (is_string($reply)) {
            $parsed = json_decode(trim((string) preg_replace('/^```(?:json)?|```$/m', '', $reply)), true);
            if (is_array($parsed) && filled($parsed['en'] ?? null) && filled($parsed['ar'] ?? null)) {
                $drafts = ['en' => trim((string) $parsed['en']), 'ar' => trim((string) $parsed['ar'])];
                $source = 'ai';
            }
        }

        $drafts ??= self::fallback($facts, $group?->course?->subject?->name_ar, $card->student?->gender);

        if ($group === null) {
            // The homeroom comment also gets one attendance sentence (AI when sis_attendance_summary is on).
            $attendance = ReportCards::attendance($card->student, $card->period);
            $sentence = self::attendanceSentence($card->student, $attendance);
            if ($sentence !== null && $facts['attendance_percent'] !== null) {
                if (! str_contains($drafts['en'], 'Attendance')) {
                    $drafts['en'] = trim($drafts['en'].' '.$sentence['en']);
                }
                if (! str_contains($drafts['ar'], 'نسبة الحضور')) {
                    $drafts['ar'] = trim($drafts['ar'].' '.$sentence['ar']);
                }
            }
        }

        SisAudit::record('sis.ai.comment_draft', $card, null, [
            'source' => $source, 'class_group_id' => $group?->id, 'fields' => array_keys($facts),
        ], 'ai', $by);

        return $drafts + ['source' => $source];
    }

    /** The only facts that leave the school: see FIELDS. */
    public static function facts(ReportCard $card, ?ClassGroup $group): array
    {
        $card->loadMissing('student', 'period');
        $student = $card->student;
        $result = $group
            ? TermResult::where('student_id', $student->id)->where('class_group_id', $group->id)
                ->where('grading_period_id', $card->grading_period_id)->first()
            : null;
        $attendance = ReportCards::attendance($student, $card->period);

        return [
            'first_name' => $student->preferred_name ?: $student->first_name,
            'subject' => $group?->course?->subject?->name_en,
            'band' => $result?->band,
            'effort' => $card->data['homeroom']['effort'] ?? null,
            'attendance_percent' => $attendance['percent'],
        ];
    }

    /** Canned sentences when the model is off or fails. Fills in only what is known. */
    public static function fallback(array $facts, ?string $subjectAr = null, ?string $gender = null): array
    {
        $g = is_string($gender) && str_starts_with(strtolower($gender), 'f') ? '_f' : '_m';
        $say = function (string $locale, string $suffix, ?string $subject) use ($facts): string {
            $name = $facts['first_name'] ?? '';
            if (! $subject) {
                return trim(__('sis_reports.fallback.general'.$suffix, ['name' => $name], $locale));
            }
            $band = $facts['band'] ? __('sis_reports.fallback.band'.$suffix, ['band' => $facts['band']], $locale) : '.';

            return trim(__('sis_reports.fallback.subject'.$suffix, ['name' => $name, 'subject' => $subject], $locale).$band);
        };

        return [
            'en' => $say('en', '', $facts['subject']),
            'ar' => $say('ar', $g, $facts['subject'] ? ($subjectAr ?: $facts['subject']) : null),
        ];
    }

    /**
     * One sentence on attendance for the homeroom comment. Uses the AI only when sis_attendance_summary is on,
     * and then only for the English sentence.
     *
     * @return ?array{en: string, ar: string}
     */
    public static function attendanceSentence(Student $student, array $attendance): ?array
    {
        if ($attendance['percent'] === null) {
            return null;
        }
        $canned = fn (string $locale) => __('sis_reports.attendance_sentence', ['percent' => $attendance['percent']], $locale);
        $out = ['en' => $canned('en'), 'ar' => $canned('ar')];
        if (! Ai::feature('sis_attendance_summary')) {
            return $out;
        }
        $reply = Ai::complete(
            'Write one short, neutral sentence about attendance for a parent. Use only the number given.',
            json_encode(['attendance_percent' => $attendance['percent']]),
            60,
        );
        if (is_string($reply) && trim($reply) !== '') {
            $out['en'] = trim($reply);
        }

        return $out;
    }
}
