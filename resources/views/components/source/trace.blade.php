<div class="overflow-hidden rounded-md border border-zinc-800">
    <div class="border-b border-zinc-800/80 bg-zinc-900/60 px-3 py-2 text-xs font-semibold tracking-wide text-zinc-100">
        Trace source
    </div>
    <ol class="max-h-48 space-y-0.5 overflow-auto p-2 font-mono text-[10px] text-zinc-500">
        @foreach (array_slice($trace, 0, 24) as $frame)
            @php
                $match = null;
                if (is_string($frame)) {
                    preg_match('/^(.*\.php)(?: \(compiled\))?:(\d+)$/', $frame, $match);
                }
            @endphp
            <li>
                @if ($match)
                    <button
                        type="button"
                        wire:click="openSource(path: @js($match[1]), line: {{ (int) $match[2] }})"
                        class="text-left hover:text-sky-300 hover:underline"
                    >
                        {{ $frame }}
                    </button>
                @else
                    {{ is_scalar($frame) ? $frame : json_encode($frame) }}
                @endif
            </li>
        @endforeach
    </ol>
</div>
