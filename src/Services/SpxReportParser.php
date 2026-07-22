<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Services;

use RuntimeException;

/**
 * Parses php-spx's full report stream into browser-friendly measured call spans.
 *
 * Event rows are: function-index, enter(1)/leave(0), then enabled metric values.
 * SPX time metrics are nanoseconds. Function names follow the [functions] marker.
 */
final class SpxReportParser
{
    /**
     * @param  array<string, mixed>  $metadata
     * @return array{
     *     total_ms: float,
     *     min_duration_ms: float,
     *     recorded_call_count: int,
     *     matched_call_count: int,
     *     returned_call_count: int,
     *     max_depth: int,
     *     event_markers_ms: list<float>,
     *     frames: list<array{
     *         call_id: int,
     *         parent_call_id: int|null,
     *         function: string,
     *         depth: int,
     *         start_ms: float,
     *         duration_ms: float,
     *         self_ms: float
     *     }>
     * }
     */
    public function parse(
        string $report,
        array $metadata,
        int $maxFrames = 6000,
        ?float $minDurationMs = null,
    ): array {
        $metrics = array_values(array_filter(
            $metadata['enabled_metrics'] ?? [],
            fn (mixed $metric): bool => is_string($metric),
        ));
        $wallTimeIndex = array_search('wt', $metrics, true);
        if ($wallTimeIndex === false) {
            throw new RuntimeException('SPX report does not contain the wall-time metric');
        }

        // Despite its historical name, SPX metadata wall_time_ms is microseconds.
        $metadataTotalMs = max(0.0, ((float) ($metadata['wall_time_ms'] ?? 0)) / 1000);
        $minDurationMs ??= max(0.05, $metadataTotalMs / 2500);
        $minDurationNs = $minDurationMs * 1_000_000;
        $maxFrames = max(100, min(20_000, $maxFrames));

        $functions = $this->functionNames($report);
        $dedicatedMarkerIndices = [];
        $legacyMarkerIndices = [];
        foreach ($functions as $index => $function) {
            if ($function === 'Michael4d45\ContextLogging\Profiling\ProfilerEventMarker::point') {
                $dedicatedMarkerIndices[$index] = true;
            } elseif ($function === 'Michael4d45\ContextLogging\ContextStore::addEvent') {
                $legacyMarkerIndices[$index] = true;
            }
        }
        // New reports use explicit marker calls; retain addEvent as a legacy fallback.
        $eventFunctionIndices = $dedicatedMarkerIndices !== []
            ? $dedicatedMarkerIndices
            : $legacyMarkerIndices;

        $stream = fopen('php://temp/maxmemory:16777216', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to create temporary SPX report stream');
        }

        fwrite($stream, $report);
        rewind($stream);

        /** @var list<array{call_id: int, parent_call_id: int|null, function_idx: int, depth: int, start_ns: float, child_ns: float}> $stack */
        $stack = [];
        /** @var list<array{call_id: int, parent_call_id: int|null, function_idx: int, depth: int, start_ms: float, duration_ms: float, self_ms: float}> $frames */
        $frames = [];
        /** @var list<float> $eventMarkersMs */
        $eventMarkersMs = [];
        $section = null;
        $maxDepth = 0;
        $totalNs = 0.0;
        $matchedCallCount = 0;
        $nextCallId = 0;

        try {
            while (($line = fgets($stream)) !== false) {
                $line = rtrim($line, "\r\n");
                if ($line === '[events]') {
                    $section = 'events';
                    continue;
                }
                if ($line === '[functions]') {
                    $section = 'functions';
                    continue;
                }

                if ($section === 'functions') {
                    continue;
                }

                if ($section !== 'events' || $line === '') {
                    continue;
                }

                $values = preg_split('/\s+/', trim($line));
                $wallTimeColumn = 2 + $wallTimeIndex;
                if (! is_array($values) || ! isset($values[0], $values[1], $values[$wallTimeColumn])) {
                    continue;
                }

                $functionIdx = (int) $values[0];
                $isEnter = $values[1] !== '0';
                $wallTimeNs = (float) $values[$wallTimeColumn];
                $totalNs = max($totalNs, $wallTimeNs);

                if ($isEnter) {
                    $depth = count($stack);
                    $maxDepth = max($maxDepth, $depth);
                    $stack[] = [
                        'call_id' => $nextCallId++,
                        'parent_call_id' => $stack === []
                            ? null
                            : $stack[array_key_last($stack)]['call_id'],
                        'function_idx' => $functionIdx,
                        'depth' => $depth,
                        'start_ns' => $wallTimeNs,
                        'child_ns' => 0.0,
                    ];
                    continue;
                }

                $open = array_pop($stack);
                if ($open === null) {
                    continue;
                }

                $durationNs = max(0.0, $wallTimeNs - $open['start_ns']);
                $selfNs = max(0.0, $durationNs - $open['child_ns']);
                if ($stack !== []) {
                    $stack[array_key_last($stack)]['child_ns'] += $durationNs;
                }

                if (isset($eventFunctionIndices[$open['function_idx']])) {
                    $eventMarkersMs[] = round($open['start_ns'] / 1_000_000, 4);
                }

                if ($durationNs < $minDurationNs) {
                    continue;
                }

                $matchedCallCount++;
                $frames[] = [
                    'call_id' => $open['call_id'],
                    'parent_call_id' => $open['parent_call_id'],
                    'function_idx' => $open['function_idx'],
                    'depth' => $open['depth'],
                    'start_ms' => round($open['start_ns'] / 1_000_000, 4),
                    'duration_ms' => round($durationNs / 1_000_000, 4),
                    'self_ms' => round($selfNs / 1_000_000, 4),
                ];
            }
        } finally {
            fclose($stream);
        }

        if (count($frames) > $maxFrames) {
            usort(
                $frames,
                fn (array $a, array $b): int => $b['duration_ms'] <=> $a['duration_ms'],
            );
            $frames = array_slice($frames, 0, $maxFrames);
        }

        usort($frames, fn (array $a, array $b): int => [
            $a['start_ms'],
            $a['depth'],
            -$a['duration_ms'],
        ] <=> [
            $b['start_ms'],
            $b['depth'],
            -$b['duration_ms'],
        ]);

        $normalizedFrames = array_map(
            fn (array $frame): array => [
                'call_id' => $frame['call_id'],
                'parent_call_id' => $frame['parent_call_id'],
                'function' => $functions[$frame['function_idx']] ?? "function#{$frame['function_idx']}",
                'depth' => $frame['depth'],
                'start_ms' => $frame['start_ms'],
                'duration_ms' => $frame['duration_ms'],
                'self_ms' => $frame['self_ms'],
            ],
            $frames,
        );

        return [
            'total_ms' => round(max($metadataTotalMs, $totalNs / 1_000_000), 4),
            'min_duration_ms' => round($minDurationMs, 4),
            'recorded_call_count' => (int) ($metadata['recorded_call_count'] ?? 0),
            'matched_call_count' => $matchedCallCount,
            'returned_call_count' => count($normalizedFrames),
            'max_depth' => $maxDepth,
            'event_markers_ms' => $eventMarkersMs,
            'frames' => $normalizedFrames,
        ];
    }

    /**
     * @return list<string>
     */
    private function functionNames(string $report): array
    {
        $marker = "\n[functions]\n";
        $offset = strrpos($report, $marker);
        if ($offset === false) {
            return [];
        }

        $section = substr($report, $offset + strlen($marker));
        if ($section === '') {
            return [];
        }

        return array_map(
            static fn (string $line): string => rtrim($line, "\r"),
            explode("\n", rtrim($section, "\r\n")),
        );
    }
}
