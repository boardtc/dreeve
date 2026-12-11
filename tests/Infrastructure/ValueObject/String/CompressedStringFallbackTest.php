<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\ValueObject\String;

use App\Infrastructure\Exception\CorruptedData;
use App\Infrastructure\ValueObject\String\CompressedString;
use PHPUnit\Framework\TestCase;

/**
 * Shared-hosting fork: CompressedString falls back to gzip when the zstd extension is missing,
 * and reads both formats. The php85 workflow runs this file both with and without ext-zstd.
 */
class CompressedStringFallbackTest extends TestCase
{
    private const string GZIP_MAGIC = "\x1F\x8B";
    private const string ZSTD_MAGIC = "\x28\xB5\x2F\xFD";
    private const string PAYLOAD = '{"activity":{"id":12345,"streams":{"heartrate":[140,145,150]}}}';

    public function testReadsGzipDataWithOrWithoutZstd(): void
    {
        $compressed = CompressedString::fromCompressed((string) gzencode(self::PAYLOAD));

        $this->assertSame(self::PAYLOAD, $compressed->uncompress());
    }

    public function testWritesGzipWhenZstdIsMissing(): void
    {
        if (function_exists('zstd_compress')) {
            $this->markTestSkipped('Only applies when the zstd extension is not installed.');
        }

        $compressed = CompressedString::fromUncompressed(self::PAYLOAD);

        $this->assertStringStartsWith(self::GZIP_MAGIC, (string) $compressed);
        $this->assertSame(self::PAYLOAD, $compressed->uncompress());
    }

    public function testStillWritesZstdWhenZstdIsInstalled(): void
    {
        if (!function_exists('zstd_compress')) {
            $this->markTestSkipped('Only applies when the zstd extension is installed.');
        }

        $compressed = CompressedString::fromUncompressed(self::PAYLOAD);

        $this->assertStringStartsWith(self::ZSTD_MAGIC, (string) $compressed);
        $this->assertSame(self::PAYLOAD, $compressed->uncompress());
    }

    public function testZstdDataWithoutTheExtensionGivesAClearError(): void
    {
        if (function_exists('zstd_uncompress')) {
            $this->markTestSkipped('Only applies when the zstd extension is not installed.');
        }

        $this->expectExceptionObject(new CorruptedData('This data is zstd-compressed, but the zstd PHP extension is not installed.'));

        CompressedString::fromCompressed(self::ZSTD_MAGIC.'rest-of-a-zstd-frame')->uncompress();
    }

    public function testCorruptGzipDataIsReportedAsCorrupted(): void
    {
        $this->expectException(CorruptedData::class);

        CompressedString::fromCompressed(self::GZIP_MAGIC.'not-really-gzip')->uncompress();
    }
}
