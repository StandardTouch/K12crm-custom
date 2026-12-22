<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ApplicationForm;
use App\Models\SensitiveAccessLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * One PDF per application: a cover sheet, every answer grouped by form step, and each image document
 * embedded after it. PDF documents are listed, not merged (the merge library is not installed), and
 * they are in the application ZIP instead. Sensitive answers are masked unless the user holds
 * students.view_sensitive, and each unmasked one is logged.
 */
class ApplicationExport
{
    public const IMAGE_TYPES = ['image/jpeg' => 'jpeg', 'image/png' => 'png'];

    /** @return array<string, mixed> data for the view */
    public static function data(Application $application, ?User $user, ?string $ip = null): array
    {
        $form = $application->form ?? ApplicationForm::where('audience', 'parent')->where('status', 'published')->latest('version')->first();
        $sensitive = SensitiveAccess::fields($application);
        $canSee = (bool) $user?->can(SensitiveAccess::PERMISSION);
        $answers = $application->answers ?? [];

        $steps = [];
        $seen = [];
        foreach ($form?->schema['steps'] ?? [] as $step) {
            $rows = [];
            foreach ($step['fields'] ?? [] as $field) {
                $key = $field['key'];
                $seen[$key] = true;
                if (! array_key_exists($key, $answers)) {
                    continue;
                }
                $rows[] = [
                    'label' => \App\Support\FormText::label($field) ?: $key,
                    'value' => self::value($application, $key, $answers[$key], isset($sensitive[$key]), $canSee, $ip),
                ];
            }
            if ($rows) {
                $steps[] = ['title' => \App\Support\FormText::stepTitle($step) ?: ($step['label'] ?? ''), 'rows' => $rows];
            }
        }
        // Answers that no current form step lists still belong in the file.
        $rest = [];
        foreach ($answers as $key => $value) {
            if (! isset($seen[$key])) {
                $rest[] = ['label' => $key, 'value' => self::value($application, $key, $value, isset($sensitive[$key]), $canSee, $ip)];
            }
        }
        if ($rest) {
            $steps[] = ['title' => '', 'rows' => $rest];
        }

        $documents = [];
        $pdfs = [];
        $listed = [];
        foreach ($application->documents()->with('documentType')->get() as $doc) {
            if ($doc->documentType?->is_confidential && ! $user?->can('documents.view_confidential')) {
                $listed[] = ['name' => $doc->documentType->name, 'note' => 'Not included: confidential'];
                continue;
            }
            if (! $doc->storage_path || ! Storage::disk('local')->exists($doc->storage_path)) {
                $listed[] = ['name' => $doc->documentType->name, 'note' => 'No file uploaded'];
                continue;
            }
            $mime = Storage::disk('local')->mimeType($doc->storage_path);
            if (isset(self::IMAGE_TYPES[$mime])) {
                $bytes = Storage::disk('local')->get($doc->storage_path);
                $documents[] = [
                    'name' => $doc->documentType->name, 'file' => $doc->file_name,
                    'src' => 'data:'.$mime.';base64,'.base64_encode($bytes),
                ];
            } else {
                // PDFs are joined after the cover page (see ApplicationPdfMerger), so the cover says where they are.
                $pdfs[] = ['name' => $doc->documentType->name, 'file' => $doc->file_name, 'path' => Storage::disk('local')->path($doc->storage_path)];
                $listed[] = ['name' => $doc->documentType->name, 'note' => 'Added after this page: '.$doc->file_name];
            }
        }

        return [
            'application' => $application->load('student', 'family', 'campus', 'grade'),
            'steps' => $steps,
            'documents' => $documents,
            'pdfs' => $pdfs,
            'listed' => $listed,
            'generated' => now()->format('d M Y H:i'),
        ];
    }

    private static function value(Application $application, string $key, mixed $value, bool $isSensitive, bool $canSee, ?string $ip): string
    {
        if ($isSensitive) {
            if (! $canSee) {
                return '••••••';
            }
            SensitiveAccessLog::create([
                'school_id' => $application->school_id, 'user_id' => Auth::id(),
                'subject_type' => SensitiveAccessLog::SUBJECT_APPLICATION, 'subject_id' => $application->id,
                'field' => mb_substr('export:'.$key, 0, 40), 'ip' => $ip,
            ]);
        }

        return is_array($value) ? implode(', ', array_map('strval', $value)) : (string) ($value ?? '');
    }
}
