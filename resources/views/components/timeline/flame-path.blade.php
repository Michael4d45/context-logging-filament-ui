@php
    // Simplified / experimental execution-path flame: stack rows by event order with depth from trace length.
    // Not feature-parity with the React FlameChartView — use Flamegraph + Profile for measured stacks.
    $rows = [];
    foreach ($events as $event) {
        $trace = $event['context']['trace'] ?? [];
        $depth = is_array($trace) ? min(count($trace), 12) : 0;
        $rows[] = [
            'event' => $event,
            'depth' => $depth,
            'start' => (float) ($event['start_ms'] ?? 0),
            'dur' => max((float) ($event['duration_ms'] ?? 1), 1),
        ];
    }
@endphp

<div class="space-y-0.5">
    @forelse ($rows as $row)
        @php
            $event = $row['event'];
            $left = min(100, max(0, ($row['start'] / max($totalMs, 1)) * 100));
            $width = min(100 - $left, max(0.5, ($row['dur'] / max($totalMs, 1)) * 100));
            $pad = $row['depth'] * 10;
            $selected = $this->selectedEventIndex === ($event['index'] ?? null);
        @endphp
        <button
            type="button"
            wire:click="selectEvent({{ (int) $event['index'] }})"
            @class([
                'relative block w-full rounded px-1 py-0.5 text-left text-[11px] hover:bg-zinc-900/60',
                'bg-zinc-900 ring-1 ring-zinc-700' => $selected,
            ])
            style="padding-left: {{ 4 + $pad }}px"
        >
            <span class="relative block h-5 overflow-hidden rounded bg-zinc-900/50">
                <span
                    class="absolute inset-y-0 flex items-center truncate rounded bg-indigo-700/70 px-1 font-mono text-[10px] text-indigo-50"
                    style="left: {{ $left }}%; width: {{ $width }}%"
                    title="{{ $event['label'] ?? $event['message'] ?? '' }}"
                >
                    {{ \Illuminate\Support\Str::limit($event['label'] ?? $event['message'] ?? '', 40) }}
                </span>
            </span>
        </button>
    @empty
        <div class="text-xs text-zinc-500">No events</div>
    @endforelse
</div>
