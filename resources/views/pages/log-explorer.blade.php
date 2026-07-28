@php
    use Illuminate\Support\Str;
    /** @var \Michael4d45\ContextLoggingFilamentUi\Pages\LogExplorer $this */
    $readable = $this->currentAppReadable();
    $selectedEvent = $this->selectedEvent();
    $timeline = $this->filteredTimeline();
    $totalMs = $this->totalMs();
    $types = $this->timelineTypes();
    $livewireTargets = $this->livewireTargets();
@endphp

<div
    class="clfu -mx-4 -mt-2 flex h-[calc(100vh-8rem)] min-h-[32rem] flex-col bg-zinc-950 text-zinc-100"
    wire:poll.4s="poll"
>
    {{-- Toolbar --}}
    <div class="flex flex-wrap items-center gap-2 border-b border-zinc-800 px-3 py-2">
        <div class="flex flex-wrap gap-1">
            @foreach ($this->apps as $app)
                <button
                    type="button"
                    wire:click="$set('appId', '{{ $app['id'] }}')"
                    @class([
                        'rounded px-2 py-1 text-xs font-medium',
                        'bg-sky-600 text-white' => $this->appId === $app['id'],
                        'bg-zinc-900 text-zinc-300 hover:bg-zinc-800' => $this->appId !== $app['id'],
                    ])
                >
                    {{ $app['name'] }}
                </button>
            @endforeach
        </div>

        <div class="relative ml-2 min-w-[12rem] flex-1">
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Search emits…"
                class="w-full rounded border border-zinc-800 bg-zinc-900 px-2 py-1 text-xs text-zinc-200 outline-none focus:border-zinc-600"
            />
        </div>

        <button type="button" wire:click="togglePause" class="rounded border border-zinc-700 px-2 py-1 text-[11px] {{ $this->paused ? 'text-amber-300' : 'text-emerald-300' }}">
            {{ $this->paused ? 'Paused' : 'Live' }}
        </button>
        <button type="button" wire:click="refreshEmits" class="rounded border border-zinc-700 px-2 py-1 text-[11px] text-zinc-300 hover:bg-zinc-900">
            Refresh
        </button>
        <button type="button" wire:click="toggleAutoTruncate" class="rounded border border-zinc-700 px-2 py-1 text-[11px] {{ $this->autoTruncate ? 'bg-violet-950 text-violet-200' : 'text-zinc-400' }}">
            Auto-truncate
        </button>
        @if ($this->autoTruncate)
            <button type="button" wire:click="runAutoTruncate" class="rounded border border-zinc-700 px-2 py-1 text-[11px] text-zinc-400 hover:text-zinc-200">
                Truncate now
            </button>
        @endif
    </div>

    @if ($this->truncateBanner)
        <div class="border-b border-violet-900/50 bg-violet-950/40 px-3 py-1 text-[11px] text-violet-200">
            {{ $this->truncateBanner }}
            <button type="button" wire:click="$set('truncateBanner', null)" class="ml-2 underline">dismiss</button>
        </div>
    @endif

    <div class="grid min-h-0 flex-1 grid-cols-[minmax(280px,340px)_1fr]">
        {{-- Emit list --}}
        <aside class="flex min-h-0 flex-col border-r border-zinc-800">
            <div class="border-b border-zinc-900 px-3 py-2 text-[10px] text-zinc-500">
                @foreach ($readable as $file)
                    <div class="truncate" title="{{ $file['path'] }}">
                        {{ Str::afterLast($file['path'], '/') }}
                        ·
                        @if ($file['readable'])
                            {{ number_format(($file['size'] ?? 0) / 1024, 1) }} KB
                        @else
                            unreadable
                        @endif
                    </div>
                @endforeach
                <div class="mt-1">{{ count($this->emits) }} emits</div>
            </div>
            <ul class="min-h-0 flex-1 divide-y divide-zinc-900 overflow-auto">
                @forelse ($this->emits as $emit)
                    @php
                        $tone = '';
                        if (($emit['status'] ?? 0) >= 500 || ($emit['error_count'] ?? 0) > 0 || in_array($emit['level'] ?? '', ['ERROR', 'CRITICAL'], true)) {
                            $tone = 'bg-red-950/40';
                        } elseif (($emit['status'] ?? 0) >= 400 || ($emit['level'] ?? '') === 'WARNING') {
                            $tone = 'bg-amber-950/30';
                        }
                        $level = strtoupper((string) ($emit['level'] ?? 'INFO'));
                        $levelClass = match (true) {
                            in_array($level, ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true) => 'text-red-400',
                            $level === 'WARNING' => 'text-amber-400',
                            $level === 'INFO' => 'text-sky-400',
                            default => 'text-zinc-500',
                        };
                        $status = $emit['status'] ?? null;
                        $statusClass = match (true) {
                            $status === null => 'text-zinc-400',
                            $status >= 500 => 'text-red-400',
                            $status >= 400 => 'text-amber-400',
                            $status >= 200 => 'text-emerald-400',
                            default => 'text-zinc-400',
                        };
                    @endphp
                    <li>
                        <button
                            type="button"
                            wire:click="selectEmit('{{ $emit['id'] }}')"
                            @class([
                                'block w-full px-3 py-2 text-left transition hover:bg-zinc-900/80',
                                'bg-zinc-900' => $this->selectedEmitId === $emit['id'],
                                $tone,
                            ])
                        >
                            <div class="flex items-center gap-2 text-[11px] text-zinc-500">
                                <span>{{ isset($emit['datetime']) ? \Illuminate\Support\Carbon::parse($emit['datetime'])->format('H:i:s') : '—' }}</span>
                                <span class="{{ $levelClass }}">{{ $level }}</span>
                                @if ($status !== null)
                                    <span class="{{ $statusClass }}">{{ $status }}</span>
                                @endif
                                <span class="ml-auto">{{ $this->formatDuration($emit['duration_ms'] ?? null) }}</span>
                            </div>
                            <div class="mt-0.5 truncate text-xs text-zinc-100">
                                @if (! empty($emit['input']))
                                    <span class="font-medium text-zinc-400">{{ $emit['route'] ?? 'tinker' }}</span>
                                    <span class="font-mono">{!! $this->highlightPhp(trim((string) $emit['input'])) !!}</span>
                                @elseif (! empty($emit['job']))
                                    <span class="font-medium text-zinc-300">{{ class_basename($emit['job']) }}</span>
                                    <span class="text-zinc-500">{{ $emit['route'] ?? 'queue' }}</span>
                                @elseif (! empty($emit['method']))
                                    <span class="font-medium text-zinc-300">{{ $emit['method'] }}</span>
                                    {{ $emit['route'] }}
                                @else
                                    {{ $emit['message'] ?? 'emit' }}
                                @endif
                            </div>
                            <div class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[11px] text-zinc-500">
                                <span>
                                    {{ $emit['event_count'] ?? 0 }} events
                                    @if (($emit['error_count'] ?? 0) > 0)
                                        · {{ $emit['error_count'] }} errors
                                    @endif
                                </span>
                                @if (($emit['query_count'] ?? 0) > 0)
                                    <span>· {{ $emit['query_count'] }} queries</span>
                                    @if (($emit['query_time_ms'] ?? 0) > 0)
                                        <span>({{ $this->formatDuration($emit['query_time_ms']) }})</span>
                                    @endif
                                    @if (($emit['slow_query_count'] ?? 0) > 0)
                                        <span class="text-amber-500">· {{ $emit['slow_query_count'] }} slow</span>
                                    @endif
                                @endif
                                @if ($mem = $this->formatMemory($emit['memory_peak'] ?? null))
                                    <span>· peak {{ $mem }}</span>
                                @endif
                                @if (! empty($emit['profile']['vendor']))
                                    <span class="rounded border border-violet-800/50 bg-violet-950/30 px-1 font-mono text-[10px] text-violet-300">
                                        {{ $emit['profile']['vendor'] }}
                                    </span>
                                @endif
                            </div>
                        </button>
                    </li>
                @empty
                    <li class="px-3 py-8 text-center text-xs text-zinc-500">No emits found</li>
                @endforelse
            </ul>
        </aside>

        {{-- Detail --}}
        <main class="flex min-h-0 flex-col">
            @if (! $this->detail)
                <div class="flex flex-1 items-center justify-center text-sm text-zinc-500">
                    {{ $this->selectedEmitId ? 'Loading emit…' : 'Select an emit' }}
                </div>
            @else
                @php $detail = $this->detail; @endphp
                <div class="border-b border-zinc-800 px-4 py-3">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                        <span @class([
                            'text-red-400' => in_array(strtoupper((string) ($detail['level'] ?? '')), ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true),
                            'text-amber-400' => strtoupper((string) ($detail['level'] ?? '')) === 'WARNING',
                            'text-sky-400' => strtoupper((string) ($detail['level'] ?? '')) === 'INFO',
                            'text-zinc-500' => ! in_array(strtoupper((string) ($detail['level'] ?? '')), ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY', 'WARNING', 'INFO'], true),
                        ])>{{ $detail['level'] ?? '' }}</span>
                        <span class="font-medium">
                            {{ $detail['method'] ?? '' }} {{ $detail['route'] ?? $detail['message'] ?? '' }}
                        </span>
                        @foreach ($livewireTargets as $target)
                            @php
                                $symbol = $target['component'].($target['method'] ? '::'.$target['method'] : '');
                                $search = $target['action'] ?? '';
                            @endphp
                            <button
                                type="button"
                                wire:click="openSource(symbol: @js($symbol), search: @js($search))"
                                class="max-w-[min(100%,28rem)] truncate rounded border border-fuchsia-800/60 bg-fuchsia-950/30 px-1.5 py-0.5 font-mono text-[10px] text-fuchsia-200 hover:border-fuchsia-600"
                                title="{{ $target['component'] }}"
                            >
                                Livewire · {{ class_basename($target['component']) }}
                                @if ($target['method']) · {{ $target['method'] }}@endif
                                @if ($target['action']) · {{ $target['action'] }}@endif
                            </button>
                        @endforeach
                        @if (($detail['status'] ?? null) !== null)
                            <span class="text-zinc-300">{{ $detail['status'] }}</span>
                        @endif
                        <span class="text-zinc-400">{{ $this->formatDuration($detail['duration_ms'] ?? null) }}</span>
                        <span class="text-zinc-500">{{ $detail['event_count'] ?? 0 }} events</span>
                        @if (! empty($detail['request_id']))
                            <span class="font-mono text-[11px] text-zinc-500">{{ $detail['request_id'] }}</span>
                        @endif
                        @if (! empty($detail['profile']))
                            @php $bridge = $this->spxBridgeUrl($detail['profile']['profile_id'] ?? null); @endphp
                            @if ($bridge)
                                <a href="{{ $bridge }}" target="_blank" rel="noreferrer" class="rounded border border-violet-800/50 bg-violet-950/30 px-1.5 py-0.5 font-mono text-[10px] text-violet-300">
                                    spx · open
                                </a>
                            @endif
                        @endif
                    </div>

                    @if (! empty($detail['input']))
                        <div class="mt-2 space-y-1">
                            <div class="text-[10px] tracking-wide text-zinc-500 uppercase">Input</div>
                            <pre class="overflow-auto rounded bg-zinc-950/80 p-3 font-mono text-[11px] leading-relaxed whitespace-pre-wrap text-zinc-200">{!! $this->highlightPhp(trim((string) $detail['input'])) !!}</pre>
                        </div>
                    @endif

                    <div class="mt-2 flex flex-wrap items-center gap-1">
                        <button type="button" wire:click="setTypeFilter(null)" @class(['rounded px-2 py-0.5 text-[11px]', 'bg-zinc-100 text-zinc-900' => $this->typeFilter === null, 'bg-zinc-900 text-zinc-400' => $this->typeFilter !== null])>all</button>
                        @foreach ($types as $type)
                            <button type="button" wire:click="setTypeFilter('{{ $type }}')" @class(['rounded px-2 py-0.5 text-[11px]', 'bg-zinc-100 text-zinc-900' => $this->typeFilter === $type, 'bg-zinc-900 text-zinc-400' => $this->typeFilter !== $type])>{{ $type }}</button>
                        @endforeach
                        <label class="ml-auto flex items-center gap-1.5 text-[11px] text-zinc-500">
                            <select wire:change="setViewMode($event.target.value)" class="rounded border border-zinc-800 bg-zinc-900 px-2 py-0.5 text-[11px] text-zinc-300 outline-none">
                                <option value="waterfall" @selected($this->viewMode === 'waterfall')>Waterfall</option>
                                <option value="flame-path" @selected($this->viewMode === 'flame-path')>Flame: Execution path (experimental)</option>
                                <option value="flame-profile" @selected($this->viewMode === 'flame-profile')>Flamegraph + Profile</option>
                            </select>
                        </label>
                    </div>
                </div>

                @if (! empty($detail['profile']['profile_id']) && ($bridge = $this->spxBridgeUrl($detail['profile']['profile_id'])))
                    <details class="border-b border-zinc-800">
                        <summary class="cursor-pointer px-4 py-2 text-[11px] text-violet-300">SPX profile embed</summary>
                        <iframe src="{{ $bridge }}" class="h-64 w-full border-0 bg-black" title="SPX"></iframe>
                    </details>
                @endif

                <div class="flex min-h-0 flex-1 flex-col">
                    <div class="min-h-0 flex-1 overflow-auto px-4 py-3">
                        @if ($this->viewMode !== 'flame-profile')
                            <div class="mb-2 flex justify-between text-[10px] text-zinc-500">
                                <span>0ms</span>
                                <span>{{ $this->formatDuration($totalMs) }}</span>
                            </div>
                        @endif

                        @if ($this->viewMode === 'waterfall')
                            @include('context-logging-filament-ui::components.timeline.waterfall', ['events' => $timeline, 'totalMs' => $totalMs])
                        @elseif ($this->viewMode === 'flame-path')
                            @include('context-logging-filament-ui::components.timeline.flame-path', ['events' => $timeline, 'totalMs' => $totalMs])
                        @else
                            <div wire:key="flame-profile-{{ $this->selectedEmitId }}-{{ $this->typeFilter ?? 'all' }}">
                                @include('context-logging-filament-ui::components.timeline.flame-profile', [
                                    'events' => $timeline,
                                    'totalMs' => $totalMs,
                                ])
                            </div>
                        @endif
                    </div>

                    <div class="min-h-0 overflow-auto border-t border-zinc-800 bg-zinc-950 px-4 py-3" style="height: {{ $this->getDetailPanePct() }}%; min-height: 120px">
                        @if ($this->sourceRequest)
                            @include('context-logging-filament-ui::components.source.viewer')
                        @elseif (! $selectedEvent)
                            <div class="text-xs text-zinc-500">Click a timeline event for details</div>
                        @else
                            @include('context-logging-filament-ui::components.details.event', ['event' => $selectedEvent])
                        @endif
                    </div>
                </div>
            @endif
        </main>
    </div>
</div>

@php
    // helper available on page via method — blade calls $this->formatDuration through a local closure if needed
@endphp
