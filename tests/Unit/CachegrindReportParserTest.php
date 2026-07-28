<?php

declare(strict_types=1);

use Michael4d45\ContextLoggingFilamentUi\Services\CachegrindReportParser;
use PHPUnit\Framework\TestCase;

final class CachegrindReportParserTest extends TestCase
{
    public function test_it_converts_cachegrind_calls_into_measured_timeline_frames(): void
    {
        $report = <<<'CACHEGRIND'
version: 1
creator: xdebug 3.3.0
cmd: php artisan serve
part: 1
positions: line

events: Time (microseconds)

summary: 10000

fl=/app/public/index.php
fn={main}
1 10000
cfl=/app/app/Http/Controllers/LoginController.php
cfn=App\Http\Controllers\LoginController::login
calls=1 12 1
12 6000
13 6000
cfl=/app/vendor/laravel/framework/src/Illuminate/Database/Connection.php
cfn=Illuminate\Database\Connection::select
calls=12 40 1
40 2000
40 2000
13 6000
1 10000
CACHEGRIND;

        $profile = (new CachegrindReportParser)->parse($report);

        self::assertSame(10.0, $profile['total_ms']);
        self::assertSame(3, $profile['recorded_call_count']);
        self::assertGreaterThanOrEqual(2, $profile['matched_call_count']);
        self::assertSame([], $profile['event_markers_ms']);
        self::assertSame('/app/public/index.php', $profile['frames'][0]['function']);
        self::assertSame(0.0, $profile['frames'][0]['start_ms']);
        self::assertSame(10.0, $profile['frames'][0]['duration_ms']);
        self::assertSame(4.0, $profile['frames'][0]['self_ms']);

        $login = collect($profile['frames'])->first(
            fn (array $frame): bool => $frame['function'] === 'App\Http\Controllers\LoginController::login',
        );
        self::assertNotNull($login);
        self::assertSame(6.0, $login['duration_ms']);
        self::assertSame(4.0, $login['self_ms']);
    }

    public function test_it_rejects_reports_without_profile_data(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('no profile data');

        (new CachegrindReportParser)->parse("version: 1\nevents: Time (microseconds)\n");
    }
}
