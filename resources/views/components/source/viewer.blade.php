@php
    $source = $this->sourceFile;
@endphp

<div class="space-y-2">
    <div class="flex items-start justify-between gap-2">
        <div class="min-w-0">
            <div class="truncate text-xs font-semibold text-zinc-100">
                @if (is_array($source) && isset($source['display_path']))
                    {{ $source['display_path'] }}:{{ $source['line'] ?? '' }}
                @else
                    Source
                @endif
            </div>
            @if (is_array($source) && ! empty($source['root_path']))
                <div class="truncate text-[10px] text-zinc-500">App root: {{ $source['root_path'] }}</div>
            @endif
            @if (is_array($source) && ! empty($source['meta']['blade_path']))
                <div class="truncate text-[10px] text-zinc-500">
                    Blade: {{ $source['meta']['blade_path'] }}
                    @if (! empty($source['meta']['compiled_path']))
                        · compiled {{ $source['meta']['compiled_path'] }}
                    @endif
                </div>
            @endif
            @if (is_array($source) && ! empty($source['meta']['related_symbol']))
                <div class="truncate text-[10px] text-violet-400">Related: {{ $source['meta']['related_symbol'] }}</div>
            @endif
        </div>
        <div class="flex shrink-0 items-center gap-1">
            @if (is_array($source) && isset($source['lines']))
                <button
                    type="button"
                    x-data
                    @click="navigator.clipboard.writeText(@js(collect($source['lines'])->pluck('text')->implode("\n")))"
                    class="rounded border border-zinc-700 px-2 py-0.5 text-[10px] text-zinc-400 hover:bg-zinc-900"
                >
                    Copy
                </button>
            @endif
            <button type="button" wire:click="closeSource" class="rounded border border-zinc-700 px-2 py-0.5 text-[10px] text-zinc-400 hover:bg-zinc-900">Close</button>
        </div>
    </div>

    @if (is_array($source) && isset($source['error']))
        <div class="rounded border border-red-900 bg-red-950/30 px-2 py-1.5 text-xs text-red-300">{{ $source['error'] }}</div>
    @elseif (is_array($source) && isset($source['lines']))
        <div
            class="max-h-[min(70vh,480px)] overflow-auto rounded border border-zinc-800 bg-[#0b0d10] font-mono text-[11px] leading-5"
            x-data
            x-init="$nextTick(() => { const el = $el.querySelector('[data-active-line]'); if (el) el.scrollIntoView({ block: 'center' }); })"
        >
            @foreach ($source['lines'] as $line)
                @php $active = ($line['number'] ?? null) === ($source['line'] ?? null); @endphp
                <div @class([
                    'grid grid-cols-[4rem_minmax(0,1fr)]',
                    'bg-amber-950/70 text-amber-100' => $active,
                    'text-zinc-300' => ! $active,
                ]) @if ($active) data-active-line @endif>
                    <span class="select-none border-r border-zinc-800 px-2 text-right text-zinc-600">{{ $line['number'] }}</span>
                    <span class="min-w-0 px-3 whitespace-pre-wrap">{!! $this->highlightPhp((string) ($line['text'] ?? '')) !!}</span>
                </div>
            @endforeach
        </div>
    @else
        <div class="text-xs text-zinc-500">Unable to load source</div>
    @endif
</div>
