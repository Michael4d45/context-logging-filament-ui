@php
    $sql = (string) ($context['SQL'] ?? $context['sql'] ?? $context['query'] ?? '');
    $bindings = $context['bindings'] ?? $context['bindings_json'] ?? null;
    $time = $context['execution_time'] ?? $context['time'] ?? $context['duration_ms'] ?? null;
@endphp

<div class="overflow-hidden rounded-md border border-sky-900/50">
    <div class="flex flex-wrap items-center gap-2 border-b border-zinc-800/80 bg-zinc-900/60 px-3 py-2 text-xs">
        <span class="font-semibold">SQL</span>
        @if ($time !== null)
            <span class="rounded bg-zinc-800 px-1.5 py-0.5 font-mono text-[11px] text-zinc-300">{{ $time }}</span>
        @endif
    </div>
    <div class="space-y-3 p-3">
        <pre class="overflow-auto rounded bg-zinc-950/80 p-3 font-mono text-[11px] leading-relaxed whitespace-pre-wrap text-zinc-200">{!! $this->highlightSql($sql) !!}</pre>
        @if ($bindings)
            <div class="font-mono text-[11px] text-zinc-400">bindings: {{ json_encode($bindings) }}</div>
        @endif
    </div>
</div>
