<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Tests\Unit;

use Michael4d45\ContextLoggingFilamentUi\Support\LogTruncate;
use PHPUnit\Framework\TestCase;

final class LogTruncateTest extends TestCase
{
    public function test_it_parses_human_sizes(): void
    {
        $truncate = new LogTruncate;

        self::assertSame(10 * 1024 * 1024, $truncate->parseSizeToBytes('10MB'));
        self::assertSame(512 * 1024, $truncate->parseSizeToBytes('512KB'));
        self::assertSame(100, $truncate->parseSizeToBytes('100B'));
        self::assertNull($truncate->parseSizeToBytes('nope'));
    }

    public function test_it_truncates_file_to_half_keeping_the_newest_bytes(): void
    {
        $file = sys_get_temp_dir().'/context-truncate-'.bin2hex(random_bytes(4)).'.log';
        $content = str_repeat('a', 100).str_repeat('b', 100);
        file_put_contents($file, $content);

        try {
            $truncate = new LogTruncate;
            $after = $truncate->truncateLogFileToHalf($file, strlen($content));

            self::assertSame(100, $after);
            self::assertSame(str_repeat('b', 100), file_get_contents($file));
        } finally {
            @unlink($file);
        }
    }

    public function test_auto_truncate_paths_skips_under_threshold(): void
    {
        $file = sys_get_temp_dir().'/context-truncate-skip-'.bin2hex(random_bytes(4)).'.log';
        file_put_contents($file, str_repeat('x', 50));

        try {
            $result = (new LogTruncate)->autoTruncatePaths([$file], 100);

            self::assertSame([], $result['truncated']);
            self::assertCount(1, $result['skipped']);
            self::assertSame('under_threshold', $result['skipped'][0]['reason']);
        } finally {
            @unlink($file);
        }
    }
}
