@php
    $isRequest = ($event['type'] ?? '') === 'request';
@endphp

<div class="overflow-hidden rounded-md border border-indigo-900/40">
    <div class="border-b border-zinc-800/80 bg-zinc-900/60 px-3 py-2 text-xs font-semibold">
        {{ $isRequest ? 'Request' : 'Response' }}
    </div>
    <div class="space-y-2 p-3 text-xs">
        @if ($isRequest)
            <div class="font-mono text-zinc-300">{{ $context['method'] ?? '' }} {{ $context['path'] ?? $context['url'] ?? '' }}</div>
        @else
            <div class="font-mono text-zinc-300">status {{ $context['status_code'] ?? $context['status'] ?? '' }}</div>
        @endif
        @include('context-logging-filament-ui::components.details.json-viewer', ['value' => $context, 'title' => 'Context', 'defaultOpen' => true])
    </div>
</div>
