@php
    $profile = is_array($this->detail['profile'] ?? null) ? $this->detail['profile'] : null;
    $profileUrl = $this->measuredProfileUrl($profile);
    $profileVendor = is_string($profile['vendor'] ?? null) ? $profile['vendor'] : 'spx';
    $allEvents = is_array($this->detail['timeline'] ?? null) ? $this->detail['timeline'] : [];
@endphp

@if ($profileUrl === null)
    <div class="rounded border border-violet-900/50 bg-violet-950/20 px-3 py-4 text-xs text-violet-200">
        @if ($profile !== null && ($profile['vendor'] ?? null) === 'xdebug')
            This emit has an Xdebug cachegrind profile but it could not be loaded. Mount
            <code class="text-violet-100">xdebug_output_dir</code> on the explorer host and ensure the cachegrind file is readable.
        @else
            This emit has no measured profile id (SPX full report or Xdebug cachegrind). Enable profiling to use the profiler-backed flamegraph.
        @endif
    </div>
@else
    <div
        wire:ignore
        x-data="clfuProfileFlameChart({
            profileUrl: @js($profileUrl),
            events: @js($events),
            allEvents: @js($allEvents),
            eventTotalMs: @js($totalMs),
            selectedIndex: @js($this->selectedEventIndex),
        })"
        class="space-y-2"
    >
        <template x-if="loading">
            <div class="text-xs text-violet-300">Loading measured profile call frames…</div>
        </template>

        <template x-if="!loading && error">
            <div class="rounded border border-red-900 bg-red-950/30 px-3 py-2 text-xs text-red-300" x-text="error"></div>
        </template>

        <template x-if="!loading && !error && profile">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[10px] text-zinc-500">
                    <span class="font-medium text-violet-300">Measured by {{ strtoupper($profileVendor) }}</span>
                    <span x-text="Number(profile.recorded_call_count || 0).toLocaleString() + ' calls recorded'"></span>
                    <span x-text="frameLayout.visibleFrameCount.toLocaleString() + ' visible frames'"></span>
                    <span x-text="'≥ ' + formatDuration(profile.min_duration_ms)"></span>
                    <span x-text="(profile.event_markers_ms || []).length.toLocaleString() + ' measured event anchors'"></span>
                    <button
                        type="button"
                        @click="toggleVendor()"
                        :aria-pressed="collapseVendor"
                        :class="collapseVendor
                            ? 'border-amber-700/70 bg-amber-950/40 text-amber-200'
                            : 'border-zinc-700 text-zinc-400 hover:border-zinc-600 hover:text-zinc-200'"
                        class="rounded border px-1.5 py-0.5 text-[10px]"
                        title="Hide framework/package frames and compact application call depths"
                    >
                        <span x-text="(collapseVendor ? 'Show' : 'Collapse') + ' vendor (' + frameLayout.vendorFrameCount.toLocaleString() + ')'"></span>
                    </button>
                    <button
                        type="button"
                        @click="toggleDupes()"
                        :aria-pressed="collapseDupes"
                        :class="collapseDupes
                            ? 'border-amber-700/70 bg-amber-950/40 text-amber-200'
                            : 'border-zinc-700 text-zinc-400 hover:border-zinc-600 hover:text-zinc-200'"
                        class="rounded border px-1.5 py-0.5 text-[10px]"
                        title="Recursively merge child frames that resolve to the same source file/line as their nearest visible ancestor"
                    >
                        <span x-text="(collapseDupes ? 'Show' : 'Collapse') + ' same-source (' + frameLayout.dupeFrameCount.toLocaleString() + ')'"></span>
                    </button>
                    <span class="ml-auto" x-text="(profile.metadata?.method || '') + ' ' + (profile.metadata?.uri || '')"></span>
                </div>

                <div class="flex items-center justify-between gap-2 text-[10px] text-zinc-500">
                    <span x-text="formatDuration(viewStart)"></span>
                    <span class="flex items-center gap-2">
                        <span class="hidden text-zinc-600 sm:inline">
                            scroll: zoom · drag / shift+scroll: pan · double-click: reset
                        </span>
                        <template x-if="view">
                            <button
                                type="button"
                                @click="resetZoom()"
                                class="rounded border border-violet-800/60 bg-violet-950/40 px-1.5 py-0.5 text-violet-200 hover:border-violet-600 hover:text-violet-100"
                            >
                                <span x-text="'Reset zoom · ' + formatDuration(viewSpan) + ' window'"></span>
                            </button>
                        </template>
                    </span>
                    <span x-text="formatDuration(viewEnd)"></span>
                </div>

                <div
                    x-ref="chart"
                    class="cursor-grab space-y-2 select-none"
                    style="touch-action: pan-y"
                    @pointerdown="onPointerDown($event)"
                    @pointermove="onPointerMove($event)"
                    @pointerup="onPointerUp()"
                    @pointercancel="onPointerUp()"
                    @click.capture="onClickCapture($event)"
                    @dblclick="resetZoom()"
                >
                    {{-- Event marker rail --}}
                    <div class="relative h-5 overflow-hidden rounded border border-zinc-800/80 bg-zinc-900/80" title="Context-log events">
                        <template x-for="event in events.filter(e => inView(alignedStarts.get(e.index) ?? e.start_ms, eventDuration(e)))" :key="event.index">
                            <button
                                type="button"
                                @click="selectEvent(event)"
                                :title="`${event.type}: ${event.label ?? event.message}\nProfiler position ${formatDuration(alignedStarts.get(event.index) ?? event.start_ms)} + ${formatDuration(eventDuration(event))}`"
                                :class="[
                                    'absolute top-0.5 h-4 rounded-sm opacity-90 hover:z-20 hover:brightness-125',
                                    typeColors[event.type] || 'bg-zinc-500',
                                    currentSelectedIndex() === event.index ? 'z-10 ring-1 ring-white ring-offset-1 ring-offset-zinc-950' : '',
                                ]"
                                :style="timeBar(alignedStarts.get(event.index) ?? event.start_ms, eventDuration(event))"
                            ></button>
                        </template>
                        <span class="pointer-events-none absolute top-0.5 left-1 text-[9px] text-zinc-400">events</span>
                    </div>

                    {{-- SPX flame rows --}}
                    <div class="relative">
                        <div class="space-y-0.5">
                            <template x-if="frameLayout.frameRows.length === 0">
                                <div class="rounded bg-zinc-900/60 px-2 py-3 text-center text-[10px] text-zinc-500">
                                    All visible profile frames are vendor/framework frames.
                                </div>
                            </template>
                            <template x-for="[depth, row] in frameLayout.frameRows" :key="depth">
                                <div class="relative h-5 overflow-hidden rounded bg-zinc-900/60" :title="`Displayed row ${depth}`">
                                    <template x-for="(frame, index) in row.filter(f => inView(f.start_ms, f.duration_ms))" :key="`${frame.start_ms}-${frame.function}-${index}`">
                                        <button
                                            type="button"
                                            @click="openFrame(frame)"
                                            :title="`${frame.function}\n${formatDuration(frame.start_ms)} – ${formatDuration(frame.start_ms + frame.duration_ms)}\nInclusive ${formatDuration(frame.duration_ms)} · self ${formatDuration(frame.self_ms)}`"
                                            :class="[
                                                'absolute top-0 flex h-5 items-center overflow-hidden rounded-sm border border-zinc-950/70 px-1 text-left text-[9px] leading-none text-zinc-950/80 hover:brightness-110',
                                                frameColor(frame.function),
                                                selectedFrame === frame ? 'ring-1 ring-inset ring-zinc-100' : '',
                                            ]"
                                            :style="timeBar(frame.start_ms, frame.duration_ms)"
                                        >
                                            <span class="truncate" x-text="shortFrame(frame.function)"></span>
                                        </button>
                                    </template>
                                </div>
                            </template>
                        </div>

                        <div class="pointer-events-none absolute inset-0 overflow-hidden">
                            <template x-for="event in events.filter(e => inView(alignedStarts.get(e.index) ?? e.start_ms, 0))" :key="'line-'+event.index">
                                <div
                                    :class="[
                                        'absolute top-0 h-full border-l opacity-70',
                                        currentSelectedIndex() === event.index ? 'z-10 border-l-2 border-white opacity-100' : 'border-zinc-200/40',
                                    ]"
                                    :style="`left: ${(((alignedStarts.get(event.index) ?? event.start_ms) - viewStart) / viewSpan) * 100}%`"
                                ></div>
                            </template>
                        </div>
                    </div>

                    <template x-if="selectedFrame">
                        <div class="flex flex-wrap gap-x-3 rounded border border-zinc-800 bg-zinc-900/70 px-2 py-1 text-[10px] text-zinc-400">
                            <span class="font-mono text-zinc-200" x-text="selectedFrame.function"></span>
                            <span x-text="'start ' + formatDuration(selectedFrame.start_ms)"></span>
                            <span x-text="'inclusive ' + formatDuration(selectedFrame.duration_ms)"></span>
                            <span x-text="'self ' + formatDuration(selectedFrame.self_ms)"></span>
                            <span x-text="'depth ' + selectedFrame.depth"></span>
                        </div>
                    </template>

                    {{-- Bottom event lanes --}}
                    <div class="space-y-0.5 border-t border-zinc-800 pt-1.5">
                        <template x-for="lane in Array.from({ length: placedLanes.laneCount }, (_, i) => i)" :key="'lane-'+lane">
                            <div class="relative h-5 overflow-hidden rounded bg-zinc-900/60">
                                <template x-for="item in placedLanes.placed.filter(p => p.lane === lane && inView(p.startMs, p.endMs - p.startMs))" :key="item.event.index">
                                    <button
                                        type="button"
                                        @click="selectEvent(item.event)"
                                        :title="`${item.event.type}: ${item.event.label ?? item.event.message}\n${formatDuration(item.startMs)} + ${formatDuration(item.endMs - item.startMs)}`"
                                        :class="[
                                            'absolute top-0.5 flex h-4 items-center overflow-hidden rounded-sm px-1 text-left text-[9px] leading-none text-zinc-100/90 hover:brightness-110',
                                            typeColors[item.event.type] || 'bg-zinc-500',
                                            currentSelectedIndex() === item.event.index ? 'ring-1 ring-zinc-100 ring-offset-1 ring-offset-zinc-950' : '',
                                        ]"
                                        :style="timeBar(item.startMs, item.endMs - item.startMs)"
                                    >
                                        <span class="truncate" x-text="item.event.label ?? item.event.message"></span>
                                    </button>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="text-[10px] text-zinc-600">
                    Event rail + bottom lanes: context-log events · middle: actual SPX call
                    spans · vertical lines share one request-relative timeline · click to inspect ·
                    scroll to zoom at the cursor, drag or shift+scroll to pan, double-click or
                    Reset to zoom out
                </div>
            </div>
        </template>
    </div>

    @script
    <script>
        Alpine.data('clfuProfileFlameChart', (config) => ({
            profileUrl: config.profileUrl,
            events: config.events ?? [],
            allEvents: config.allEvents ?? [],
            eventTotalMs: config.eventTotalMs ?? 1,
            selectedIndex: config.selectedIndex ?? null,
            profile: null,
            loading: false,
            error: null,
            selectedFrame: null,
            collapseVendor: true,
            collapseDupes: true,
            view: null,
            drag: null,
            suppressClick: false,
            vendorPrefixes: [
                'Brick\\', 'Carbon\\', 'Composer\\', 'Doctrine\\', 'Filament\\', 'GuzzleHttp\\',
                'Illuminate\\', 'Laravel\\', 'League\\', 'Livewire\\', 'Michael4d45\\', 'Monolog\\',
                'Psr\\', 'Ramsey\\', 'Sentry\\', 'Spatie\\', 'Symfony\\',
            ],
            typeColors: {
                sql: 'bg-sky-500', http: 'bg-violet-500', cache: 'bg-amber-500', mail: 'bg-pink-500',
                queue: 'bg-emerald-500', request: 'bg-zinc-400', response: 'bg-fuchsia-500', user: 'bg-teal-500',
                error: 'bg-red-500', sentry: 'bg-red-600', telegram: 'bg-sky-600', log: 'bg-indigo-400',
            },
            flamePalette: ['bg-orange-600', 'bg-amber-600', 'bg-red-600', 'bg-rose-600', 'bg-yellow-600', 'bg-orange-700'],

            init() {
                this.loadProfile();
                this.$nextTick(() => this.bindWheel());
            },

            currentSelectedIndex() {
                try {
                    return this.$wire?.selectedEventIndex ?? this.selectedIndex;
                } catch {
                    return this.selectedIndex;
                }
            },

            async loadProfile() {
                if (!this.profileUrl) {
                    this.error = 'This emit has no SPX full-report id.';
                    return;
                }
                this.loading = true;
                this.error = null;
                this.profile = null;
                this.selectedFrame = null;
                this.view = null;
                try {
                    const res = await fetch(this.profileUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (!res.ok) {
                        const body = await res.json().catch(() => ({}));
                        throw new Error(body.message || `HTTP ${res.status}`);
                    }
                    const data = await res.json();
                    this.profile = data.profile ?? data;
                } catch (e) {
                    this.error = e instanceof Error ? e.message : 'Unable to load SPX profile';
                } finally {
                    this.loading = false;
                    this.$nextTick(() => this.bindWheel());
                }
            },

            bindWheel() {
                const el = this.$refs.chart;
                if (!el || el._clfuWheelBound) return;
                el._clfuWheelBound = true;
                el.addEventListener('wheel', (e) => {
                    e.preventDefault();
                    const total = this.totalMs;
                    const rect = el.getBoundingClientRect();
                    const fraction = Math.min(1, Math.max(0, (e.clientX - rect.left) / rect.width));
                    const start = this.view?.start ?? 0;
                    const end = this.view?.end ?? total;
                    const span = end - start;
                    if (e.shiftKey) {
                        const delta = ((e.deltaY || e.deltaX) / rect.width) * span;
                        this.view = this.clampWindow(start + delta, end + delta, total);
                        return;
                    }
                    const minSpan = Math.max(0.05, total / 20000);
                    const nextSpan = Math.min(total, Math.max(minSpan, span * Math.exp(e.deltaY * 0.0015)));
                    const anchor = start + fraction * span;
                    this.view = this.clampWindow(anchor - fraction * nextSpan, anchor + (1 - fraction) * nextSpan, total);
                }, { passive: false });
            },

            clampWindow(start, end, total) {
                const span = end - start;
                if (span >= total) return null;
                if (start < 0) return { start: 0, end: span };
                if (end > total) return { start: total - span, end: total };
                return { start, end };
            },

            formatDuration(ms) {
                if (ms == null || Number.isNaN(Number(ms))) return '—';
                const value = Number(ms);
                if (value >= 1000) return `${(value / 1000).toFixed(2)}s`;
                return `${value.toFixed(value < 10 ? 2 : 1)}ms`;
            },
            eventDuration(event) { return event.duration_ms ?? 2; },
            shortFrame(frame) {
                const bare = String(frame).replaceAll('\\', '/');
                const base = bare.includes('/') ? bare.slice(bare.lastIndexOf('/') + 1) : bare;
                return base.length > 48 ? `${base.slice(0, 45)}…` : base;
            },
            frameColor(frame) {
                let h = 0;
                for (let i = 0; i < frame.length; i++) h = (h * 31 + frame.charCodeAt(i)) | 0;
                return this.flamePalette[Math.abs(h) % this.flamePalette.length];
            },
            isNamespacedSymbol(name) {
                if (!name.includes('\\') || name.includes('.php') || name === '{closure}') return false;
                return /^[A-Za-z_][A-Za-z0-9_\\]*(::.+)?$/.test(name);
            },
            isVendorFrame(frame) {
                const name = String(frame.function).replaceAll('\\', '/');
                if (name.includes('/vendor/') || name.includes('/extra-packages/vendor/')) return true;
                if (frame.function === '{closure}') return true;
                return this.vendorPrefixes.some((prefix) => String(frame.function).startsWith(prefix));
            },

            get framesById() {
                const map = new Map();
                for (const frame of this.profile?.frames ?? []) {
                    if (frame.call_id != null) map.set(frame.call_id, frame);
                }
                return map;
            },

            sourceRequestForFrame(frame) {
                const fn = String(frame.function);
                if (this.isNamespacedSymbol(fn)) {
                    return { symbol: fn };
                }
                if (fn.includes('.php')) {
                    const request = { path: frame.function };
                    if (String(frame.function).includes('/storage/framework/views/')) {
                        let parentId = frame.parent_call_id;
                        const visited = new Set();
                        while (parentId != null && !visited.has(parentId)) {
                            visited.add(parentId);
                            const parent = this.framesById.get(parentId);
                            if (!parent) break;
                            if (String(parent.function).startsWith('App\\') && String(parent.function).includes('::')) {
                                request.related_symbol = parent.function;
                                break;
                            }
                            parentId = parent.parent_call_id;
                        }
                    }
                    return request;
                }
                if (frame.parent_call_id != null) {
                    const parent = this.framesById.get(frame.parent_call_id);
                    if (parent) return this.sourceRequestForFrame(parent);
                }
                return null;
            },

            sourceKeyForFrame(frame) {
                const request = this.sourceRequestForFrame(frame);
                if (!request) return null;
                if (request.related_symbol) return `symbol:${request.related_symbol}`;
                if (request.symbol) return `symbol:${request.symbol}`;
                return request.path ? `path:${request.path}:${request.line ?? ''}` : null;
            },

            get frameLayout() {
                const frames = this.profile?.frames ?? [];
                const vendorCount = frames.filter((f) => this.isVendorFrame(f)).length;
                const hasCallIds = frames.some((f) => f.call_id != null);
                const rows = new Map();

                if (!hasCallIds) {
                    const kept = this.collapseVendor ? frames.filter((f) => !this.isVendorFrame(f)) : frames;
                    const depths = [...new Set(kept.map((f) => f.depth))].sort((a, b) => a - b);
                    const compactDepth = new Map(depths.map((d, i) => [d, i]));
                    for (const frame of kept) {
                        const depth = this.collapseVendor ? (compactDepth.get(frame.depth) ?? frame.depth) : frame.depth;
                        const row = rows.get(depth) ?? [];
                        row.push(frame);
                        rows.set(depth, row);
                    }
                    return {
                        frameRows: [...rows.entries()].sort(([a], [b]) => a - b),
                        visibleFrameCount: kept.length,
                        vendorFrameCount: vendorCount,
                        dupeFrameCount: 0,
                    };
                }

                const records = new Map();
                let dupeCount = 0;
                let visibleCount = 0;
                for (const frame of [...frames].sort((a, b) => a.depth - b.depth)) {
                    const parentRecord = frame.parent_call_id != null ? (records.get(frame.parent_call_id) ?? null) : null;
                    const keptAncestor = parentRecord ? (parentRecord.hidden ? parentRecord.keptAncestor : parentRecord) : null;
                    let hidden = this.collapseVendor && this.isVendorFrame(frame);
                    if (!hidden && keptAncestor) {
                        const key = this.sourceKeyForFrame(frame);
                        if (key !== null && key === this.sourceKeyForFrame(keptAncestor.frame)) {
                            dupeCount++;
                            if (this.collapseDupes) hidden = true;
                        }
                    }
                    const record = {
                        frame,
                        hidden,
                        displayDepth: hidden
                            ? (keptAncestor?.displayDepth ?? 0)
                            : keptAncestor
                                ? keptAncestor.displayDepth + 1
                                : (this.collapseVendor || this.collapseDupes ? 0 : frame.depth),
                        keptAncestor,
                    };
                    if (frame.call_id != null) records.set(frame.call_id, record);
                    if (!hidden) {
                        visibleCount++;
                        const row = rows.get(record.displayDepth) ?? [];
                        row.push(frame);
                        rows.set(record.displayDepth, row);
                    }
                }
                return {
                    frameRows: [...rows.entries()].sort(([a], [b]) => a - b),
                    visibleFrameCount: visibleCount,
                    vendorFrameCount: vendorCount,
                    dupeFrameCount: dupeCount,
                };
            },

            get alignedStarts() {
                const starts = new Map();
                if (!this.profile) return starts;
                const eventMarkers = this.profile.event_markers_ms ?? [];
                let explicitMarkerCount = 0;
                for (const event of this.allEvents) {
                    const sequence = event.context?.profile_marker_seq;
                    if (typeof sequence === 'number' && Number.isInteger(sequence) && sequence > 0 && sequence <= eventMarkers.length) {
                        starts.set(event.index, eventMarkers[sequence - 1]);
                        explicitMarkerCount++;
                    }
                }
                if (explicitMarkerCount === 0) {
                    const markerEvents = [...this.allEvents].sort((a, b) => a.index - b.index).filter((e) => e.type !== 'http');
                    if (markerEvents.length === eventMarkers.length) {
                        markerEvents.forEach((event, index) => starts.set(event.index, eventMarkers[index]));
                    }
                }
                const scale = this.eventTotalMs > 0 ? this.profile.total_ms / this.eventTotalMs : 1;
                for (const event of this.allEvents) {
                    if (!starts.has(event.index)) starts.set(event.index, event.start_ms * scale);
                }
                return starts;
            },

            get placedLanes() {
                const laneEnds = [];
                const placed = [];
                const starts = this.alignedStarts;
                for (const event of [...this.events].sort(
                    (a, b) => (starts.get(a.index) ?? a.start_ms) - (starts.get(b.index) ?? b.start_ms),
                )) {
                    const startMs = starts.get(event.index) ?? event.start_ms;
                    const endMs = startMs + this.eventDuration(event);
                    let lane = laneEnds.findIndex((end) => end <= startMs);
                    if (lane === -1) {
                        lane = laneEnds.length;
                        laneEnds.push(endMs);
                    } else {
                        laneEnds[lane] = endMs;
                    }
                    placed.push({ event, lane, startMs, endMs });
                }
                return { placed, laneCount: Math.max(1, laneEnds.length) };
            },

            get totalMs() {
                const profileTotal = this.profile?.total_ms ?? 0;
                const eventMax = Math.max(0, ...this.events.map(
                    (event) => (this.alignedStarts.get(event.index) ?? event.start_ms) + this.eventDuration(event),
                ));
                return Math.max(profileTotal, eventMax, 1);
            },
            get viewStart() { return this.view?.start ?? 0; },
            get viewEnd() { return this.view?.end ?? this.totalMs; },
            get viewSpan() { return Math.max(0.001, this.viewEnd - this.viewStart); },

            timeBar(startMs, durationMs) {
                return {
                    left: `${((startMs - this.viewStart) / this.viewSpan) * 100}%`,
                    width: `${Math.max(0.05, (durationMs / this.viewSpan) * 100)}%`,
                    minWidth: '2px',
                };
            },
            inView(startMs, durationMs) {
                return startMs <= this.viewEnd && startMs + durationMs >= this.viewStart;
            },
            toggleVendor() {
                const next = !this.collapseVendor;
                if (next && this.selectedFrame && this.isVendorFrame(this.selectedFrame)) this.selectedFrame = null;
                this.collapseVendor = next;
            },
            toggleDupes() { this.collapseDupes = !this.collapseDupes; },
            resetZoom() { this.view = null; },
            onPointerDown(e) {
                if (e.button !== 0) return;
                this.drag = { pointerId: e.pointerId, lastX: e.clientX, moved: false };
            },
            onPointerMove(e) {
                const drag = this.drag;
                const el = this.$refs.chart;
                if (!drag || drag.pointerId !== e.pointerId || !el) return;
                const dx = e.clientX - drag.lastX;
                if (!drag.moved && Math.abs(dx) < 4) return;
                if (!drag.moved) {
                    drag.moved = true;
                    el.setPointerCapture(e.pointerId);
                }
                drag.lastX = e.clientX;
                const width = el.getBoundingClientRect().width;
                const total = this.totalMs;
                const start = this.view?.start ?? 0;
                const end = this.view?.end ?? total;
                const delta = (-dx / width) * (end - start);
                this.view = this.clampWindow(start + delta, end + delta, total);
            },
            onPointerUp() {
                if (this.drag?.moved) this.suppressClick = true;
                this.drag = null;
            },
            onClickCapture(e) {
                if (this.suppressClick) {
                    this.suppressClick = false;
                    e.preventDefault();
                    e.stopPropagation();
                }
            },
            selectEvent(event) {
                this.selectedIndex = event.index;
                this.$wire.selectEvent(event.index);
            },
            openFrame(frame) {
                this.selectedFrame = frame;
                const request = this.sourceRequestForFrame(frame);
                if (!request) return;
                this.$wire.openSource(
                    request.path ?? '',
                    request.line ?? null,
                    request.symbol ?? '',
                    '',
                    request.related_symbol ?? '',
                );
            },
        }));
    </script>
    @endscript
@endif
