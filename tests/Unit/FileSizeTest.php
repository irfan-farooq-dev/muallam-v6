<?php

namespace Tests\Unit;

use App\Support\FileSize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FileSizeTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function sizes(): array
    {
        return [
            'zero' => [0, '0 B'],
            'bytes' => [512, '512 B'],
            'one kilobyte' => [1024, '1.0 KB'],
            'kilobytes' => [307200, '300.0 KB'],
            'megabytes' => [1572864, '1.5 MB'],
            'twenty megabytes' => [20 * 1024 * 1024, '20.0 MB'],
            'gigabytes' => [3 * 1024 ** 3, '3.0 GB'],
            'negative is treated as zero' => [-5, '0 B'],
        ];
    }

    #[DataProvider('sizes')]
    public function test_sizes_are_readable(int $bytes, string $expected): void
    {
        $this->assertSame($expected, FileSize::readable($bytes));
    }
}
