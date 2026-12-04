<script setup lang="ts">
/**
 * Second kiosk: the live situation log at /kiosk/log.
 *
 * One pithy line per thing the newsroom learned, newest on top, filling the screen.
 *   icon     what kind of news (bomb, seismograph, cyclone, rocket, trend arrow, …)
 *   colour   how big a deal: grey routine · amber notable · orange important · red critical
 * Qwen checks every 10 minutes; new arrivals glow for a few minutes. Refreshes every 30 s.
 */
import { Head, usePoll } from '@inertiajs/vue3';
import { useIdleCursor } from '@/composables/useIdleCursor';
import { computed, ref, watch } from 'vue';
import LogIcon from '@/components/ww/LogIcon.vue';
import ReporterBox from '@/components/ww/ReporterBox.vue';
import { faceOf, moodOfText } from '@/lib/reporters';
import type { Mood } from '@/lib/reporters';
import UrgentBanner from '@/components/ww/UrgentBanner.vue';
import type { Watches } from '@/types/ww';
import { useNow } from '@/composables/useNow';
import { clock, nextCheck as nextCheckAfter, relative } from '@/lib/format';

import { useNewsroom, wordParts } from '@/composables/useNewsroom';
interface Entry { id: number; category: string; severity: number; headline: string; detail: string | null;
    place: string | null; source: string | null; at: string }
const props = defineProps<{ log: Entry[]; lastCheck: string | null; home: { name: string; timezone: string } | null; watches: Watches }>();

usePoll(30_000, { only: ['log', 'lastCheck', 'watches'] });
const now = useNow();
const vh = window.innerHeight / 100;   // icon sizes are in px; everything else is in vh
const tz = computed(() => props.home?.timezone ?? 'UTC');

const LABELS = ['', 'NOTABLE', 'IMPORTANT', 'CRITICAL'];
const COLORS = ['var(--color-ink-3)', 'var(--color-warning)', 'var(--color-serious)', 'var(--color-critical)'];
// TV sizes (% of screen height): routine 3.4vh · notable 3.8vh · important/critical 4.4vh
const HEADLINE = ['text-[3.4vh] text-ink-2', 'text-[3.8vh] text-ink', 'text-[4.4vh] text-ink font-medium', 'text-[4.4vh] text-ink font-semibold'];

// entries that arrived while the page was open, or in the last 10 minutes, glow
const firstSeen = ref(Math.max(0, ...props.log.map((e) => e.id)));
const isFresh = (e: Entry) => e.id > firstSeen.value || now.value.getTime() - Date.parse(e.at) < 10 * 60_000;

// day separators in home time
const dayOf = (iso: string) => new Intl.DateTimeFormat('en-US', { timeZone: tz.value, weekday: 'long', month: 'short', day: 'numeric' }).format(new Date(iso));
const rows = computed(() => props.log.map((e, i) => ({ e, day: i === 0 || dayOf(e.at) !== dayOf(props.log[i - 1].at) ? dayOf(e.at) : null })));
const nextCheck = computed(() => nextCheckAfter(now.value));

const cursorIdle = useIdleCursor(3000);   // pointer hides after 3 s without movement

// The world-desk reporter watches the log: she reads each new entry's headline out in her box for a few seconds,
// in that entry's mood; between entries she keeps the mood of the last one (never neutral).
const host = faceOf('world');
const reporter = ref<InstanceType<typeof ReporterBox> | null>(null);
const lastMood = ref<Mood>(moodOfText(props.log[0]?.headline, props.log[0]?.severity >= 3 ? 'grave' : props.log[0]?.severity >= 2 ? 'concerned' : 'level'));
const said = ref<string | null>(null);
let sayTimer: ReturnType<typeof setTimeout>;
const newestId = ref(Math.max(0, ...props.log.map((e) => e.id)));
watch(() => props.log, (log) => {
    const fresh = log.filter((e) => e.id > newestId.value);
    if (!fresh.length) return;
    newestId.value = Math.max(...log.map((e) => e.id));
    const top = [...fresh].sort((a, b) => b.severity - a.severity)[0];
    lastMood.value = top.severity >= 3 ? moodOfText(top.headline, 'urgent') : moodOfText(top.headline, top.severity >= 2 ? 'concerned' : 'level');
    reporter.value?.play(top.severity >= 3 ? 'startle' : 'emphasize');
    said.value = fresh.length > 1 ? `${top.headline} (and ${fresh.length - 1} more)` : top.headline;
    clearTimeout(sayTimer);
    sayTimer = setTimeout(() => (said.value = null), 12_000);
});
const reporterMood = computed<Mood>(() => ((props.watches?.open ?? []).some((w) => w.level === 'urgent')
    || props.log.some((e) => e.severity >= 3 && now.value.getTime() - Date.parse(e.at) < 15 * 60_000)) ? 'urgent' : lastMood.value);
