<?php

namespace App\Services;

use App\Models\Application;
use App\Models\CorrectionRequest;
use App\Models\Document;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Asks a family to correct fields and re-upload documents. The application moves to Correction
 * requested. The parent can change only the asked fields. Both versions stay on the request.
 */
class CorrectionRequests
{
    public const STAGE = 'Correction requested';

    /** Stages a correction can be asked from. The family's resubmission returns to the stage it came from. */
    public const FROM_STAGES = [
        'Application Submitted', 'Documents Pending', 'Assessment Scheduled', 'Under Review',
        'Admission Approved', 'Offer Sent', 'Offer Accepted', 'Payment Pending', 'Registration Pending',
    ];

    /** Form field keys and labels for the application, in form order. @return list<array{key: string, label: string}> */
    public static function fieldsFor(Application $application): array
    {
        $form = $application->form ?? \App\Models\ApplicationForm::where('audience', 'parent')->where('status', 'published')->latest('version')->first();
        $out = [];
        foreach ($form?->schema['steps'] ?? [] as $step) {
            foreach ($step['fields'] ?? [] as $field) {
                $out[] = ['key' => $field['key'], 'label' => \App\Support\FormText::label($field) ?? $field['key']];
            }
        }

        return $out;
    }

    /** @param list<string> $fields @param list<int> $documentIds */
    public static function open(Application $application, array $fields, array $documentIds, string $note, ?int $userId): CorrectionRequest
    {
        $answers = $application->answers ?? [];
        $known = array_unique(array_merge(array_column(self::fieldsFor($application), 'key'), array_keys($answers)));
        $fields = array_values(array_unique(array_intersect($fields, $known)));
        $documentIds = array_values(array_unique(array_map('intval', $documentIds)));
        if (! $fields && ! $documentIds) {
            throw ValidationException::withMessages(['fields' => __('ui.corrections.pick_at_least_one_field')]);
        }

        $docs = Document::where('application_id', $application->id)->whereIn('id', $documentIds)->get();
        if ($docs->count() !== count($documentIds)) {
            throw ValidationException::withMessages(['documents' => __('ui.corrections.a_document_does_not_belong')]);
        }

        return DB::transaction(function () use ($application, $fields, $docs, $note, $userId, $answers) {
            $request = CorrectionRequest::create([
                'application_id' => $application->id, 'requested_by' => $userId, 'note' => $note, 'fields' => $fields, 'stage_before' => $application->stage,
                'documents' => $docs->mapWithKeys(fn (Document $d) => [$d->id => $d->version])->all(),
                'previous_answers' => array_intersect_key($answers, array_flip($fields)),
            ]);

            // A move the rules do not allow throws here, which also undoes the request row.
            Pipeline::move($application, self::STAGE, $userId, 'Correction requested: '.$note);
            Activities::log($application, 'system', 'Correction requested. '.$note, $userId);

            $m = MessageTemplates::forRecipient('admissions.correction.request', ['application.ref' => $application->ref_no, 'correction.note' => $note], $application->family);
            Messaging::send('whatsapp', $application, $application->family?->primary_phone, $m['subject'], $m['body'], 'correction:'.$request->id.':wa', $userId, purpose: Messaging::TRANSACTIONAL);
            Messaging::send('email', $application, $application->family?->primary_email, $m['subject'], $m['body'], 'correction:'.$request->id.':email', $userId, purpose: Messaging::TRANSACTIONAL);

            return $request;
        });
    }

    public static function openFor(Application $application): ?CorrectionRequest
    {
        return CorrectionRequest::where('application_id', $application->id)->where('status', 'Open')->latest('id')->first();
    }

    /**
     * The parent sends the requested fields. Allowed only when every asked field has an answer and
     * every asked document has a new version since the request.
     */
    public static function resubmit(CorrectionRequest $request, array $newAnswers): CorrectionRequest
    {
        $application = $request->application;
        $missing = [];
        foreach ($request->fields as $key) {
            if (! isset($newAnswers[$key]) || trim((string) $newAnswers[$key]) === '') {
                $missing[] = $key;
            }
        }
        if ($missing) {
            throw ValidationException::withMessages(['answers' => __('ui.corrections.please_answer', ['fields' => implode(', ', $missing)])]);
        }

        $stale = [];
        foreach ($request->documents as $docId => $version) {
            $doc = Document::find($docId);
            if (! $doc || $doc->version <= $version) {
                $stale[] = (string) $docId;
            }
        }
        if ($stale) {
            throw ValidationException::withMessages(['documents' => __('ui.corrections.please_upload_every_document_that')]);
        }

        $sent = array_intersect_key($newAnswers, array_flip($request->fields));

        return DB::transaction(function () use ($request, $application, $sent) {
            $application->update(['answers' => array_merge($application->answers ?? [], $sent)]);
            $request->update(['status' => 'Resubmitted', 'new_answers' => $sent, 'resolved_at' => now()]);

            Pipeline::move($application, $request->stage_before ?: 'Application Submitted', null, 'Parent sent the corrections');
            Activities::log($application, 'system', 'Parent sent the requested corrections.');

            return $request;
        });
    }
}
