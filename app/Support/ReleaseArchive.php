<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Unpacks a release.zip uploaded by the deploy workflow over the app folder.
 * Server-only paths (.env, storage, uploaded logos) are never written, and
 * any entry that tries to leave the app folder is refused before anything
 * is written.
 */
class ReleaseArchive
{
    /** Top-level paths and folders the release must never overwrite. */
    private const PROTECTED = ['.env', 'storage/', 'public/uploads/'];

    public static function extract(string $zipPath, string $targetDir): int
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('The release archive could not be opened.');
        }

        try {
            // Check every name first, so a bad entry stops the whole release.
            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if (str_starts_with($name, '/') || str_contains($name, '../') || str_contains($name, "\0") || preg_match('/^[A-Za-z]:/', $name)) {
                    throw new RuntimeException('The release archive has an unsafe path.');
                }
                if (self::isProtected($name) || str_ends_with($name, '/')) {
                    continue;
                }
                $entries[] = $name;
            }

            $written = 0;
            foreach ($entries as $name) {
                $destination = rtrim($targetDir, '/').'/'.$name;
                if (! is_dir(dirname($destination))) {
                    mkdir(dirname($destination), 0755, true);
                }
                $contents = $zip->getFromName($name);
                if ($contents === false || file_put_contents($destination, $contents) === false) {
                    throw new RuntimeException('A file in the release could not be written.');
                }
                $written++;
            }

            return $written;
        } finally {
            $zip->close();
        }
    }

    public static function isProtected(string $name): bool
    {
        foreach (self::PROTECTED as $prefix) {
            if ($name === rtrim($prefix, '/') || str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
