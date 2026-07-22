@php
    $typeColors = [
        'sql' => 'bg-sky-600/80',
        'http' => 'bg-emerald-600/80',
        'request' => 'bg-indigo-600/80',
        'response' => 'bg-indigo-500/70',
        'cache' => 'bg-amber-600/80',
        'queue' => 'bg-orange-600/80',
        'user' => 'bg-pink-600/80',
        'error' => 'bg-red-600/80',
        'sentry' => 'bg-rose-600/80',
        'telegram' => 'bg-cyan-600/80',
        'mail' => 'bg-violet-600/80',
        'log' => 'bg-zinc-500/80',
    ];
@endphp

<div class="space-y-1">
    @foreach ($events as $event)
        @php
            $start = (float) ($event['start_ms'] ?? 0);
            $dur = max((float) ($event['duration_ms'] ?? 0.5), 0.5);
            $left = min(100, max(0, ($start / max($totalMs, 1)) * 100));
            $width = min(100 - $left, max(0.4, ($dur / max($totalMs, 1)) * 100));
            $color = $typeColors[$event['type'] ?? 'log'] ?? 'bg-zinc-500/80';
            $selected = $this->selectedEventIndex === ($event['index'] ?? null);
        @endphp
        <button
            type="button"
            wire:click="selectEvent({{ (int) $event['index'] }})"
            @class([
                'grid w-full grid-cols-[9rem_minmax(0,1fr)_3.5rem] items-center gap-2 rounded px-1 py-0.5 text-left text-[11px] hover:bg-zinc-900/80',
                'bg-zinc-900 ring-1 ring-zinc-700' => $selected,
            ])
        >
            <span class="truncate font-mono text-zinc-400" title="{{ $event['label'] ?? $event['message'] ?? '' }}">
                <span class="uppercase text-zinc-500">{{ $event['type'] ?? 'log' }}</span>
                {{ \Illuminate\Support\Str::limit($event['label'] ?? $event['message'] ?? '', 28) }}
            </span>
            <span class="relative h-3 overflow-hidden rounded bg-zinc-900/80">
                <span class="absolute inset-y-0 rounded {{ $color }}" style="left: {{ $left }}%; width: {{ $width }}%"></span>
            </span>
            <span class="text-right text-zinc-500">{{ number_format($start, 1) }}</span>
        </button>
    @endforeach
</div>
