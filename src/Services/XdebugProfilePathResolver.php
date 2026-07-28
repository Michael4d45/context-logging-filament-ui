<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Services;

use RuntimeException;

/**
 * Resolves cachegrind paths logged by monitored apps onto the explorer host filesystem.
 */
final class XdebugProfilePathResolver
{
    /**
     * @param  array<string, mixed>  $appConfig
     */
    public function resolve(array $appConfig, ?string $loggedPath, string $profileId): string
    {
        $candidates = [];

        if ($loggedPath !== null && $loggedPath !== '') {
            $candidates[] = $this->mapPath($appConfig, $loggedPath);
        }

        $outputDir = $this->hostOutputDir($appConfig);
        if ($outputDir !== null) {
            $candidates[] = rtrim($outputDir, '/').'/'.ltrim($profileId, '/');
        }

        $seen = [];
        foreach ($candidates as $candidate) {
            if (isset($seen[$candidate])) {
                continue;
            }
            $seen[$candidate] = true;

            $resolved = realpath($candidate);
            if ($resolved !== false && is_file($resolved) && is_readable($resolved)) {
                return $resolved;
            }
        }

        throw new RuntimeException('Cachegrind profile file is not readable on the explorer host');
    }

    /**
     * @param  array<string, mixed>  $appConfig
     */
    private function mapPath(array $appConfig, string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $containerDir = rtrim((string) ($appConfig['xdebug_container_output_dir'] ?? '/tmp'), '/');
        $hostDir = $this->hostOutputDir($appConfig);

        if ($hostDir !== null && $containerDir !== '' && ($path === $containerDir || str_starts_with($path, $containerDir.'/'))) {
            return rtrim($hostDir, '/').substr($path, strlen($containerDir));
        }

        return $path;
    }

    /**
     * @param  array<string, mixed>  $appConfig
     */
    private function hostOutputDir(array $appConfig): ?string
    {
        $dir = $appConfig['xdebug_output_dir'] ?? null;
        if (! is_string($dir) || trim($dir) === '') {
            return null;
        }

        $resolved = realpath(trim($dir));
        if ($resolved === false || ! is_dir($resolved)) {
            return null;
        }

        return $resolved;
    }
}
