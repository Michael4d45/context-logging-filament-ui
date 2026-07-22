<div class="overflow-hidden rounded-md border border-cyan-900/40">
    <div class="flex flex-wrap items-center gap-2 border-b border-zinc-800/80 bg-zinc-900/60 px-3 py-2 text-xs">
        <span class="font-semibold">Telegram</span>
        @if (! empty($context['dropped']))
            <span class="rounded bg-zinc-800 px-1.5 py-0.5 text-[11px] text-amber-300">captured</span>
        @endif
    </div>
    <div class="space-y-2 p-3 text-xs">
        <div class="whitespace-pre-wrap text-zinc-200">{{ $context['message'] ?? $message }}</div>
        @include('context-logging-filament-ui::components.details.json-viewer', [
            'value' => collect($context)->except(['message', 'trace'])->all(),
            'title' => 'Meta',
        ])
    </div>
</div>
