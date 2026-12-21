<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

final class IdentityDocumentFile
{
    /**
     * @return array{mime_type: string, extension: string}|null
     */
    public static function inspect(UploadedFile $file): ?array
    {
        $path = $file->getRealPath();

        if (! $file->isValid() || ! is_string($path)) {
            return null;
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        if ($mime === 'image/jpeg' || $mime === 'image/png') {
            $image = @getimagesize($path);

            if ($image === false || $image['mime'] !== $mime) {
                return null;
            }

            return [
                'mime_type' => $mime,
                'extension' => $mime === 'image/jpeg' ? 'jpg' : 'png',
            ];
        }

        if ($mime !== 'application/pdf') {
            return null;
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return null;
        }

        $header = fread($handle, 5);
        fclose($handle);

        return $header === '%PDF-'
            ? ['mime_type' => $mime, 'extension' => 'pdf']
            : null;
    }
}
