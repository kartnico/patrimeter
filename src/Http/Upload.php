<?php

declare(strict_types=1);

namespace Patrimeter\Http;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/** File sent with a form. */
final class Upload
{
    /** Its content; null without a file, after a failed upload or beyond the size allowed. */
    public static function content(?UploadedFile $file, int $maxBytes): ?string
    {
        return $file !== null && $file->isValid() && $file->getSize() <= $maxBytes ? $file->getContent() : null;
    }
}
