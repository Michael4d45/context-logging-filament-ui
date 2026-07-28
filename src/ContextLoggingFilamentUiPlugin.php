<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Route;
use Michael4d45\ContextLoggingFilamentUi\Http\Controllers\SpxBridgeController;
use Michael4d45\ContextLoggingFilamentUi\Http\Controllers\SpxProfileController;
use Michael4d45\ContextLoggingFilamentUi\Http\Controllers\XdebugProfileController;
use Michael4d45\ContextLoggingFilamentUi\Http\Middleware\SuppressExplorerLogging;
use Michael4d45\ContextLoggingFilamentUi\Pages\LogExplorer;
use UnitEnum;

class ContextLoggingFilamentUiPlugin implements Plugin
{
    protected ?string $navigationLabel = null;

    protected string|UnitEnum|null $navigationGroup = null;

    protected ?int $navigationSort = null;

    protected ?string $slug = null;

    protected string|Heroicon|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected ?Closure $canAccess = null;

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(app(static::class)->getId());

        return $plugin;
    }

    public function getId(): string
    {
        return 'context-logging-filament-ui';
    }

    public function navigationLabel(string $label): static
    {
        $this->navigationLabel = $label;

        return $this;
    }

    public function getNavigationLabel(): string
    {
        return $this->navigationLabel
            ?? (string) config('context-logging-filament-ui.navigation_label', 'Log Explorer');
    }

    public function navigationGroup(string|UnitEnum|null $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function getNavigationGroup(): string|UnitEnum|null
    {
        return $this->navigationGroup
            ?? config('context-logging-filament-ui.navigation_group');
    }

    public function navigationSort(int $sort): static
    {
        $this->navigationSort = $sort;

        return $this;
    }

    public function getNavigationSort(): int
    {
        return $this->navigationSort
            ?? (int) config('context-logging-filament-ui.navigation_sort', 90);
    }

    public function slug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug
            ?? (string) config('context-logging-filament-ui.slug', 'log-explorer');
    }

    public function navigationIcon(string|Heroicon|null $icon): static
    {
        $this->navigationIcon = $icon;

        return $this;
    }

    public function getNavigationIcon(): string|Heroicon|null
    {
        return $this->navigationIcon;
    }

    public function canAccess(?Closure $callback): static
    {
        $this->canAccess = $callback;

        return $this;
    }

    public function getCanAccess(): ?Closure
    {
        return $this->canAccess;
    }

    public function register(Panel $panel): void
    {
        $this->mergePanelSelfGuardPatterns($panel);

        $panel
            ->pages([
                LogExplorer::class,
            ])
            ->middleware([
                SuppressExplorerLogging::class,
            ], isPersistent: true)
            ->authenticatedRoutes(function () {
                Route::middleware([SuppressExplorerLogging::class])
                    ->prefix('context-logging-filament-ui')
                    ->name('context-logging-filament-ui.')
                    ->group(function (): void {
                        Route::get('{app}/spx-bridge', SpxBridgeController::class)
                            ->name('spx-bridge');
                        Route::get('{app}/spx-profiles/{profileId}', SpxProfileController::class)
                            ->name('spx-profile')
                            ->where('profileId', 'spx-full-[A-Za-z0-9._-]+');
                        Route::get('{app}/xdebug-profiles/{profileId}', XdebugProfileController::class)
                            ->name('xdebug-profile')
                            ->where('profileId', 'cachegrind\.out(?:\.[A-Za-z0-9._-]+)?');
                    });
            });
    }

    public function boot(Panel $panel): void
    {
        //
    }

    protected function mergePanelSelfGuardPatterns(Panel $panel): void
    {
        if (! config()->has('context-logging.log.ignore_routes')) {
            return;
        }

        $existing = config('context-logging.log.ignore_routes', []);
        if (! is_array($existing)) {
            $existing = [];
        }

        $slug = $this->getSlug();
        $panelPath = trim($panel->getPath(), '/');
        $panelId = $panel->getId();

        $configured = config('context-logging-filament-ui.ignore_route_patterns', []);
        if (! is_array($configured)) {
            $configured = [];
        }

        $patterns = array_merge($configured, [
            $panelPath !== '' ? $panelPath.'/'.$slug : $slug,
            $panelPath !== '' ? $panelPath.'/'.$slug.'/*' : $slug.'/*',
            $panelPath !== '' ? $panelPath.'/context-logging-filament-ui/*' : 'context-logging-filament-ui/*',
            '*/'.$slug,
            '*/'.$slug.'/*',
            'filament.'.$panelId.'.pages.'.$slug,
            'context-logging-filament-ui/*',
            '*/context-logging-filament-ui/*',
        ]);

        config([
            'context-logging.log.ignore_routes' => array_values(array_unique(array_merge(
                $existing,
                array_map('strval', $patterns),
            ))),
        ]);
    }
}
