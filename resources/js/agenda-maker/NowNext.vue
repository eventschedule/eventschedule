<script setup>
/**
 * "Show on a screen": the agenda as a full-screen board for a screen in the room or a phone on a
 * lectern. A clock, what is on NOW with how far through it is, what is NEXT, and the three after
 * that; before the first item, between two and after the last it says so. Running late moves
 * everything still to come by five minutes at a time, on this screen only. The screen is kept
 * awake (the Wake Lock API, where the browser has it) while the board is open.
 *
 * What is on when is nownext.js; an online event is read in its own zone (timezone.js), so a
 * viewer elsewhere still sees what is on in the room, with their own time beside it.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { formatTime } from './agenda.js';
import { nowAndNext, timeline } from './nownext.js';
import { isValidZone, viewerZone, wallClock, zoneLabel } from './timezone.js';

const props = defineProps({
    state: { type: Object, required: true },
});

const emit = defineEmits(['close']);

const now = ref(Date.now());
const late = ref(0);
const root = ref(null);
const wakeLock = ref(null);
let timer = null;

const zone = computed(() => (props.state.timezone && isValidZone(props.state.timezone) ? props.state.timezone : ''));
const mine = viewerZone();
const otherZone = computed(() => Boolean(zone.value && zone.value !== mine));

// Running late: read the agenda as though it were `late` minutes earlier, then show each time later by as much.
const board = computed(() => nowAndNext(props.state, new Date(now.value - late.value * 60000), { timezone: zone.value || undefined, upcoming: 3 }));

function clockAt(ms, where = zone.value) {
    if (where) {
        return formatTime(wallClock(ms, where).minutes, props.state.clock);
    }
    const d = new Date(ms);

    return formatTime(d.getHours() * 60 + d.getMinutes(), props.state.clock);
}

function at(item) {
    return item.startsAt + late.value * 60000;
}

/** "9:00 AM PT · 12:00 PM your time" for an online event seen from elsewhere, otherwise "9:00 AM". */
function when(ms) {
    const there = clockAt(ms);
    if (!otherZone.value) {
        return there;
    }

    return `${there} ${zoneLabel(zone.value, ms)} · ${clockAt(ms, mine)} your time`;
}

const clockNow = computed(() => clockAt(now.value));
const current = computed(() => board.value.current);
const progress = computed(() => {
    const c = current.value;
    if (!c) {
        return 0;
    }
    const span = c.endsAt - c.startsAt;

    return span > 0 ? Math.min(100, Math.max(0, ((now.value - late.value * 60000 - c.startsAt) / span) * 100)) : 0;
});

function minutes(n) {
    if (n < 60) {
        return `${n} min`;
    }
    const h = Math.floor(n / 60);
    const m = n % 60;

    return m ? `${h} h ${m} min` : `${h} h`;
}

const dayName = (ms) => {
    try {
        return new Intl.DateTimeFormat(document.documentElement.lang || 'en', { weekday: 'long', month: 'long', day: 'numeric', timeZone: zone.value || undefined }).format(new Date(ms));
    } catch (e) {
        return '';
    }
};

const headline = computed(() => {
    const b = board.value;
    if (b.status === 'empty') {
        return 'Give the items start times to show them here.';
    }
    if (b.status === 'after') {
        const items = timeline(props.state, { timezone: zone.value || undefined, now: new Date(now.value) });
        const last = items.length ? Math.max(...items.map((i) => i.endsAt)) + late.value * 60000 : 0;

        return last && now.value - last > 18 * 3600000 ? `This agenda ended on ${dayName(last)}.` : 'That\'s all for today.';
    }
    if (b.status === 'before' && b.next) {
        const sameDay = Math.abs(at(b.next) - now.value) < 18 * 3600000;

        return sameDay ? `Starts at ${clockAt(at(b.next))}` : `Starts ${dayName(at(b.next))} at ${clockAt(at(b.next))}`;
    }
    if (b.status === 'between' && b.next) {
        return `Next at ${clockAt(at(b.next))}`;
    }

    return '';
});

function nudge(step) {
    late.value = Math.max(-120, Math.min(240, late.value + step));
}

async function keepAwake() {
    try {
        if ('wakeLock' in navigator && document.visibilityState === 'visible' && !wakeLock.value) {
            wakeLock.value = await navigator.wakeLock.request('screen');
            wakeLock.value.addEventListener?.('release', () => { wakeLock.value = null; });
        }
    } catch (e) {
        wakeLock.value = null;
    }
}

function onVisible() {
    if (document.visibilityState === 'visible') {
        keepAwake();
    }
}

function fullScreen() {
    const el = root.value;
    if (document.fullscreenElement) {
        document.exitFullscreen?.();
    } else {
        el?.requestFullscreen?.().catch(() => {});
    }
}

function onKey(event) {
    if (event.key === 'Escape' && !document.fullscreenElement) {
        emit('close');
    }
}

onMounted(() => {
    timer = setInterval(() => { now.value = Date.now(); }, 1000);
    keepAwake();
    document.addEventListener('visibilitychange', onVisible);
    document.addEventListener('keydown', onKey);
    document.documentElement.classList.add('am-full-open');
    nextTick(() => root.value?.querySelector('[data-close]')?.focus());
});

