<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Questionnaire;
use App\Models\QuestionnaireResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * School-built assessment questionnaires. A question has a type: text, long text, number, yes or no,
 * one choice from a list, or a scale from 1 to 5. Answers are checked against the questions when saved.
 */
class Questionnaires
{
    public const TYPES = ['text', 'long_text', 'number', 'yes_no', 'choice', 'scale'];

    /** @param  list<array<string, mixed>>  $questions  @return list<array{key: string, label: string, type: string, required: bool, options: list<string>}> */
    public static function cleanQuestions(array $questions): array
    {
        $out = [];
        $seen = [];
        foreach ($questions as $q) {
            $label = trim((string) ($q['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $key = 'q_'.substr(md5($label), 0, 8);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $options = array_values(array_filter(array_map(fn ($o) => trim((string) $o), (array) ($q['options'] ?? []))));
            $type = in_array($q['type'] ?? '', self::TYPES, true) ? $q['type'] : 'text';
            if ($type === 'choice' && count($options) < 2) {
                throw ValidationException::withMessages(['questions' => __('ui.questionnaire.the_choice_question_needs_at', ['label' => $label])]);
            }
            $out[] = ['key' => $key, 'label' => $label, 'type' => $type, 'required' => (bool) ($q['required'] ?? false), 'options' => $type === 'choice' ? $options : []];
        }
        if (! $out) {
            throw ValidationException::withMessages(['questions' => __('ui.questionnaire.add_at_least_one_question')]);
        }

        return $out;
    }

    /** @return array<string, mixed> the answers that match the questions, checked for type and required */
    public static function checkAnswers(Questionnaire $questionnaire, array $answers): array
    {
        $clean = [];
        $errors = [];
        foreach ($questionnaire->questions as $q) {
            $value = $answers[$q['key']] ?? null;
            $text = is_scalar($value) ? trim((string) $value) : '';
            if ($text === '') {
                if ($q['required']) {
                    $errors[$q['key']] = "{$q['label']} is required.";
                }

                continue;
            }
            $ok = match ($q['type']) {
                'number' => is_numeric($text),
                'yes_no' => in_array(strtolower($text), ['yes', 'no'], true),
                'choice' => in_array($text, $q['options'], true),
                'scale' => ctype_digit($text) && (int) $text >= 1 && (int) $text <= 5,
                default => true,
            };
            if (! $ok) {
                $errors[$q['key']] = "{$q['label']} has an answer that is not allowed.";

                continue;
            }
            $clean[$q['key']] = $q['type'] === 'yes_no' ? strtolower($text) : $text;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    /** Saves the answers for one applicant. A second save replaces the first. */
    public static function record(Questionnaire $questionnaire, Application $application, array $answers, ?int $userId): QuestionnaireResponse
    {
        if ($questionnaire->status !== 'Published') {
            throw ValidationException::withMessages(['questionnaire' => __('ui.questionnaire.publish_the_questionnaire_before_recording')]);
        }
        $clean = self::checkAnswers($questionnaire, $answers);

        return QuestionnaireResponse::updateOrCreate(
            ['questionnaire_id' => $questionnaire->id, 'application_id' => $application->id],
            ['answers' => $clean, 'recorded_by' => $userId],
        );
    }

    public static function slug(string $name): string
    {
        return Str::limit(Str::slug($name), 60, '');
    }
}
