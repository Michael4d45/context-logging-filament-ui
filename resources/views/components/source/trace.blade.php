@php
    use Michael4d45\ContextLoggingFilamentUi\Support\TraceFilter;

    $filtered = TraceFilter::filter(array_values(array_filter(
        $trace,
        fn ($frame): bool => is_string($frame) && $frame !== '',
    )));
@endphp

<div class="overflow-hidden rounded-md border border-zinc-800">
    <div class="border-b border-zinc-800/80 bg-zinc-900/60 px-3 py-2 text-xs font-semibold tracking-wide text-zinc-100">
        Trace source
        @if (count($filtered) < count($trace))
            <span class="ml-2 font-normal text-zinc-500">({{ count($filtered) }} app frames)</span>
        @endif
    </div>
    <ol class="max-h-48 space-y-0.5 overflow-auto p-2 font-mono text-[10px] text-zinc-500">
        @forelse (array_slice($filtered, 0, 24) as $index => $frame)
            @php
                $match = null;
                if (is_string($frame)) {
                    preg_match('/^(.*\.php)(?: \(compiled\))?:(\d+)$/', $frame, $match);
                }
            @endphp
            <li>
                <span class="mr-1 text-zinc-600">#{{ $index + 1 }}</span>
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
        @empty
            <li class="px-1 py-2 text-zinc-600">No application trace frames</li>
        @endforelse
    </ol>
</div>
