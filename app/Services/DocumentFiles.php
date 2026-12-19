<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Reads uploaded application documents for staff: a preview in the browser and a ZIP of one
 * application's files. Confidential documents need documents.view_confidential.
 */
class DocumentFiles
{
    public static function visibleTo(?object $user, Document $document): bool
    {
        if ($document->storage_path === null) {
            return false;
        }
        if ($document->documentType?->is_confidential) {
            return (bool) $user?->can('documents.view_confidential');
        }

        return true;
    }

    public static function preview(Document $document): BinaryFileResponse|StreamedResponse
    {
        $disk = Storage::disk('local');

        return $disk->response($document->storage_path, $document->file_name, [
            'Content-Disposition' => 'inline; filename="'.addslashes($document->file_name).'"',
        ]);
    }

    /** Builds a ZIP of the application's visible files. Returns the temporary path and the file name. */
    public static function zip(Application $application, ?object $user): array
    {
        $docs = Document::with('documentType')->where('application_id', $application->id)->get()
            ->filter(fn (Document $d) => self::visibleTo($user, $d));

        $zip = new \ZipArchive();
        $tmp = tempnam(sys_get_temp_dir(), 'docs');
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not create the ZIP file.');
        }

        $disk = Storage::disk('local');
        $used = [];
        foreach ($docs as $doc) {
            if (! $disk->exists($doc->storage_path)) {
                continue;
            }
            $name = self::safeName($doc->documentType->name.' - '.$doc->file_name);
            if (isset($used[$name])) {
                $name = $doc->id.' '.$name;
            }
            $used[$name] = true;
            $zip->addFromString($name, $disk->get($doc->storage_path));
        }
        $zip->close();

        return [$tmp, $application->student->fullName().' documents.zip'];
    }

    private static function safeName(string $name): string
    {
        return preg_replace('/[\\\\\/:*?"<>|]+/', '-', $name) ?: 'document';
    }
}
