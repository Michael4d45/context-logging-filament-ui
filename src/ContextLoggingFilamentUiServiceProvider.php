<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi;

use Michael4d45\ContextLoggingFilamentUi\Services\CachegrindReportParser;
use Michael4d45\ContextLoggingFilamentUi\Services\LogFileReader;
use Michael4d45\ContextLoggingFilamentUi\Services\SourceFileResolver;
use Michael4d45\ContextLoggingFilamentUi\Services\SpxReportClient;
use Michael4d45\ContextLoggingFilamentUi\Services\SpxReportParser;
use Michael4d45\ContextLoggingFilamentUi\Services\XdebugProfilePathResolver;
use Michael4d45\ContextLoggingFilamentUi\Services\XdebugReportClient;
use Michael4d45\ContextLoggingFilamentUi\Support\LogTruncate;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class ContextLoggingFilamentUiServiceProvider extends PackageServiceProvider
{
    public static string $name = 'context-logging-filament-ui';

    public function configurePackage(Package $package): void
    {
        $package
            ->name(static::$name)
            ->hasConfigFile('context-logging-filament-ui')
            ->hasViews();
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(LogFileReader::class);
        $this->app->singleton(SourceFileResolver::class);
        $this->app->singleton(SpxReportParser::class);
        $this->app->singleton(SpxReportClient::class);
        $this->app->singleton(CachegrindReportParser::class);
        $this->app->singleton(XdebugProfilePathResolver::class);
        $this->app->singleton(XdebugReportClient::class);
        $this->app->singleton(LogTruncate::class);
    }
}
