<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Support;

final class LogTruncate
{
    /**
     * Parse a size string (e.g. "10MB", "1GB", "500KB") to bytes. Returns null if invalid.
     */
    public function parseSizeToBytes(string $value): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(\d+(?:\.\d+)?)\s*([KMGTP]?B?)$/i', $value, $m)) {
            $num = (float) $m[1];
            $unit = strtoupper($m[2]);
            $mult = match ($unit) {
                'B', '' => 1,
                'KB', 'K' => 1024,
                'MB', 'M' => 1024 * 1024,
                'GB', 'G' => 1024 * 1024 * 1024,
                'TB', 'T' => 1024 * 1024 * 1024 * 1024,
                'PB', 'P' => 1024 * 1024 * 1024 * 1024 * 1024,
                default => null,
            };
            if ($mult !== null && $num >= 0) {
                return (int) round($num * $mult);
            }
        }

        return null;
    }

    public function autoTruncateMaxBytes(): ?int
    {
        $raw = config('context-logging-filament-ui.auto_truncate_max', '10MB');
        if (is_int($raw) || is_float($raw)) {
            return (int) $raw > 0 ? (int) $raw : null;
        }
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        return $this->parseSizeToBytes($raw);
    }

    /**
     * Truncate the log file to half its size, keeping the most recent half.
     * Returns new size in bytes or null on failure.
     */
    public function truncateLogFileToHalf(string $file, int $currentSize): ?int
    {
        $half = (int) floor($currentSize / 2);
        if ($half <= 0) {
            return 0;
        }

        $r = fopen($file, 'rb');
        if ($r === false) {
            return null;
        }
        if (fseek($r, $currentSize - $half, SEEK_SET) !== 0) {
            fclose($r);

            return null;
        }
        $content = stream_get_contents($r);
        fclose($r);
        if ($content === false || strlen($content) !== $half) {
            return null;
        }

        $w = fopen($file, 'wb');
        if ($w === false) {
            return null;
        }
        $written = fwrite($w, $content);
        fclose($w);
        if ($written !== $half) {
            return null;
        }

        clearstatcache(true, $file);

        return $half;
    }

    /**
     * @param  list<string>  $paths
     * @return array{truncated: list<array<string, mixed>>, skipped: list<array<string, mixed>>, failed: list<array<string, mixed>>, max_bytes: int}
     */
    public function autoTruncatePaths(array $paths, ?int $maxBytes = null): array
    {
        $maxBytes ??= $this->autoTruncateMaxBytes();
        if ($maxBytes === null || $maxBytes <= 0) {
            return [
                'truncated' => [],
                'skipped' => [],
                'failed' => [['path' => '', 'error' => 'Auto-truncate max size is not configured']],
                'max_bytes' => 0,
            ];
        }

        $truncated = [];
        $skipped = [];
        $failed = [];

        foreach ($paths as $path) {
            if (! is_file($path)) {
                $failed[] = ['path' => $path, 'error' => 'File does not exist'];
                continue;
            }

            if (! is_writable($path)) {
                $failed[] = ['path' => $path, 'error' => 'File is not writable'];
                continue;
            }

            clearstatcache(true, $path);
            $before = filesize($path);
            if ($before === false) {
                $failed[] = ['path' => $path, 'error' => 'Could not read file size'];
                continue;
            }

            if ($before < $maxBytes) {
                $skipped[] = [
                    'path' => $path,
                    'bytes' => $before,
                    'reason' => 'under_threshold',
                ];
                continue;
            }

            $after = $this->truncateLogFileToHalf($path, $before);
            if ($after === null) {
                $failed[] = ['path' => $path, 'error' => 'Failed to truncate to half'];
                continue;
            }

            $truncated[] = [
                'path' => $path,
                'bytes_before' => $before,
                'bytes_after' => $after,
            ];
        }

        return [
            'truncated' => $truncated,
            'skipped' => $skipped,
            'failed' => $failed,
            'max_bytes' => $maxBytes,
        ];
    }
}
