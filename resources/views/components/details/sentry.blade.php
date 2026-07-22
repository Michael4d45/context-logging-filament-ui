<div class="overflow-hidden rounded-md border border-rose-900/50">
    <div class="flex flex-wrap items-center gap-2 border-b border-zinc-800/80 bg-zinc-900/60 px-3 py-2 text-xs">
        <span class="font-semibold">Sentry</span>
        <span class="max-w-[360px] truncate rounded bg-zinc-800 px-1.5 py-0.5 font-mono text-[11px] text-rose-300">
            {{ $context['exception'] ?? $message }}
        </span>
    </div>
    <div class="space-y-2 p-3 text-xs">
        @if (! empty($context['message']))
            <div class="text-rose-200">{{ $context['message'] }}</div>
        @endif
        @if (! empty($context['file']))
            <button
                type="button"
                wire:click="openSource(path: @js((string) $context['file']), line: {{ isset($context['line']) ? (int) $context['line'] : 'null' }})"
                class="font-mono text-[11px] text-zinc-500 hover:text-sky-300 hover:underline"
            >
                {{ $context['file'] }}{{ isset($context['line']) ? ':'.$context['line'] : '' }}
            </button>
        @endif
        @include('context-logging-filament-ui::components.details.json-viewer', [
            'value' => collect($context)->only(['tags', 'breadcrumbs', 'extra', 'contexts', 'user', 'sentry_event_id'])->filter()->all(),
            'title' => 'Sentry meta',
        ])
    </div>
</div>