const { mark } = useNewsroom();
</script>

<template>
    <Head title="Situation log" />
    <div :class="{ 'cursor-none': cursorIdle }" class="flex h-screen flex-col overflow-hidden bg-surface px-[3vh] py-[2vh] select-none">
        <header class="flex items-center gap-6 border-b border-line pb-4">
            <div class="text-[3.6vh] font-semibold tracking-tight">{{ mark[0] }}<span class="text-series-1">{{ mark[1] }}</span></div>
            <div class="text-[4.6vh] text-ink">Situation log</div>
            <!-- legend: severity = colour + word -->
            <div class="flex items-center gap-[2vh] text-[2.4vh] text-ink-3">
                <span v-for="s in [3, 2, 1, 0]" :key="s" class="inline-flex items-center gap-1.5">
                    <span class="h-[1.6vh] w-[1.6vh] rounded-full" :style="{ background: COLORS[s] }" />{{ LABELS[s] ? LABELS[s].toLowerCase() : 'routine' }}
                </span>
            </div>
            <div class="ml-auto flex items-baseline gap-[3vh] text-[4.4vh] tabular">
                <span v-if="home" class="text-ink"><span class="text-[2.9vh] text-warning">{{ home.name }}</span> {{ clock(now, home.timezone) }}</span>
                <span class="text-ink-2"><span class="text-[2.4vh]">UTC</span> {{ clock(now, 'UTC') }}</span>
            </div>
        </header>
        <div class="py-[1vh] text-[2.4vh] text-ink-3">
            Checked {{ lastCheck ? `at ${clock(new Date(lastCheck), tz)} (${relative(lastCheck, now.getTime())})` : 'not yet' }}
            · next check about {{ clock(nextCheck, tz) }}
        </div>

        <ol class="mb-[14vh] min-h-0 flex-1 overflow-hidden"><!-- the bottom band is the reporter's -->
            <template v-for="{ e, day } in rows" :key="e.id">
                <li v-if="day" class="mt-[1.5vh] mb-[0.5vh] text-[2.3vh] tracking-widest text-ink-3 uppercase">{{ day }}</li>
                <li class="log-row flex items-center gap-[2.2vh] border-b border-line/60 py-[1.4vh]"
                    :class="{ fresh: isFresh(e) }"
                    :style="{ '--sev': COLORS[e.severity], borderLeft: e.severity >= 2 ? `6px solid ${COLORS[e.severity]}` : '6px solid transparent' }">
                    <div class="ml-[1.5vh] flex w-[8vh] shrink-0 justify-center"><LogIcon :category="e.category" :severity="e.severity" :size="(e.severity >= 2 ? 7.5 : 6) * vh" /></div>
                    <div class="w-[15vh] shrink-0 tabular">
                        <div class="text-[3.6vh] text-ink">{{ clock(new Date(e.at), tz) }}</div>
                        <div class="text-[2.3vh] text-ink-3">{{ relative(e.at, now.getTime()) }}</div>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate leading-tight" :class="HEADLINE[e.severity]">{{ e.headline }}</div>
                        <div v-if="e.detail" class="mt-[0.3vh] truncate text-[2.6vh] text-ink-3">{{ e.detail }}</div>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1 pr-2">
                        <span v-if="isFresh(e)" class="rounded bg-series-1 px-[1vh] text-[2.3vh] font-semibold text-black">NEW</span>
                        <span v-if="e.severity" class="rounded px-[1vh] text-[2.3vh] font-semibold tracking-wider text-ink"
                            :style="{ background: `color-mix(in oklab, ${COLORS[e.severity]} 35%, transparent)` }">{{ LABELS[e.severity] }}</span>
                        <span class="text-[2.3vh] text-ink-3">{{ e.source }}</span>
                    </div>
                </li>
            </template>
            <li v-if="!log.length" class="py-[8vh] text-center text-[4vh] text-ink-3">Nothing logged yet: the first check runs within 10 minutes.</li>
        </ol>
        <UrgentBanner :watches="watches" />
        <ReporterBox ref="reporter" class="fixed right-[3vh] bottom-[3vh] z-20" :look="host.look" :mood="reporterMood" :speaking="!!said"
            :text="said" :speaker="said ? host.member?.name : null" :role="said ? host.member?.role : null" size="13vh" />
    </div>
</template>

<style scoped>
/* new arrivals: a soft glow in their severity colour that fades over ~2 minutes */
.log-row.fresh { animation: arrive 120s ease-out 1; }
@keyframes arrive {
    from { background: color-mix(in oklab, var(--sev) 28%, transparent); }
    to { background: transparent; }
}
</style>
