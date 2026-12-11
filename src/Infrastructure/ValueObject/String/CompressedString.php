<?php

declare(strict_types=1);

namespace App\Infrastructure\ValueObject\String;

use App\Infrastructure\Exception\CorruptedData;

final readonly class CompressedString implements \Stringable
{
    private const int DEFAULT_ZSTD_LEVEL = 3;
    private const int DEFAULT_GZIP_LEVEL = 6;
    private const string ZSTD_MAGIC = "\x28\xB5\x2F\xFD";
    private const string GZIP_MAGIC = "\x1F\x8B";

    private function __construct(
        private string $compressedValue,
    ) {
    }

    public static function fromUncompressed(string $value): self
    {
        // Fork: fall back to gzip on hosts without the zstd extension (e.g. cPanel/CloudLinux).
        $compressed = function_exists('zstd_compress')
            ? @zstd_compress($value, self::DEFAULT_ZSTD_LEVEL)
            : gzencode($value, self::DEFAULT_GZIP_LEVEL);
        if (false === $compressed) {
            throw new \RuntimeException('Compression failed'); // @codeCoverageIgnore
        }

        return new self($compressed);
    }

    public static function fromCompressed(string $value): self
    {
        return new self($value);
    }

    public function uncompress(): string
    {
        // Fork: read whichever format the value was written in, so zstd and gzip data can coexist.
        $uncompressed = match (true) {
            str_starts_with($this->compressedValue, self::GZIP_MAGIC) => @gzdecode($this->compressedValue),
            function_exists('zstd_uncompress') => @zstd_uncompress($this->compressedValue),
            str_starts_with($this->compressedValue, self::ZSTD_MAGIC) => throw new CorruptedData('This data is zstd-compressed, but the zstd PHP extension is not installed.'),
            default => false,
        };
        if (false === $uncompressed) {
            throw new CorruptedData('ZSTD decompression failed. This is usually caused by corrupted activity data.
Please see the troubleshooting guide for steps to resolve the issue: https://docs.dreeve.app/troubleshooting/import-build-fails/ for more information.');
        }

        return $uncompressed;
    }

    public function __toString(): string
    {
        return $this->compressedValue;
    }
}
