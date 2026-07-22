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
        </div>
        <button type="button" wire:click="closeSource" class="rounded border border-zinc-700 px-2 py-0.5 text-[10px] text-zinc-400 hover:bg-zinc-900">Close</button>
    </div>

    @if (is_array($source) && isset($source['error']))
        <div class="rounded border border-red-900 bg-red-950/30 px-2 py-1.5 text-xs text-red-300">{{ $source['error'] }}</div>
    @elseif (is_array($source) && isset($source['lines']))
        <div class="overflow-auto rounded border border-zinc-800 bg-[#0b0d10] font-mono text-[11px] leading-5">
            @foreach ($source['lines'] as $line)
                @php $active = ($line['number'] ?? null) === ($source['line'] ?? null); @endphp
                <div @class([
                    'grid grid-cols-[4rem_minmax(0,1fr)]',
                    'bg-amber-950/70 text-amber-100' => $active,
                    'text-zinc-300' => ! $active,
                ])>
                    <span class="select-none border-r border-zinc-800 px-2 text-right text-zinc-600">{{ $line['number'] }}</span>
                    <span class="min-w-0 px-3 whitespace-pre-wrap">{!! $this->highlightPhp((string) ($line['text'] ?? '')) !!}</span>
                </div>
            @endforeach
        </div>
    @else
        <div class="text-xs text-zinc-500">Unable to load source</div>
    @endif
</div>
