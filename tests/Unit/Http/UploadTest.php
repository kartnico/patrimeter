<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Http;

use Patrimeter\Http\Upload;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class UploadTest extends TestCase
{
    private string $path = '';

    #[\Override]
    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($this->path, 'content');
    }

    #[\Override]
    protected function tearDown(): void
    {
        unlink($this->path);
    }

    public function testContentOfAValidFileOnly(): void
    {
        self::assertSame('content', Upload::content($this->file(\UPLOAD_ERR_OK), 7));
        self::assertNull(Upload::content($this->file(\UPLOAD_ERR_OK), 6), 'one byte too many');
        self::assertNull(Upload::content($this->file(\UPLOAD_ERR_PARTIAL), 7), 'upload interrupted');
        self::assertNull(Upload::content(null, 7), 'no file chosen');
    }

    private function file(int $error): UploadedFile
    {
        return new UploadedFile($this->path, 'file.json', error: $error, test: true);
    }
}
