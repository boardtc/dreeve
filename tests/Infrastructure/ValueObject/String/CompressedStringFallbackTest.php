<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\ValueObject\String;

use App\Infrastructure\Exception\CorruptedData;
use App\Infrastructure\ValueObject\String\CompressedString;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Shared-hosting fork: CompressedString writes gzip when the zstd extension is missing, and reads both formats.
 *
 * Tests that depend on whether ext-zstd is installed are grouped instead of skipped, because Dreeve's
 * phpunit.xml.dist sets failOnSkipped. The php85 workflow runs this class twice:
 * without zstd (excluding group "requires-zstd") and with zstd (excluding group "requires-no-zstd").
 */
#[CoversClass(CompressedString::class)]
final class CompressedStringFallbackTest extends TestCase
{
    private const string GZIP_MAGIC = "\x1F\x8B";
    private const string ZSTD_MAGIC = "\x28\xB5\x2F\xFD";

    /**
     * @return iterable<string, array{string}>
     */
    public static function payloads(): iterable
    {
        yield 'activity json' => ['{"activity":{"id":12345,"streams":{"heartrate":[140,145,150]}}}'];
        yield 'empty string' => [''];
        yield 'unicode' => ['Ráth Bhilibín 5k · 🏃 · Δt=26:03'];
        yield 'binary bytes' => ["\x00\x01\x02\xFF\xFE".str_repeat("\x00", 64)];
        yield 'large stream' => [json_encode(['latlng' => array_fill(0, 20_000, [53.4239, -7.9407])], JSON_THROW_ON_ERROR)];
    }

    #[DataProvider('payloads')]
    public function testItRoundTripsWhateverCompressionIsAvailable(string $payload): void
    {
        $this->assertSame($payload, CompressedString::fromUncompressed($payload)->uncompress());
    }

    #[DataProvider('payloads')]
    public function testItReadsGzipDataRegardlessOfZstd(string $payload): void
    {
        $compressed = CompressedString::fromCompressed((string) gzencode($payload));

        $this->assertSame($payload, $compressed->uncompress());
    }

    #[DataProvider('payloads')]
    #[Group('requires-no-zstd')]
    public function testItWritesGzipWhenZstdIsMissing(string $payload): void
    {
        $compressed = CompressedString::fromUncompressed($payload);

        $this->assertStringStartsWith(self::GZIP_MAGIC, (string) $compressed);
        $this->assertSame($payload, (string) gzdecode((string) $compressed));
    }

    #[DataProvider('payloads')]
    #[Group('requires-zstd')]
    public function testItStillWritesZstdWhenZstdIsInstalled(string $payload): void
    {
        $compressed = CompressedString::fromUncompressed($payload);

        $this->assertStringStartsWith(self::ZSTD_MAGIC, (string) $compressed);
        $this->assertSame($payload, zstd_uncompress((string) $compressed));
    }

    #[Group('requires-zstd')]
    public function testItReadsZstdAndGzipSideBySide(): void
    {
        $zstd = CompressedString::fromCompressed((string) zstd_compress('written by official Dreeve'));
        $gzip = CompressedString::fromCompressed((string) gzencode('written on shared hosting'));

        $this->assertSame('written by official Dreeve', $zstd->uncompress());
        $this->assertSame('written on shared hosting', $gzip->uncompress());
    }

    #[Group('requires-no-zstd')]
    public function testItExplainsWhenZstdDataCannotBeReadWithoutTheExtension(): void
    {
        $this->expectExceptionObject(new CorruptedData('This data is zstd-compressed, but the zstd PHP extension is not installed.'));

        CompressedString::fromCompressed(self::ZSTD_MAGIC.'rest-of-a-zstd-frame')->uncompress();
    }

    public function testItReportsCorruptGzipDataAsCorrupted(): void
    {
        $this->expectException(CorruptedData::class);

        CompressedString::fromCompressed(self::GZIP_MAGIC.'not-really-gzip')->uncompress();
    }
}