onBeforeUnmount(() => {
    clearInterval(timer);
    document.removeEventListener('visibilitychange', onVisible);
    document.removeEventListener('keydown', onKey);
    document.documentElement.classList.remove('am-full-open');
    wakeLock.value?.release?.().catch?.(() => {});
    if (document.fullscreenElement) {
        document.exitFullscreen?.();
    }
});

const control = 'inline-flex min-h-[44px] items-center justify-center rounded-xl border border-white/15 px-3.5 text-sm font-semibold text-white/85 transition-colors duration-200 hover:bg-white/10 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#7aa2ff]';
</script>

<template>
    <div ref="root" class="fixed inset-0 z-[90] flex flex-col overflow-y-auto bg-[#0b0d12] text-white" role="dialog" aria-modal="true" aria-labelledby="am-nn-title">
        <div class="flex items-start justify-between gap-4 px-6 pt-5 sm:px-10 sm:pt-8">
            <div class="min-w-0">
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#9bb8ff]">Now and next</p>
                <h2 id="am-nn-title" class="mt-1 truncate text-xl font-bold text-white/90 sm:text-2xl"><bdi>{{ state.name || 'Agenda' }}</bdi></h2>
            </div>
            <div class="shrink-0 text-end">
                <p class="text-4xl font-bold tabular-nums tracking-tight sm:text-6xl" dir="ltr" aria-label="The time now">{{ clockNow }}</p>
                <p v-if="otherZone" class="mt-1 text-sm text-white/60" dir="ltr">{{ zoneLabel(zone, now) }} · {{ clockAt(now, mine) }} your time</p>
            </div>
        </div>

        <div class="flex flex-1 flex-col justify-center gap-8 px-6 py-8 sm:px-10">
            <section v-if="current" aria-labelledby="am-nn-now">
                <p id="am-nn-now" class="text-sm font-bold uppercase tracking-[0.2em] text-emerald-300">Now</p>
                <p class="mt-2 text-4xl font-black leading-tight sm:text-6xl lg:text-7xl"><bdi>{{ current.title || 'Untitled' }}</bdi></p>
                <p v-if="current.who || current.where" class="mt-3 text-xl text-white/75 sm:text-2xl"><bdi>{{ [current.who, current.where].filter(Boolean).join(' · ') }}</bdi></p>
                <div class="mt-5 h-2.5 w-full max-w-3xl overflow-hidden rounded-full bg-white/10" role="progressbar" :aria-valuenow="Math.round(progress)" aria-valuemin="0" aria-valuemax="100" aria-label="How far through it is">
                    <div class="h-full rounded-full bg-emerald-400 transition-[width] duration-1000" :style="{ width: `${progress}%` }"></div>
                </div>
                <p class="mt-2 text-base text-white/70" dir="ltr">{{ when(at(current)) }} · {{ minutes(current.minutesLeft) }} left</p>
                <p v-if="board.running.length > 1" class="mt-1 text-base text-white/60">Also on: <bdi>{{ board.running.filter((r) => r.id !== current.id).map((r) => r.title).join(', ') }}</bdi></p>
            </section>
            <p v-else class="text-3xl font-bold text-white/85 sm:text-5xl">{{ headline }}</p>

            <section v-if="board.next" aria-labelledby="am-nn-next" class="max-w-4xl rounded-3xl bg-white/[0.06] p-5 sm:p-7">
                <p id="am-nn-next" class="text-sm font-bold uppercase tracking-[0.2em] text-[#9bb8ff]">Next</p>
                <p class="mt-2 text-2xl font-bold sm:text-4xl"><bdi>{{ board.next.title || 'Untitled' }}</bdi></p>
                <p class="mt-2 text-base text-white/70 sm:text-lg"><span dir="ltr">{{ when(at(board.next)) }}</span> · in {{ minutes(board.next.minutesUntil) }}<template v-if="board.next.who || board.next.where"> · <bdi>{{ [board.next.who, board.next.where].filter(Boolean).join(' · ') }}</bdi></template></p>
            </section>

            <ol v-if="board.upcoming.length" class="max-w-4xl divide-y divide-white/10" aria-label="After that">
                <li v-for="item in board.upcoming" :key="item.id + item.startsAt" class="flex gap-5 py-3 text-lg text-white/80">
                    <span class="w-40 shrink-0 tabular-nums text-white/60" dir="ltr">{{ clockAt(at(item)) }}</span>
                    <span class="min-w-0"><bdi>{{ item.title || 'Untitled' }}</bdi></span>
                </li>
            </ol>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-white/10 px-6 py-3 sm:px-10">
            <p class="text-xs text-white/45">Made with Event Schedule<span v-if="wakeLock"> · screen kept on</span></p>
            <div class="flex flex-wrap items-center gap-2">
                <span v-if="late" class="rounded-full bg-amber-400/15 px-3 py-1 text-sm font-semibold text-amber-200" role="status">{{ late > 0 ? `Running ${late} min late` : `Running ${-late} min early` }}</span>
                <button type="button" :class="control" aria-label="Five minutes earlier" @click="nudge(-5)">-5 min</button>
                <button type="button" :class="control" aria-label="Running five minutes late" @click="nudge(5)">+5 min</button>
                <button type="button" :class="control" @click="fullScreen">Full screen</button>
                <button type="button" data-close :class="control" @click="emit('close')">Close</button>
            </div>
        </div>
    </div>
</template>
