<?php

declare(strict_types=1);

use Michael4d45\ContextLoggingFilamentUi\Services\XdebugProfilePathResolver;
use PHPUnit\Framework\TestCase;

final class XdebugProfilePathResolverTest extends TestCase
{
    public function test_it_maps_container_cachegrind_paths_to_host_output_dir(): void
    {
        $hostDir = sys_get_temp_dir().'/xdebug-explorer-'.uniqid('', true);
        mkdir($hostDir, 0777, true);
        $profilePath = $hostDir.'/cachegrind.out.123';
        file_put_contents($profilePath, 'summary: 1');

        try {
            $resolved = (new XdebugProfilePathResolver)->resolve(
                [
                    'xdebug_output_dir' => $hostDir,
                    'xdebug_container_output_dir' => '/tmp',
                ],
                '/tmp/cachegrind.out.123',
                'cachegrind.out.123',
            );

            self::assertSame(realpath($profilePath), $resolved);
        } finally {
            @unlink($profilePath);
            @rmdir($hostDir);
        }
    }
}
