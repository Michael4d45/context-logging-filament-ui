@php
    $request = is_array($context['request'] ?? null) ? $context['request'] : [];
    $response = is_array($context['response'] ?? null) ? $context['response'] : [];
@endphp

<div class="overflow-hidden rounded-md border border-emerald-900/40">
    <div class="flex flex-wrap items-center gap-2 border-b border-zinc-800/80 bg-zinc-900/60 px-3 py-2 text-xs">
        <span class="font-semibold">HTTP</span>
        <span class="rounded bg-zinc-800 px-1.5 py-0.5 font-mono text-[11px]">{{ strtoupper((string) ($request['method'] ?? 'GET')) }}</span>
        <span class="max-w-[28rem] truncate font-mono text-[11px] text-zinc-300">{{ $request['url'] ?? $request['path'] ?? '' }}</span>
        @if (isset($response['status']) || isset($response['status_code']))
            <span class="rounded bg-zinc-800 px-1.5 py-0.5 font-mono text-[11px]">{{ $response['status'] ?? $response['status_code'] }}</span>
        @endif
    </div>
    <div class="space-y-3 p-3 text-xs">
        @include('context-logging-filament-ui::components.details.json-viewer', ['value' => $request, 'title' => 'Request'])
        @include('context-logging-filament-ui::components.details.json-viewer', ['value' => $response, 'title' => 'Response'])
    </div>
</div>
