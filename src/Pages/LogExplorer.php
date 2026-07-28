<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Michael4d45\ContextLoggingFilamentUi\ContextLoggingFilamentUiPlugin;
use Michael4d45\ContextLoggingFilamentUi\Services\LogFileReader;
use Michael4d45\ContextLoggingFilamentUi\Services\SourceFileResolver;
use Michael4d45\ContextLoggingFilamentUi\Support\LivewireActionDecoder;
use Michael4d45\ContextLoggingFilamentUi\Support\LogTruncate;
use Michael4d45\ContextLoggingFilamentUi\Support\PhpHighlighter;
use Michael4d45\ContextLoggingFilamentUi\Support\SqlHighlighter;
use Michael4d45\ContextLoggingFilamentUi\Support\TraceFilter;
use UnitEnum;

class LogExplorer extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected string $view = 'context-logging-filament-ui::pages.log-explorer';

    protected static bool $isDiscovered = false;

    public string $appId = '';

    public string $search = '';

    public bool $paused = false;

    public bool $autoTruncate = false;

    public ?string $selectedEmitId = null;

    public ?int $selectedEventIndex = null;

    public ?string $typeFilter = null;

    public string $viewMode = 'waterfall';

    public int $pollCount = 0;

    public ?string $truncateBanner = null;

    /** @var array<string, mixed>|null */
    public ?array $sourceRequest = null;

    /** @var array<string, mixed>|null */
    public ?array $sourceFile = null;

    /** @var list<array<string, mixed>> */
    public array $emits = [];

    /** @var array<string, mixed>|null */
    public ?array $detail = null;

    /** @var list<array{id: string, name: string, paths: list<string>, readable: list<array<string, mixed>>}> */
    public array $apps = [];

    protected int $detailPanePct = 32;

    /** @var array<string, string> */
    protected $queryString = [
        'appId' => ['except' => '', 'as' => 'app'],
        'selectedEmitId' => ['except' => null, 'as' => 'emit'],
        'selectedEventIndex' => ['except' => null, 'as' => 'e'],
        'search' => ['except' => ''],
        'viewMode' => ['except' => 'waterfall'],
        'typeFilter' => ['except' => null],
        'paused' => ['except' => false],
    ];

    public static function getNavigationLabel(): string
    {
        return static::plugin()?->getNavigationLabel()
            ?? (string) config('context-logging-filament-ui.navigation_label', 'Log Explorer');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return static::plugin()?->getNavigationGroup()
            ?? config('context-logging-filament-ui.navigation_group');
    }

    public static function getNavigationSort(): ?int
    {
        return static::plugin()?->getNavigationSort()
            ?? (int) config('context-logging-filament-ui.navigation_sort', 90);
    }

    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return static::plugin()?->getNavigationIcon() ?? parent::getNavigationIcon();
    }

    public static function getSlug(?\Filament\Panel $panel = null): string
    {
        return static::plugin()?->getSlug()
            ?? (string) config('context-logging-filament-ui.slug', 'log-explorer');
    }

    public static function canAccess(): bool
    {
        $callback = static::plugin()?->getCanAccess();
        if ($callback) {
            return (bool) $callback();
        }

        return parent::canAccess();
    }

    public function getTitle(): string|Htmlable
    {
        return static::getNavigationLabel();
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function mount(): void
    {
        $this->loadApps();
        if ($this->appId === '' || ! $this->appExists($this->appId)) {
            $this->appId = $this->apps[0]['id'] ?? '';
        }
        $this->refreshEmits();
        if ($this->selectedEmitId) {
            $this->loadDetail($this->selectedEmitId);
        } elseif ($this->emits !== []) {
            $this->selectEmit((string) $this->emits[0]['id']);
        }
    }

    public function updatedSearch(): void
    {
        $this->refreshEmits();
    }

    public function updatedAppId(): void
    {
        $this->selectedEmitId = null;
        $this->detail = null;
        $this->selectedEventIndex = null;
        $this->closeSource();
        $this->refreshEmits();
    }

    public function togglePause(): void
    {
        $this->paused = ! $this->paused;
    }

    public function toggleAutoTruncate(): void
    {
        $this->autoTruncate = ! $this->autoTruncate;
    }

    public function poll(): void
    {
        if ($this->paused) {
            return;
        }

        $this->pollCount++;
        $this->refreshEmits(keepSelection: true);

        if ($this->autoTruncate && $this->pollCount % 3 === 0) {
            $this->runAutoTruncate();
        }
    }

    public function refreshEmits(bool $keepSelection = false): void
    {
        if ($this->appId === '') {
            $this->emits = [];

            return;
        }

        $paths = $this->pathsForApp($this->appId);
        $reader = app(LogFileReader::class);
        $emits = $reader->listEmits(
            $paths,
            (int) config('context-logging-filament-ui.max_emits', 500),
            (int) config('context-logging-filament-ui.read_bytes', 8_000_000),
        );

        $q = trim($this->search);
        if ($q !== '') {
            $emits = array_values(array_filter($emits, function (array $emit) use ($q): bool {
                $hay = strtolower(implode(' ', [
                    $emit['message'] ?? '',
                    $emit['route'] ?? '',
                    $emit['method'] ?? '',
                    $emit['level'] ?? '',
                    (string) ($emit['status'] ?? ''),
                    $emit['request_id'] ?? '',
                    $emit['input'] ?? '',
                    $emit['job'] ?? '',
                    $emit['route_name'] ?? '',
                    $emit['action'] ?? '',
                ]));

                return str_contains($hay, strtolower($q));
            }));
        }

        $this->emits = $emits;

        if ($keepSelection && $this->selectedEmitId) {
            $stillThere = collect($emits)->contains(fn (array $e): bool => ($e['id'] ?? null) === $this->selectedEmitId);
            if (! $stillThere) {
                // Keep detail; emit may have scrolled out of the recent window.
            }
        }
    }

    public function selectEmit(string $emitId): void
    {
        $this->selectedEmitId = $emitId;
        $this->selectedEventIndex = null;
        $this->typeFilter = null;
        $this->closeSource();
        $this->loadDetail($emitId);
    }

    public function selectEvent(int $index): void
    {
        $this->selectedEventIndex = $index;
        $this->closeSource();
    }

    public function setTypeFilter(?string $type): void
    {
        $this->typeFilter = $type;
    }

    public function setViewMode(string $mode): void
    {
        if (! in_array($mode, ['waterfall', 'flame-path', 'flame-profile'], true)) {
            return;
        }
        $this->viewMode = $mode;
    }

    public function openSource(string $path = '', ?int $line = null, string $symbol = '', string $search = '', string $relatedSymbol = ''): void
    {
        $request = array_filter([
            'path' => $path !== '' ? $path : null,
            'line' => $line,
            'symbol' => $symbol !== '' ? $symbol : null,
            'related_symbol' => $relatedSymbol !== '' ? $relatedSymbol : null,
            'search' => $search !== '' ? $search : null,
        ], fn ($v) => $v !== null && $v !== '');

        $this->sourceRequest = $request;
        $this->sourceFile = null;

        try {
            $config = config("context-logging-filament-ui.apps.{$this->appId}", []);
            $resolver = app(SourceFileResolver::class);
            $this->sourceFile = $resolver->resolve(
                is_array($config) ? $config : [],
                isset($request['path']) ? (string) $request['path'] : null,
                isset($request['symbol']) ? (string) $request['symbol'] : null,
                isset($request['related_symbol']) ? (string) $request['related_symbol'] : null,
                isset($request['line']) ? (int) $request['line'] : null,
                isset($request['search']) ? (string) $request['search'] : null,
            );
        } catch (\Throwable $e) {
            $this->sourceFile = ['error' => $e->getMessage()];
        }
    }

    public function closeSource(): void
    {
        $this->sourceRequest = null;
        $this->sourceFile = null;
    }

    public function runAutoTruncate(): void
    {
        $paths = $this->pathsForApp($this->appId);
        $result = app(LogTruncate::class)->autoTruncatePaths($paths);
        if ($result['truncated'] !== []) {
            $parts = array_map(
                fn (array $row): string => basename((string) $row['path']).' '
                    .$this->formatBytes((int) $row['bytes_before']).' → '
                    .$this->formatBytes((int) $row['bytes_after']),
                $result['truncated'],
            );
            $this->truncateBanner = 'Truncated: '.implode(', ', $parts);
            $this->refreshEmits(keepSelection: true);
        }
    }

    public function livewireTargets(): array
    {
        return LivewireActionDecoder::targets($this->detail);
    }

    /**
     * @param  list<array<string, mixed>>  $requests
     * @return list<array{path: ?string, symbol: ?string, line: ?int, exists: bool}>
     */
    public function checkSources(array $requests): array
    {
        $config = config("context-logging-filament-ui.apps.{$this->appId}", []);
        if (! is_array($config)) {
            return [];
        }

        $resolver = app(SourceFileResolver::class);
        $results = [];

        foreach ($requests as $request) {
            if (! is_array($request)) {
                continue;
            }

            $path = isset($request['path']) && is_string($request['path']) ? $request['path'] : null;
            $symbol = isset($request['symbol']) && is_string($request['symbol']) ? $request['symbol'] : null;
            $relatedSymbol = isset($request['related_symbol']) && is_string($request['related_symbol'])
                ? $request['related_symbol']
                : null;
            $line = isset($request['line']) && is_numeric($request['line']) ? (int) $request['line'] : null;

            $results[] = [
                'path' => $path,
                'symbol' => $symbol,
                'line' => $line,
                'exists' => $resolver->exists($config, $path, $symbol, $relatedSymbol, $line),
            ];
        }

        return $results;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function filteredTimeline(): array
    {
        $timeline = is_array($this->detail['timeline'] ?? null) ? $this->detail['timeline'] : [];
        if ($this->typeFilter === null || $this->typeFilter === '') {
            return $timeline;
        }

        return array_values(array_filter(
            $timeline,
            fn (array $e): bool => ($e['type'] ?? '') === $this->typeFilter,
        ));
    }

    /**
     * @return list<string>
     */
    public function timelineTypes(): array
    {
        $timeline = is_array($this->detail['timeline'] ?? null) ? $this->detail['timeline'] : [];

        return array_values(array_unique(array_map(
            fn (array $e): string => (string) ($e['type'] ?? 'log'),
            $timeline,
        )));
    }

    public function selectedEvent(): ?array
    {
        if ($this->detail === null || $this->selectedEventIndex === null) {
            return null;
        }
        $timeline = is_array($this->detail['timeline'] ?? null) ? $this->detail['timeline'] : [];
        foreach ($timeline as $event) {
            if (is_array($event) && (int) ($event['index'] ?? -1) === $this->selectedEventIndex) {
                return $event;
            }
        }

        return null;
    }

    public function totalMs(): float
    {
        $duration = $this->detail['duration_ms'] ?? null;
        if (is_numeric($duration) && (float) $duration > 0) {
            return (float) $duration;
        }
        $timeline = is_array($this->detail['timeline'] ?? null) ? $this->detail['timeline'] : [];
        $max = 0.0;
        foreach ($timeline as $event) {
            if (! is_array($event)) {
                continue;
            }
            $end = (float) ($event['start_ms'] ?? 0) + (float) ($event['duration_ms'] ?? 0);
            $max = max($max, $end);
        }

        return max($max, 1.0);
    }

    public function formatDuration(mixed $ms): string
    {
        if ($ms === null || $ms === '' || ! is_numeric($ms)) {
            return '—';
        }
        $value = (float) $ms;
        if ($value >= 1000) {
            return round($value / 1000, 2).'s';
        }

        return round($value, $value < 10 ? 2 : 1).'ms';
    }

    public function highlightPhp(string $code): string
    {
        return PhpHighlighter::highlight($code);
    }

    public function highlightSql(string $sql): string
    {
        return SqlHighlighter::highlight($sql);
    }

    public function getDetailPanePct(): int
    {
        return $this->detailPanePct;
    }

    public function spxBridgeUrl(?string $profileId = null): ?string
    {
        if ($this->appId === '') {
            return null;
        }
        $query = ['SPX_UI_URI' => '/'];
        if (is_string($profileId) && $profileId !== '') {
            $query['SPX_UI_URI'] = '/report.html';
            $query['key'] = $profileId;
        }

        return $this->spxRoute('spx-bridge', ['app' => $this->appId]).'?'.http_build_query($query);
    }

    public function spxProfileUrl(string $profileId): string
    {
        return $this->spxRoute('spx-profile', [
            'app' => $this->appId,
            'profileId' => $profileId,
        ]);
    }

    public function xdebugProfileUrl(string $profileId, ?string $loggedPath = null): string
    {
        $url = $this->spxRoute('xdebug-profile', [
            'app' => $this->appId,
            'profileId' => $profileId,
        ]);

        if ($loggedPath !== null && $loggedPath !== '') {
            $url .= '?'.http_build_query(['path' => $loggedPath]);
        }

        return $url;
    }

    /**
     * @param  array<string, mixed>|null  $profile
     */
    public function measuredProfileUrl(?array $profile): ?string
    {
        if ($profile === null || $this->appId === '') {
            return null;
        }

        $vendor = (string) ($profile['vendor'] ?? '');
        $profileId = $profile['profile_id'] ?? null;
        if (! is_string($profileId) || $profileId === '') {
            return null;
        }

        if ($vendor === 'spx' && str_starts_with($profileId, 'spx-full-')) {
            return $this->spxProfileUrl($profileId);
        }

        if ($vendor === 'xdebug' && str_starts_with($profileId, 'cachegrind.out')) {
            $loggedPath = isset($profile['path']) && is_string($profile['path']) ? $profile['path'] : null;

            return $this->xdebugProfileUrl($profileId, $loggedPath);
        }

        return null;
    }

    public function formatMemory(?int $bytes): ?string
    {
        if ($bytes === null || $bytes <= 0) {
            return null;
        }

        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / (1024 * 1024), 1).' MB';
    }

    /**
     * Panel-mounted SPX routes: filament.{panelId}.context-logging-filament-ui.{name}
     *
     * @param  array<string, mixed>  $parameters
     */
    public function spxRoute(string $name, array $parameters = []): string
    {
        $panel = \Filament\Facades\Filament::getCurrentPanel()
            ?? \Filament\Facades\Filament::getDefaultPanel();

        return route('filament.'.$panel->getId().'.context-logging-filament-ui.'.$name, $parameters);
    }

    public function currentAppReadable(): array
    {
        foreach ($this->apps as $app) {
            if (($app['id'] ?? null) === $this->appId) {
                return $app['readable'] ?? [];
            }
        }

        return [];
    }

    protected function loadApps(): void
    {
        $apps = [];
        foreach (config('context-logging-filament-ui.apps', []) as $id => $app) {
            if (! is_array($app)) {
                continue;
            }
            $paths = array_values(array_filter(
                $app['paths'] ?? [],
                fn ($path) => is_string($path) && $path !== '',
            ));
            $apps[] = [
                'id' => (string) $id,
                'name' => (string) ($app['name'] ?? $id),
                'paths' => $paths,
                'readable' => array_map(
                    fn (string $path) => [
                        'path' => $path,
                        'exists' => is_file($path),
                        'readable' => is_readable($path),
                        'size' => is_file($path) ? filesize($path) : null,
                    ],
                    $paths,
                ),
            ];
        }
        $this->apps = $apps;
    }

    protected function loadDetail(string $emitId): void
    {
        $paths = $this->pathsForApp($this->appId);
        $detail = app(LogFileReader::class)->getEmit($paths, $emitId);
        if (is_array($detail)) {
            // Livewire cannot dehydrate multi‑MB wide-event payloads.
            unset($detail['raw']);
            if (isset($detail['timeline']) && is_array($detail['timeline'])) {
                $detail['timeline'] = array_map(function ($event) {
                    if (! is_array($event)) {
                        return $event;
                    }
                    $context = is_array($event['context'] ?? null) ? $event['context'] : [];
                    // Drop huge HTML bodies from the Livewire snapshot; keep keys for UI.
                    foreach (['body', 'content', 'html'] as $heavy) {
                        if (isset($context[$heavy]) && is_string($context[$heavy]) && strlen($context[$heavy]) > 8000) {
                            $context[$heavy] = substr($context[$heavy], 0, 8000).'… [truncated]';
                        }
                        if (isset($context['request'][$heavy]) && is_string($context['request'][$heavy]) && strlen($context['request'][$heavy]) > 8000) {
                            $context['request'][$heavy] = substr($context['request'][$heavy], 0, 8000).'… [truncated]';
                        }
                        if (isset($context['response'][$heavy]) && is_string($context['response'][$heavy]) && strlen($context['response'][$heavy]) > 8000) {
                            $context['response'][$heavy] = substr($context['response'][$heavy], 0, 8000).'… [truncated]';
                        }
                    }
                    if (isset($context['trace']) && is_array($context['trace'])) {
                        $filtered = TraceFilter::filter(array_values(array_filter(
                            $context['trace'],
                            fn ($frame): bool => is_string($frame) && $frame !== '',
                        )));
                        $context['trace'] = array_slice($filtered, 0, 24);
                    }
                    $event['context'] = $context;

                    return $event;
                }, $detail['timeline']);
            }
        }
        $this->detail = $detail;
    }

    /**
     * @return list<string>
     */
    protected function pathsForApp(string $appId): array
    {
        $config = config("context-logging-filament-ui.apps.{$appId}");
        if (! is_array($config)) {
            return [];
        }

        return array_values(array_filter(
            $config['paths'] ?? [],
            fn ($path) => is_string($path) && $path !== '',
        ));
    }

    protected function appExists(string $appId): bool
    {
        return collect($this->apps)->contains(fn (array $a): bool => ($a['id'] ?? null) === $appId);
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / (1024 * 1024), 1).' MB';
    }

    protected static function plugin(): ?ContextLoggingFilamentUiPlugin
    {
        try {
            return ContextLoggingFilamentUiPlugin::get();
        } catch (\Throwable) {
            return null;
        }
    }
}
