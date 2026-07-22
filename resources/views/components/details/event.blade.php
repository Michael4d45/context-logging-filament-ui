@php
    $type = $event['type'] ?? 'log';
    $context = is_array($event['context'] ?? null) ? $event['context'] : [];
    $message = (string) ($event['message'] ?? '');
    $level = (string) ($event['level'] ?? 'debug');
    $trace = is_array($context['trace'] ?? null) ? $context['trace'] : [];
@endphp

<div class="space-y-3">
    <div class="text-[11px] text-zinc-500">
        <span class="uppercase">{{ $type }}</span>
        · {{ number_format((float) ($event['start_ms'] ?? 0), 1) }}ms
        · {{ strtoupper($level) }}
        · {{ $message }}
    </div>

    @includeFirst([
        'context-logging-filament-ui::components.details.'.$type,
        'context-logging-filament-ui::components.details.log',
    ], [
        'event' => $event,
        'context' => $context,
        'message' => $message,
        'level' => $level,
    ])

    @if ($trace !== [])
        @include('context-logging-filament-ui::components.source.trace', ['trace' => $trace])
    @endif
</div>
