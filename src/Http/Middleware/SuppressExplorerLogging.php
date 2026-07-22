<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Michael4d45\ContextLoggingFilamentUi\ContextLoggingFilamentUiPlugin;
use Symfony\Component\HttpFoundation\Response;

/**
 * Suppress context-logging wide-event emission for explorer traffic so the
 * viewer does not capture itself (page loads, Livewire polls, SPX bridge).
 */
class SuppressExplorerLogging
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldSuppress($request)) {
            $this->suppressEmission();
        }

        return $next($request);
    }

    protected function shouldSuppress(Request $request): bool
    {
        $slug = 'log-explorer';
        try {
            if (class_exists(ContextLoggingFilamentUiPlugin::class) && filament()->getCurrentOrDefaultPanel()) {
                $slug = ContextLoggingFilamentUiPlugin::get()->getSlug();
            }
        } catch (\Throwable) {
            $slug = (string) config('context-logging-filament-ui.slug', 'log-explorer');
        }

        $path = $request->path();

        if (Str::is([
            '*/'.$slug,
            '*/'.$slug.'/*',
            $slug,
            $slug.'/*',
            '*/context-logging-filament-ui',
            '*/context-logging-filament-ui/*',
            'context-logging-filament-ui',
            'context-logging-filament-ui/*',
        ], $path)) {
            return true;
        }

        return $this->isExplorerLivewireRequest($request);
    }

    protected function isExplorerLivewireRequest(Request $request): bool
    {
        if (! Str::is(['livewire/update', 'livewire-*/update', '*/livewire/update'], $request->path())) {
            return false;
        }

        $components = $request->input('components');
        if (! is_array($components)) {
            return false;
        }

        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }

            $snapshot = $component['snapshot'] ?? null;
            if (! is_string($snapshot) || $snapshot === '') {
                continue;
            }

            // Prefer the Livewire snapshot memo name / class fragment over encoding the whole request.
            if (
                str_contains($snapshot, 'LogExplorer')
                || str_contains($snapshot, 'context-logging-filament-ui')
            ) {
                return true;
            }
        }

        return false;
    }

    protected function suppressEmission(): void
    {
        if (! class_exists(\Michael4d45\ContextLogging\ContextStore::class)) {
            return;
        }

        try {
            if (! app()->bound(\Michael4d45\ContextLogging\ContextStore::class)) {
                return;
            }

            /** @var \Michael4d45\ContextLogging\ContextStore $store */
            $store = app(\Michael4d45\ContextLogging\ContextStore::class);
            $store->suppressEmission();
        } catch (\Throwable) {
            // Optional dependency — ignore if context-logging is unavailable.
        }
    }
}
