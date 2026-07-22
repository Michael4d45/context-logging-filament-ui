<div class="overflow-hidden rounded-md border border-pink-900/40">
    <div class="border-b border-zinc-800/80 bg-zinc-900/60 px-3 py-2 text-xs font-semibold">User</div>
    <div class="p-3">
        @include('context-logging-filament-ui::components.details.json-viewer', ['value' => $context, 'title' => 'Context', 'defaultOpen' => true])
    </div>
</div>
