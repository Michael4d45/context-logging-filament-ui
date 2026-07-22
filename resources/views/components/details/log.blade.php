@php
    $rest = collect($context)->except(['trace'])->all();
    $empty = $rest === [];
@endphp

<div class="overflow-hidden rounded-md border border-indigo-900/40">
    <div class="flex flex-wrap items-center gap-2 border-b border-zinc-800/80 bg-zinc-900/60 px-3 py-2 text-xs">
        <span class="font-semibold">Log</span>
        <span class="rounded bg-zinc-800 px-1.5 py-0.5 font-mono text-[11px]">{{ $level }}</span>
        <span class="max-w-[280px] truncate text-zinc-200">{{ $message }}</span>
    </div>
    <div class="p-3">
        @if ($empty)
            <div class="text-xs text-zinc-500">No additional context</div>
        @else
            @include('context-logging-filament-ui::components.details.json-viewer', ['value' => $rest, 'title' => 'Context', 'defaultOpen' => true])
        @endif
    </div>
</div>
