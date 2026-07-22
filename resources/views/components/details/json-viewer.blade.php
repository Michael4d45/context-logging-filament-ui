@php
    $title = $title ?? 'JSON';
    $defaultOpen = $defaultOpen ?? false;
    $encoded = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
@endphp

<details @if ($defaultOpen) open @endif class="rounded border border-zinc-800 bg-zinc-950/50">
    <summary class="cursor-pointer px-2 py-1 text-[11px] text-zinc-400 hover:text-zinc-200">{{ $title }}</summary>
    <pre class="overflow-auto border-t border-zinc-800 p-2 font-mono text-[11px] leading-relaxed whitespace-pre-wrap text-zinc-300">{{ $encoded === false ? '' : $encoded }}</pre>
</details>
