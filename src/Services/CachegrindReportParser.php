<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Services;

use RuntimeException;

/**
 * Parses Xdebug cachegrind profiles into measured call spans for the flame chart.
 */
final class CachegrindReportParser
{
    /**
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
        int $maxFrames = 6000,
        ?float $minDurationMs = null,
    ): array {
        $lines = preg_split('/\R/', $report);
        if (! is_array($lines)) {
            throw new RuntimeException('Unable to read cachegrind report');
        }

        $summaryUs = $this->summaryMicroseconds($lines);
        $totalMs = max(0.0, $summaryUs / 1000);
        $minDurationMs ??= max(0.05, $totalMs / 2500);
        $minDurationUs = $minDurationMs * 1000;
        $maxFrames = max(100, min(20_000, $maxFrames));

        $cursor = $this->skipHeader($lines, 0);
        if ($cursor >= count($lines)) {
            throw new RuntimeException('Cachegrind report contains no profile data');
        }

        /** @var list<array{call_id: int, parent_call_id: int|null, function: string, depth: int, start_ms: float, duration_ms: float, self_ms: float}> $frames */
        $frames = [];
        $recordedCallCount = 0;
        $matchedCallCount = 0;
        $maxDepth = 0;
        $nextCallId = 0;

        $this->parseCall(
            $lines,
            $cursor,
            depth: 0,
            parentCallId: null,
            siblingStartUs: 0.0,
            nextCallId: $nextCallId,
            frames: $frames,
            recordedCallCount: $recordedCallCount,
            matchedCallCount: $matchedCallCount,
            maxDepth: $maxDepth,
            minDurationUs: $minDurationUs,
            readHeader: true,
        );

        if ($frames === []) {
            throw new RuntimeException('Cachegrind report did not yield any call frames');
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

        return [
            'total_ms' => round(max($totalMs, $this->maxEndMs($frames)), 4),
            'min_duration_ms' => round($minDurationMs, 4),
            'recorded_call_count' => $recordedCallCount,
            'matched_call_count' => $matchedCallCount,
            'returned_call_count' => count($frames),
            'max_depth' => $maxDepth,
            'event_markers_ms' => [],
            'frames' => $frames,
        ];
    }

    /**
     * @param  list<string>  $lines
     */
    private function summaryMicroseconds(array $lines): float
    {
        foreach ($lines as $line) {
            if (preg_match('/\Asummary:\s*(\d+(?:\.\d+)?)\z/', trim($line), $matches)) {
                return (float) $matches[1];
            }
        }

        return 0.0;
    }

    /**
     * @param  list<string>  $lines
     */
    private function skipHeader(array $lines, int $cursor): int
    {
        while ($cursor < count($lines)) {
            $trimmed = trim($lines[$cursor]);
            if (str_starts_with($trimmed, 'fl=')) {
                return $cursor;
            }
            $cursor++;
        }

        return $cursor;
    }

