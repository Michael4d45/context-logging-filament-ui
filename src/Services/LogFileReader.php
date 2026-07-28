<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Services;

use RuntimeException;

/**
 * Reads Laravel JSON / context-logging wide-event log files.
 */
class LogFileReader
{
    /**
     * @param  list<string>  $paths
     * @return list<array{
     *     id: string,
     *     offset: int,
     *     path: string,
     *     datetime: ?string,
     *     level: string,
     *     message: string,
     *     method: ?string,
     *     route: ?string,
     *     status: int|null,
     *     duration_ms: float|null,
     *     event_count: int,
     *     request_id: ?string,
     *     error_count: int,
     *     profile: array<string, mixed>|null,
     *     input: ?string,
     *     job: ?string,
     *     memory_peak: int|null,
     *     memory_current: int|null,
     *     query_count: int|null,
     *     query_time_ms: float|null,
     *     slow_query_count: int|null,
     *     route_name: ?string,
     *     action: ?string
     * }>
     */
    public function listEmits(array $paths, int $maxEmits, int $readBytes): array
    {
        $emits = [];

        foreach ($paths as $path) {
            if (! is_readable($path)) {
                continue;
            }

            foreach ($this->readRecentJsonLines($path, $readBytes) as $line) {
                $parsed = $this->parseWideEvent($line['json'], $path, $line['offset']);
                if ($parsed !== null) {
                    $emits[] = $parsed;
                }
            }
        }

        usort($emits, function (array $a, array $b): int {
            return strcmp((string) ($b['datetime'] ?? ''), (string) ($a['datetime'] ?? ''));
        });

        return array_slice($emits, 0, $maxEmits);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getEmit(array $paths, string $emitId): ?array
    {
        foreach ($paths as $path) {
            if (! is_readable($path)) {
                continue;
            }

            foreach ($this->readRecentJsonLines($path, (int) config('context-logging-filament-ui.read_bytes', 8_000_000)) as $line) {
                $id = $this->emitId($path, $line['offset']);
                if ($id !== $emitId) {
                    continue;
                }

                $summary = $this->parseWideEvent($line['json'], $path, $line['offset']);
                if ($summary === null) {
                    return null;
                }

                return [
                    ...$summary,
                    'raw' => $line['json'],
                    'timeline' => $this->buildTimeline($line['json']),
                ];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $json
     * @return list<array{
     *     index: int,
     *     level: string,
     *     message: string,
     *     type: string,
     *     timestamp: float|null,
     *     start_ms: float,
     *     duration_ms: float|null,
     *     context: array<string, mixed>
     * }>
     */
    public function buildTimeline(array $json): array
    {
        $meta = $this->meta($json);
        $events = $json['context']['events'] ?? [];
        if (! is_array($events)) {
            return [];
        }

        $lifecycleStart = isset($meta['timestamp']) && is_numeric($meta['timestamp'])
            ? (float) $meta['timestamp']
            : null;

        if ($lifecycleStart === null) {
            foreach ($events as $event) {
                if (is_array($event) && isset($event['timestamp']) && is_numeric($event['timestamp'])) {
                    $ts = (float) $event['timestamp'];
                    $lifecycleStart = $lifecycleStart === null ? $ts : min($lifecycleStart, $ts);
                }
            }
        }

        $lifecycleStart ??= microtime(true);
        $timeline = [];

        foreach (array_values($events) as $index => $event) {
            if (! is_array($event)) {
                continue;
            }

            $ts = isset($event['timestamp']) && is_numeric($event['timestamp'])
                ? (float) $event['timestamp']
                : null;
            $context = is_array($event['context'] ?? null) ? $event['context'] : [];
            $message = (string) ($event['message'] ?? 'event');
            $type = $this->classifyEvent($message, $context);
            $duration = $this->eventDurationMs($type, $context);

            $startMs = $ts !== null
                ? max(0.0, ($ts - $lifecycleStart) * 1000)
                : (float) $index;

            $timeline[] = [
                'index' => $index,
                'level' => (string) ($event['level'] ?? 'debug'),
                'message' => $message,
                'label' => $this->eventLabel($type, $message, $context),
                'type' => $type,
                'timestamp' => $ts,
                'start_ms' => round($startMs, 3),
                'duration_ms' => $duration,
                'context' => $context,
            ];
        }

        return $timeline;
    }

    /**
     * @return list<array{offset: int, json: array<string, mixed>}>
     */
    private function readRecentJsonLines(string $path, int $readBytes): array
    {
        $size = filesize($path);
        if ($size === false || $size === 0) {
            return [];
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Unable to open log file: {$path}");
        }

        try {
            $start = max(0, $size - $readBytes);
            fseek($handle, $start);
            if ($start > 0) {
                fgets($handle); // discard partial first line
            }

            $lines = [];
            $offset = ftell($handle) ?: 0;

            while (($line = fgets($handle)) !== false) {
                $lineOffset = $offset;
                $offset += strlen($line);
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }

                $json = json_decode($trimmed, true);
                if (! is_array($json)) {
                    continue;
                }

                $lines[] = [
                    'offset' => $lineOffset,
                    'json' => $json,
                ];
            }

            return $lines;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>|null
     */
    private function parseWideEvent(array $json, string $path, int $offset): ?array
    {
        // Prefer context-logging wide events; still accept plain monolog JSON.
        $meta = $this->meta($json);
        $events = $json['context']['events'] ?? null;
        $hasWideShape = is_array($events) || $meta !== [];

        if (! $hasWideShape && ! isset($json['message'])) {
            return null;
        }

        $eventList = is_array($events) ? $events : [];
        $errorCount = 0;
        foreach ($eventList as $event) {
            if (! is_array($event)) {
                continue;
            }
            $level = strtolower((string) ($event['level'] ?? ''));
            if (in_array($level, ['error', 'critical', 'alert', 'emergency'], true)) {
                $errorCount++;
            }
        }

        $level = strtoupper((string) ($json['level_name'] ?? $json['level'] ?? 'INFO'));
        if (is_int($json['level'] ?? null) && ! isset($json['level_name'])) {
            $level = match ($json['level']) {
                100 => 'DEBUG',
                200 => 'INFO',
                250 => 'NOTICE',
                300 => 'WARNING',
                400 => 'ERROR',
                500 => 'CRITICAL',
                550 => 'ALERT',
                600 => 'EMERGENCY',
                default => 'INFO',
            };
        }

        return [
            'id' => $this->emitId($path, $offset),
            'offset' => $offset,
            'path' => $path,
            'datetime' => isset($json['datetime']) ? (string) $json['datetime'] : null,
            'level' => $level,
            'message' => (string) ($json['message'] ?? 'log'),
            'method' => isset($meta['method']) ? (string) $meta['method'] : null,
            'route' => isset($meta['path'])
                ? (string) $meta['path']
                : (isset($meta['command']) ? (string) $meta['command'] : (isset($meta['source']) ? (string) $meta['source'] : null)),
            'status' => isset($meta['status']) && is_numeric($meta['status']) ? (int) $meta['status'] : null,
            'duration_ms' => isset($meta['duration_ms']) && is_numeric($meta['duration_ms'])
                ? (float) $meta['duration_ms']
                : null,
            'event_count' => count($eventList),
            'request_id' => isset($meta['request_id']) ? (string) $meta['request_id'] : null,
            'error_count' => $errorCount,
            'profile' => $this->profileFromMeta($meta),
            'input' => isset($meta['input']) && is_string($meta['input']) && $meta['input'] !== ''
                ? $meta['input']
                : null,
            'job' => isset($meta['job']) && is_string($meta['job']) && $meta['job'] !== ''
                ? $meta['job']
                : null,
            'memory_peak' => isset($meta['memory_peak']) && is_numeric($meta['memory_peak'])
                ? (int) $meta['memory_peak']
                : null,
            'memory_current' => isset($meta['memory_current']) && is_numeric($meta['memory_current'])
                ? (int) $meta['memory_current']
                : null,
            'query_count' => isset($meta['query_count']) && is_numeric($meta['query_count'])
                ? (int) $meta['query_count']
                : null,
            'query_time_ms' => isset($meta['query_time_ms']) && is_numeric($meta['query_time_ms'])
                ? (float) $meta['query_time_ms']
                : null,
            'slow_query_count' => isset($meta['slow_query_count']) && is_numeric($meta['slow_query_count'])
                ? (int) $meta['slow_query_count']
                : null,
            'route_name' => isset($meta['route_name']) && is_string($meta['route_name']) && $meta['route_name'] !== ''
                ? $meta['route_name']
                : null,
            'action' => isset($meta['action']) && is_string($meta['action']) && $meta['action'] !== ''
                ? $meta['action']
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>|null
     */
    private function profileFromMeta(array $meta): ?array
    {
        $profile = $meta['profile'] ?? null;

        return is_array($profile) ? $profile : null;
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    private function meta(array $json): array
    {
        $context = $json['context'] ?? null;
        if (! is_array($context)) {
            return [];
        }

        $meta = $context['context'] ?? null;

        return is_array($meta) ? $meta : [];
    }

    private function emitId(string $path, int $offset): string
    {
        return substr(hash('xxh3', $path.'@'.$offset), 0, 16);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function classifyEvent(string $message, array $context): string
    {
        $lower = strtolower($message);

        // Explicit sources first — heuristics must not steal them (e.g. "email" contains "mail").
        if (
            ($context['source'] ?? null) === 'sentry'
            || isset($context['sentry_event_id'])
        ) {
            return 'sentry';
        }
        if (($context['source'] ?? null) === 'telegram') {
            return 'telegram';
        }

        if (
            isset($context['SQL'])
            || isset($context['sql'])
            || isset($context['query'])
            || $message === 'sql'
            || str_contains($lower, 'query')
        ) {
            return 'sql';
        }
        if ($message === 'HTTP Call' || isset($context['http_call_id']) || isset($context['request']['url'])) {
            return 'http';
        }
        if ($message === 'cache' || str_contains($lower, 'cache')) {
            return 'cache';
        }
        if (
            $message === 'mail'
            || $message === 'notifications'
            || str_contains($lower, 'notification')
            || preg_match('/(?<!e)mail\b/', $lower) === 1
        ) {
            return 'mail';
        }
        if ($message === 'queue' || str_contains($lower, 'queue') || str_contains($lower, 'job')) {
            return 'queue';
        }
        if (str_contains($lower, 'incoming request')) {
            return 'request';
        }
        if (str_contains($lower, 'outgoing response')) {
            return 'response';
        }
        if ($message === 'User' || ($lower === 'user')) {
            return 'user';
        }
        if (str_contains($lower, 'fatal') || str_contains($lower, 'exception') || str_contains($message, 'SQLSTATE[')) {
            return 'error';
        }

        return 'log';
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function eventLabel(string $type, string $message, array $context): string
    {
        return match ($type) {
            'sql' => $this->sqlSnippet($context),
            'http' => $this->httpLabel($context),
            'user' => $this->userLabel($context),
            'cache' => trim(($context['event'] ?? 'cache').' '.($context['key'] ?? '')),
            'queue' => trim(($context['event'] ?? 'queue').' '.($context['job'] ?? '')),
            'response' => isset($context['status_code'])
                ? 'Response '.$context['status_code']
                : $message,
            'sentry' => $this->sentryLabel($context, $message),
            'telegram' => $this->telegramLabel($context, $message),
            default => $message,
        };
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function sentryLabel(array $context, string $message): string
    {
        $exception = isset($context['exception']) ? (string) $context['exception'] : '';
        $short = $exception !== ''
            ? (str_contains($exception, '\\') ? substr($exception, (int) strrpos($exception, '\\') + 1) : $exception)
            : $message;
        $detail = isset($context['message']) ? (string) $context['message'] : '';
        if ($detail === '') {
            return $short !== '' ? $short : 'Sentry';
        }
        $detail = preg_replace('/\s+/', ' ', trim($detail)) ?? $detail;
        if (mb_strlen($detail) > 48) {
            $detail = mb_substr($detail, 0, 48).'…';
        }

        return $short !== '' ? "{$short}: {$detail}" : $detail;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function telegramLabel(array $context, string $message): string
    {
        $detail = isset($context['message']) ? (string) $context['message'] : $message;
        $detail = preg_replace('/\s+/', ' ', trim($detail)) ?? $detail;
        // Strip leading alert emoji from Telegram message text.
        $detail = preg_replace('/^\x{1F6A8}\s*/u', '', $detail) ?? $detail;
        if (mb_strlen($detail) > 56) {
            $detail = mb_substr($detail, 0, 56).'…';
        }

        $prefix = ! empty($context['dropped']) ? 'Telegram (captured)' : 'Telegram';

        return $detail !== '' ? "{$prefix}: {$detail}" : $prefix;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function sqlSnippet(array $context): string
    {
        $sql = (string) ($context['SQL'] ?? $context['sql'] ?? $context['query'] ?? 'sql');
        $sql = preg_replace('/\s+/', ' ', trim($sql)) ?? $sql;

        return mb_strlen($sql) > 72 ? mb_substr($sql, 0, 72).'…' : $sql;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function httpLabel(array $context): string
    {
        $request = is_array($context['request'] ?? null) ? $context['request'] : [];
        $method = strtoupper((string) ($request['method'] ?? 'GET'));
        $path = (string) ($request['path'] ?? $request['url'] ?? 'HTTP');
        $service = isset($request['service']) ? ' ['.$request['service'].']' : '';
        $status = $context['response']['status'] ?? $context['response']['status_code'] ?? null;
        $statusSuffix = $status !== null ? ' → '.$status : '';

        return $method.' '.$path.$service.$statusSuffix;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function userLabel(array $context): string
    {
        $parts = [];
        if (isset($context['id'])) {
            $parts[] = '#'.$context['id'];
        }
        foreach (['email', 'name', 'username'] as $key) {
            if (! empty($context[$key]) && is_scalar($context[$key])) {
                $parts[] = (string) $context[$key];
            }
        }

        return $parts !== [] ? 'User '.implode(' · ', $parts) : 'User';
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function eventDurationMs(string $type, array $context): ?float
    {
        foreach (['duration_ms', 'time_ms', 'elapsed_ms', 'time'] as $key) {
            if (isset($context[$key]) && is_numeric($context[$key])) {
                return (float) $context[$key];
            }
        }

        if (isset($context['execution_time']) && is_string($context['execution_time'])) {
            return $this->parseDurationString($context['execution_time']);
        }

        if ($type === 'http') {
            $requestTs = $context['request']['timestamp'] ?? null;
            $responseTs = $context['response']['timestamp'] ?? null;
            if (is_numeric($requestTs) && is_numeric($responseTs)) {
                return max(0.0, ((float) $responseTs - (float) $requestTs) * 1000);
            }
        }

        return null;
    }

    private function parseDurationString(string $value): ?float
    {
        if (! preg_match('/([0-9]*\.?[0-9]+)\s*(ms|s)?/i', $value, $m)) {
            return null;
        }

        $num = (float) $m[1];
        $unit = strtolower($m[2] ?? 'ms');

        return $unit === 's' ? $num * 1000 : $num;
    }
}
