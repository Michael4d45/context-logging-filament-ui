<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Support;

final class TraceFilter
{
    /** @var list<string> */
    private const TRACE_IGNORE_PREFIXES = [
        'vendor',
        '_boost/browser-logs',
    ];

    public static function shouldIgnoreFrame(string $frame): bool
    {
        $path = preg_replace('/:\d+$/', '', $frame) ?? $frame;
        $path = preg_replace('/ \(compiled\)$/', '', $path) ?? $path;
        $path = str_replace('\\', '/', $path);

        foreach (self::TRACE_IGNORE_PREFIXES as $prefix) {
            $normalized = rtrim(str_replace('\\', '/', $prefix), '/');
            if ($path === $normalized || str_starts_with($path, $normalized.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $trace
     * @return list<string>
     */
    public static function filter(array $trace): array
    {
        return array_values(array_filter(
            $trace,
            fn (string $frame): bool => ! self::shouldIgnoreFrame($frame),
        ));
    }
}
