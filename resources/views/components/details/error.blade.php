@php
    use Michael4d45\ContextLoggingFilamentUi\Support\SqlExceptionParser;

    $sqlException = SqlExceptionParser::find($message, $context);
@endphp

<div class="overflow-hidden rounded-md border border-red-900/50">
    <div class="border-b border-zinc-800/80 bg-zinc-900/60 px-3 py-2 text-xs">
        <span class="font-semibold">Error</span>
        <span class="ml-2 max-w-[360px] truncate text-red-300">{{ $sqlException['summary'] ?? $message }}</span>
    </div>
    <div class="space-y-2 p-3 text-xs">
        @if ($sqlException)
            <div class="overflow-hidden rounded border border-red-900/40">
                <div class="border-b border-zinc-800/80 bg-zinc-900/60 px-3 py-1.5 text-[10px] font-semibold uppercase tracking-wide text-red-300">
                    Failed SQL
                </div>
                <pre class="overflow-x-auto p-3 font-mono text-[11px] leading-relaxed whitespace-pre-wrap text-zinc-200">{!! $this->highlightSql($sqlException['sql']) !!}</pre>
            </div>
        @elseif (! empty($context['message']))
            <div class="text-red-200">{{ $context['message'] }}</div>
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
            'value' => collect($context)->except(['trace'])->all(),
            'title' => 'Context',
            'defaultOpen' => true,
        ])
    </div>
</div>
