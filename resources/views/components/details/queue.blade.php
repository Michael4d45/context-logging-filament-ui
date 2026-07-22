<div class="overflow-hidden rounded-md border border-orange-900/40">
    <div class="flex flex-wrap items-center gap-2 border-b border-zinc-800/80 bg-zinc-900/60 px-3 py-2 text-xs">
        <span class="font-semibold">Queue</span>
        <span class="rounded bg-zinc-800 px-1.5 py-0.5 font-mono text-[11px] text-orange-300">{{ $context['event'] ?? 'queue' }}</span>
        @if (! empty($context['job']))
            <span class="max-w-[220px] truncate rounded bg-zinc-800 px-1.5 py-0.5 font-mono text-[11px]">{{ $context['job'] }}</span>
        @endif
    </div>
    <div class="space-y-2 p-3 text-xs">
        @if (! empty($context['exception']))
            <div class="rounded border border-red-900/60 bg-red-950/40 px-2 py-1.5 text-red-300">{{ $context['exception'] }}</div>
        @endif
        @include('context-logging-filament-ui::components.details.json-viewer', ['value' => collect($context)->except(['trace', 'exception'])->all(), 'title' => 'Context'])
    </div>
</div>
