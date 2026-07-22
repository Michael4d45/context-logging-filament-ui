<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Tests\Unit;

use Michael4d45\ContextLoggingFilamentUi\Services\SpxReportParser;
use PHPUnit\Framework\TestCase;

final class SpxReportParserTest extends TestCase
{
    public function test_it_converts_spx_call_events_into_measured_timeline_frames(): void
    {
        $report = <<<'SPX'
[events]
0 1 0 100
1 1 1000000 110
1 0 4000000 120
2 1 5000000 120
2 0 5020000 120
0 0 10000000 130
[functions]
Root::handle
Database::query
Michael4d45\ContextLogging\Profiling\ProfilerEventMarker::point
SPX;

        $profile = (new SpxReportParser)->parse($report, [
            'enabled_metrics' => ['wt', 'zm'],
            'wall_time_ms' => 10000,
            'recorded_call_count' => 3,
        ]);

        self::assertSame(10.0, $profile['total_ms']);
        self::assertSame(3, $profile['recorded_call_count']);
        self::assertSame(2, $profile['matched_call_count']);
        self::assertSame(2, $profile['returned_call_count']);
        self::assertSame([5.0], $profile['event_markers_ms']);
        self::assertSame([
            'call_id' => 0,
            'parent_call_id' => null,
            'function' => 'Root::handle',
            'depth' => 0,
            'start_ms' => 0.0,
            'duration_ms' => 10.0,
            'self_ms' => 6.98,
        ], $profile['frames'][0]);
        self::assertSame([
            'call_id' => 1,
            'parent_call_id' => 0,
            'function' => 'Database::query',
            'depth' => 1,
            'start_ms' => 1.0,
            'duration_ms' => 3.0,
            'self_ms' => 3.0,
        ], $profile['frames'][1]);
    }

    public function test_it_requires_spx_wall_time(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('wall-time metric');

        (new SpxReportParser)->parse('', [
            'enabled_metrics' => ['zm'],
        ]);
    }
}
