<?php

declare(strict_types=1);

use Michael4d45\ContextLoggingFilamentUi\Support\SqlExceptionParser;
use Michael4d45\ContextLoggingFilamentUi\Support\TraceFilter;
use PHPUnit\Framework\TestCase;

final class SupportClassesTest extends TestCase
{
    public function test_trace_filter_ignores_vendor_frames(): void
    {
        $trace = [
            'vendor/laravel/framework/src/Illuminate/Routing/Router.php:123',
            'app/Http/Controllers/HomeController.php:45',
        ];

        $filtered = TraceFilter::filter($trace);

        self::assertSame(['app/Http/Controllers/HomeController.php:45'], $filtered);
    }

    public function test_sql_exception_parser_extracts_failed_sql(): void
    {
        $message = 'SQLSTATE[23000]: Integrity constraint violation (SQL: insert into users (email) values (test@example.com))';

        $parsed = SqlExceptionParser::extractFromMessage($message);

        self::assertNotNull($parsed);
        self::assertStringContainsString('insert into users', $parsed['sql']);
        self::assertStringContainsString('SQLSTATE', $parsed['summary']);
    }
}