    /**
     * @param  list<string>  $lines
     * @param  list<array{call_id: int, parent_call_id: int|null, function: string, depth: int, start_ms: float, duration_ms: float, self_ms: float}>  $frames
     */
    private function parseCall(
        array $lines,
        int &$cursor,
        int $depth,
        ?int $parentCallId,
        float $siblingStartUs,
        int &$nextCallId,
        array &$frames,
        int &$recordedCallCount,
        int &$matchedCallCount,
        int &$maxDepth,
        float $minDurationUs,
        bool $readHeader,
        ?string $file = null,
        ?string $function = null,
        int $calleeLine = 0,
    ): float {
        if ($readHeader) {
            if ($cursor >= count($lines) || ! str_starts_with(trim($lines[$cursor]), 'fl=')) {
                throw new RuntimeException('Unexpected cachegrind function block');
            }

            $file = substr(trim($lines[$cursor]), 3);
            $cursor++;

            if ($cursor >= count($lines) || ! str_starts_with(trim($lines[$cursor]), 'fn=')) {
                throw new RuntimeException('Cachegrind function block is missing fn=');
            }

            $function = substr(trim($lines[$cursor]), 3);
            $cursor++;
        }

        if ($file === null || $function === null) {
            throw new RuntimeException('Cachegrind call is missing file or function metadata');
        }

        $label = $this->normalizeFunction($function, $file);
        $recordedCallCount++;
        $maxDepth = max($maxDepth, $depth);
        $callId = $nextCallId++;

        $costs = [];
        $childInclusiveUs = 0.0;
        $childStartUs = $siblingStartUs;

        while ($cursor < count($lines)) {
            $trimmed = trim($lines[$cursor]);

            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                $cursor++;
                continue;
            }

            if ($readHeader && str_starts_with($trimmed, 'fl=')) {
                break;
            }

            if (str_starts_with($trimmed, 'cfl=')) {
                $childFile = substr($trimmed, 4);
                $cursor++;

                if ($cursor >= count($lines) || ! str_starts_with(trim($lines[$cursor]), 'cfn=')) {
                    throw new RuntimeException('Cachegrind subcall is missing cfn=');
                }

                $childFunction = substr(trim($lines[$cursor]), 4);
                $cursor++;

                if ($cursor >= count($lines) || ! str_starts_with(trim($lines[$cursor]), 'calls=')) {
                    throw new RuntimeException('Cachegrind subcall is missing calls=');
                }

                $callsLine = trim($lines[$cursor]);
                $cursor++;
                $calleeLine = 0;
                if (preg_match('/\Acalls=(\d+)\s+(\d+)\s+\d+\z/', $callsLine, $callMatches)) {
                    $calleeLine = (int) $callMatches[2];
                }

                $childDurationUs = $this->parseCall(
                    $lines,
                    $cursor,
                    $depth + 1,
                    $callId,
                    $childStartUs,
                    $nextCallId,
                    $frames,
                    $recordedCallCount,
                    $matchedCallCount,
                    $maxDepth,
                    $minDurationUs,
                    readHeader: false,
                    file: $childFile,
                    function: $childFunction,
                    calleeLine: $calleeLine,
                );
                $childInclusiveUs += $childDurationUs;
                $childStartUs += $childDurationUs;
                continue;
            }

            if (preg_match('/\A(\d+)\s+(\d+(?:\.\d+)?)\z/', $trimmed, $matches)) {
                $lineNumber = (int) $matches[1];
                if (! $readHeader && $calleeLine > 0 && $lineNumber < $calleeLine) {
                    break;
                }

                $costs[] = (float) $matches[2];
                $cursor++;
                continue;
            }

            break;
        }

        $inclusiveUs = $costs === [] ? 0.0 : max($costs);
        $selfUs = max(0.0, $inclusiveUs - $childInclusiveUs);
        $durationUs = max(0.0, $inclusiveUs);

        if ($durationUs >= $minDurationUs) {
            $matchedCallCount++;
            $frames[] = [
                'call_id' => $callId,
                'parent_call_id' => $parentCallId,
                'function' => $label,
                'depth' => $depth,
                'start_ms' => round($siblingStartUs / 1000, 4),
                'duration_ms' => round($durationUs / 1000, 4),
                'self_ms' => round($selfUs / 1000, 4),
            ];
        }

        return $durationUs;
    }

    private function normalizeFunction(string $function, string $file): string
    {
        $function = str_replace('->', '::', trim($function));
        $file = str_replace('\\', '/', trim($file));

        if ($function === '{main}' || $function === '(main)' || $function === '{closure}') {
            return $file !== '' ? $file : $function;
        }

        if ($function !== '' && (str_contains($function, '\\') || str_contains($function, '::'))) {
            return $function;
        }

        if ($file !== '' && $function !== '') {
            return $file.'::'.$function;
        }

        return $function !== '' ? $function : $file;
    }

    /**
     * @param  list<array{start_ms: float, duration_ms: float}>  $frames
     */
    private function maxEndMs(array $frames): float
    {
        $max = 0.0;
        foreach ($frames as $frame) {
            $max = max($max, $frame['start_ms'] + $frame['duration_ms']);
        }

        return $max;
    }
}
