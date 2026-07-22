<div class="overflow-hidden rounded-md border border-amber-900/40">
    <div class="flex flex-wrap items-center gap-2 border-b border-zinc-800/80 bg-zinc-900/60 px-3 py-2 text-xs">
        <span class="font-semibold">Cache</span>
        <span class="rounded bg-zinc-800 px-1.5 py-0.5 font-mono text-[11px] text-amber-300">{{ $context['event'] ?? 'cache' }}</span>
        @if (! empty($context['key']))
            <span class="max-w-[240px] truncate rounded bg-zinc-800 px-1.5 py-0.5 font-mono text-[11px]">{{ $context['key'] }}</span>
        @endif
    </div>
    <div class="p-3 text-xs text-zinc-300">
        @if (isset($context['expiration']))
            expiration: {{ $context['expiration'] }}s
        @endif
    </div>
</div>
