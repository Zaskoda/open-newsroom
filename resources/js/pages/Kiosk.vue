<script setup lang="ts">
/**
 * Kiosk: rotating full-screen views for a TV.
 *
 *   /kiosk                              all slides, 25 s each
 *   /kiosk?seconds=40                   slower rotation
 *   /kiosk?slides=daily,weather,news    choose and order slides
 *
 * Made for reading across a room:
 *   - all sizes are in vh (percent of screen height), so it scales to any TV;
 *     the smallest text is 2.3vh (~25 px on a 1080p set)
 *   - every slide shows a fixed, small number of items and fills the screen
 *   - long text goes through <FitText>, which shrinks it to fit (never below a floor)
 *     and fades the end rather than running off the screen
 * Keys (if a keyboard is attached): ← → change slide · space pauses.
 */
import StoryImage from '@/components/ww/StoryImage.vue';
import { Head, usePoll } from '@inertiajs/vue3';
import { useIdleCursor } from '@/composables/useIdleCursor';
import ReporterBox from '@/components/ww/ReporterBox.vue';
import UrgentBanner from '@/components/ww/UrgentBanner.vue';
import { captionPages, faceOf, followVoice, HEAVY, moodOfText } from '@/lib/reporters';
import type { FaceHandle, Mood } from '@/lib/reporters';
import { byClock, relativeShort, soonestChange } from '@/lib/places';
import MoonIcon from '@/components/ww/MoonIcon.vue';
import { moonPhase } from '@/lib/moon';
import { Droplets, Navigation2, Sunrise, Sunset } from '@lucide/vue';
import { computed, defineAsyncComponent, onMounted, onUnmounted, ref, watch } from 'vue';
import FitText from '@/components/ww/FitText.vue';
import KpChart from '@/components/ww/KpChart.vue';
import LogIcon from '@/components/ww/LogIcon.vue';
import MiniLineChart from '@/components/ww/MiniLineChart.vue';
import WeatherIcon from '@/components/ww/WeatherIcon.vue';
import WindChart from '@/components/ww/WindChart.vue';
import { useNow } from '@/composables/useNow';
import { SEVERITY, clock, compass, countdown, eventLabel, fearGreedColor, kiteState, relative, seriesTrendColor, statusColor, trendColor, utcOffset, uvLevel, weatherLabel, weekday, writtenBy } from '@/lib/format';
import type { Around, GlobeData, Headline, Home, Launch, Markets, NarrationLine, NarrationSettings, Place, Pulse, Quote, Situation, Sky, SkyEvent, Space, StoryCard, Summaries, Trending, WWEvent, Watches } from '@/types/ww';

import { useNewsroom, wordParts } from '@/composables/useNewsroom';
// three.js is big: load the globe only when needed
const Globe = defineAsyncComponent(() => import('@/components/ww/Globe.vue'));

const props = defineProps<{
    situation: Situation; markets: Markets; trending: Trending; local: Headline[];
    daily: { content: string; updated_at: string; meta: { model?: string } | null } | null;
    pulse: Pulse;
    locations: Place[]; headlines: Headline[]; hazards: WWEvent[]; globe: GlobeData; space: Space;
    launches: Launch[]; summaries: Summaries; home: Home | null;
    narration: Record<string, NarrationLine>; narrationSettings: NarrationSettings; sky: Sky; stories: StoryCard[]; watches: Watches;
    hereAround: Around | null; planet: { vitals: Record<string, any> | null; note: { content: string; model: string; at: number } | null } | null;
}>();

usePoll(60_000, { only: ['globe', 'hazards', 'watches'] });
usePoll(120_000, { only: ['headlines', 'space', 'locations', 'launches', 'summaries', 'home', 'situation', 'markets', 'local', 'daily', 'pulse', 'narration', 'narrationSettings', 'sky', 'stories', 'hereAround', 'planet'] });

const { home: homeNames } = useNewsroom();
const ALL = [
    { key: 'daily', title: 'Today in brief', globe: false },
    { key: 'situation', title: 'What changed', globe: true },
    { key: 'weather', title: 'Weather', globe: false },
    { key: 'around', title: 'Around you', globe: false },
    { key: 'earth', title: 'Earth and systems', globe: false },
    { key: 'clocks', title: 'Time, sun & moon', globe: false },
    { key: 'sky', title: 'Sky & calendar', globe: false },
    { key: 'news', title: 'Headlines', globe: false },
    { key: 'hazards', title: 'Hazards', globe: true },
    { key: 'local', title: homeNames.value.slide, globe: false },
    { key: 'markets', title: 'Markets', globe: false },
    { key: 'pulse', title: 'Pulse: odds & attention', globe: false },
    { key: 'space', title: 'Space weather & HF', globe: false },
    { key: 'webcams', title: 'Live cameras', globe: false },
    { key: 'launches', title: 'Upcoming launches', globe: false },
] as const;

const params = new URLSearchParams(window.location.search);
const wanted = params.get('slides')?.split(',').map((s) => s.trim());

/*
 * The programme (when no ?slides= list is given): the regular slides, but data slides only when
 * there is something to see, and a top story after every two slides. Re-planned each time round,
 * so new stories and new hazards join the next cycle.
 */
interface Slide { key: string; title: string; globe: boolean; story?: StoryCard }
let storyTurn = 0;
function programme(): Slide[] {
    if (wanted) return wanted.map((k) => ALL.find((s) => s.key === k)).filter((s): s is (typeof ALL)[number] => !!s).map((s) => ({ ...s }));
    const soon = (iso: string) => Date.parse(iso) - Date.now() < 24 * 3600_000 && Date.parse(iso) > Date.now() - 3600_000;
    const kpNow = props.space?.kp?.at(-1)?.v ?? 0;
    const show: Record<string, boolean> = {
        news: false,                                                      // top stories take its place
        hazards: props.hazards.length > 0,
        pulse: props.pulse.markets.some((m) => m.change_24h !== null && Math.abs(m.change_24h) >= 5),
        space: kpNow >= 4 || (props.space?.alerts?.length ?? 0) > 0,
        launches: props.launches.some((l) => soon(l.net)),
        webcams: props.locations.some((p) => (p.layer === 'here' || p.layer === 'regular') && p.webcams.length > 0),
        daily: !!props.daily,
        // data slides only when interesting: rough or lively sea, poor air, storm energy, a quake in range; a fresh Earth note
        around: !!props.hereAround && ((Math.max(0, ...(props.hereAround.sea?.next ?? []).map((h) => h.waves ?? 0)) >= 1.5)
            || (props.hereAround.air?.aqi.v ?? 0) > 75 || (props.hereAround.cape?.v ?? 0) >= 1500 || props.hereAround.ground.length > 0),
        earth: !!props.planet?.note && Date.now() / 1000 - props.planet.note.at < 6 * 3600,
    };
    const base: Slide[] = ALL.filter((s) => show[s.key] ?? true).map((s) => ({ ...s }));
    const stories = props.stories ?? [];
    if (!stories.length) return base;
    const out: Slide[] = [];
    base.forEach((s, i) => {
        out.push(s);
        if (i % 2 === 1) {
            const st = stories[storyTurn++ % stories.length];
            out.push({ key: `story-${st.id}`, title: 'Top story', globe: false, story: st });
        }
    });
    return out;
}
const slides = ref<Slide[]>(programme());
const seconds = Math.max(8, Number(params.get('seconds')) || 25);

const index = ref(0);
const paused = ref(false);
const elapsed = ref(0);
const slide = computed<Slide>(() => slides.value[index.value] ?? ALL[0]);
const now = useNow();
const vh = ref(window.innerHeight / 100);     // FitText works in px; we think in vh
const onResize = () => (vh.value = window.innerHeight / 100);

const homePlace = computed(() => props.locations.find((p) => p.is_home));
const others = computed(() => byClock(props.locations.filter((p) => !p.is_home && p.layer === 'regular')));   // Regulars, compared with Here
const focus = computed(() => {
    if (slide.value.key !== 'hazards') return null;
    const e = props.hazards.find((h) => h.lat !== null);
    return e ? { lat: e.lat!, lon: e.lon! } : null;
});

// --- daily summary: headline + lead paragraph + "what connects" ------------------------
const dailyParts = computed(() => {
    const md = props.daily?.content ?? '';
    const title = md.match(/^#\s+(.+)$/m)?.[1] ?? 'Today in brief';
    const sections = md.split(/^##\s+/m);
    const lead = sections[0].replace(/^#\s+.+$/m, '').trim().split(/\n\s*\n/)[0] ?? '';
    const connects = sections.find((s) => /^what connects/i.test(s))?.replace(/^.*\n/, '').trim() ?? '';
    const firstSentences = (s: string, n: number) => (s.replace(/^[-*•]\s+/gm, '').match(/[^.!?]+[.!?]+/g) ?? [s]).slice(0, n).map((x) => x.trim());
    return { title, lead: firstSentences(lead, 2).join(' '), connects: firstSentences(connects, 2) };
});

// --- situation: new items first, then still current (max 7) ----------------------------
const sitItems = computed(() => (props.situation.latest?.items ?? []).slice(0, 7).map((i: any) => ({
    key: i.key, text: i.headline ?? i.text, isNew: i.new, since: i.first_seen,
    category: i.category ?? 'news', severity: i.severity ?? (i.level === 'major' ? 3 : i.level === 'notable' ? 2 : 0),
})));

// --- weather -------------------------------------------------------------------------
const wx = computed(() => props.home?.forecast ?? null);
const dayName = (t: number, i: number) => (i === 0 ? 'Today' : new Intl.DateTimeFormat('en-US', { timeZone: props.home?.timezone, weekday: 'short' }).format(new Date(t * 1000)));
const kiteNote = computed(() => {
    const h = wx.value?.hourly ?? [];
    const good = h.slice(0, 12).filter((x) => x.wind >= 12 && x.gust <= 30);
    if (!good.length) return `Kite: too light (max ${Math.round(Math.max(0, ...h.slice(0, 12).map((x) => x.wind)))} kt in the next 12 h)`;
    const tz = props.home?.timezone ?? 'UTC';
    return `Kite: ${Math.round(Math.min(...good.map((x) => x.wind)))}–${Math.round(Math.max(...good.map((x) => x.wind)))} kt from ${clock(new Date(good[0].t * 1000), tz)} to ${clock(new Date(good.at(-1)!.t * 1000 + 3600_000), tz)}`;
});
const fToC = (c: number) => Math.round((c * 9) / 5 + 32);

// --- markets: a short list of the important ones --------------------------------------
const KEY_QUOTES = ['^GSPC', '^DJI', '^IXIC', '^FTSE', '^GDAXI', '^N225', '^MXX', 'CL=F', 'GC=F', 'MXN=X'];
const quotes = computed(() => KEY_QUOTES.map((s) => props.markets.quotes.find((q) => q.symbol === s)).filter((q): q is Quote => !!q));
const btc = computed(() => props.markets.quotes.find((q) => q.symbol === 'BTC-USD'));
const price = (q: Quote) => q.price.toLocaleString('en-US', { maximumFractionDigits: q.price >= 1000 ? 0 : 2 });
const pct = (p: number | null) => (p === null ? '–' : `${p > 0 ? '▲ +' : p < 0 ? '▼ ' : ''}${p.toFixed(1)}%`);

const cams = computed(() => props.locations.filter((p) => p.layer === 'here' || p.layer === 'regular').flatMap((p) => p.webcams.slice(0, 2).map((c) => ({ ...c, place: p.name }))).slice(0, 6));
const camTick = computed(() => Math.floor(now.value.getTime() / 60000));   // refresh camera images each minute
const offset = (tz: string) => { const o = utcOffset(now.value, tz); return `UTC${o >= 0 ? '+' : '−'}${Math.abs(o)}`; };
const kindLabel = (e: WWEvent) => (e.kind === 'earthquake' ? 'Earthquake' : e.kind === 'storm' ? 'Storm' : e.type_name ?? 'Alert');

// --- narration: a short spoken line per slide, played by THIS browser -------------------
// The MP3s are made by the engine (Piper); any browser showing the kiosk plays them.
// ?audio=0 keeps a kiosk silent. Browsers block sound until the page is clicked once,
// so if playback is refused we show a small "click for sound" button.
const audioOff = params.get('audio') === '0';
const player = typeof Audio !== 'undefined' ? new Audio() : null;
const speaking = ref(false);
const soundBlocked = ref(false);
const caption = ref<string | null>(null);
// mute switch, remembered per browser (muting the TV doesn't silence a laptop showing the kiosk)
// stored as the time it was muted; an "unmute every kiosk" from admin (unmute_at) overrides older mutes
const mutedAt = ref(Number(localStorage.getItem('ww-narration-muted') ?? 0));
const muted = computed({
    get: () => mutedAt.value > 0 && mutedAt.value > (props.narrationSettings?.unmute_at ?? 0),
    set: (v: boolean) => { mutedAt.value = v ? Date.now() : 0; localStorage.setItem('ww-narration-muted', String(mutedAt.value)); },
});
function quietNow(): boolean {
    const st = props.narrationSettings;
    const hm = new Intl.DateTimeFormat('en-GB', { timeZone: homePlace.value?.timezone ?? 'UTC', hour: '2-digit', minute: '2-digit', hour12: false }).format(now.value);
    return st.quiet_from <= st.quiet_to ? hm >= st.quiet_from && hm < st.quiet_to : hm >= st.quiet_from || hm < st.quiet_to;
}
function stopNarration() {
    player?.pause();
    speaking.value = false;
    caption.value = null;
}
function narrate() {
    stopNarration();
    const line = props.narration?.[slide.value.key];
    if (!player || audioOff || muted.value || !line?.url || !props.narrationSettings?.enabled || quietNow() || paused.value) return;
    player.src = line.url;
    player.volume = Math.max(0, Math.min(1, props.narrationSettings.volume));
    player.play().then(() => {
        speaking.value = true;
        caption.value = line.text;
        soundBlocked.value = false;
    }).catch(() => (soundBlocked.value = true));
}
if (player) {
    player.onended = () => { speaking.value = false; caption.value = null; };
    player.onerror = () => { speaking.value = false; caption.value = null; };
}
/** The on/off button (and the M key). If the browser had blocked sound, this click unblocks it. */
function toggleSound() {
    if (soundBlocked.value) {
        soundBlocked.value = false;
        muted.value = false;
    } else {
        muted.value = !muted.value;
    }
    if (muted.value) stopNarration();
    else narrate();
}
const soundLabel = computed(() => (soundBlocked.value ? '🔇 Click to turn on narration'
    : muted.value ? '🔇 Narration off · click to turn on' : '🔊 Narration on · click to turn off'));
// start the line a moment after the slide appears
let narrateTimer: ReturnType<typeof setTimeout>;
watch(index, () => { stopNarration(); clearTimeout(narrateTimer); narrateTimer = setTimeout(narrate, 1200); });
watch(paused, (p) => (p ? stopNarration() : null));

// --- the host: the anchor hovers over the slides (bottom right) and delivers the narration ------------
const reporter = ref<(FaceHandle & { face: FaceHandle | null }) | null>(null);
const reporterFace = computed(() => reporter.value?.face ?? null);
const linePos = ref(0);   // 0..1 through the line being spoken, for paging the caption
const captionNow = computed(() => {
    const pages = caption.value ? captionPages(caption.value, 150) : [];
    return pages.length ? pages[Math.min(pages.length - 1, Math.floor(linePos.value * pages.length))] : null;
});
// her mood follows what is on screen (there is no neutral face): the story's own, or one from the slide's data
const host = faceOf('anchor');
const reporterMood = computed<Mood>(() => {
    if ((props.watches?.open ?? []).some((w) => w.level === 'urgent')) return 'urgent';
    const s = slide.value;
    if (s.story) return (s.story.mood as Mood) ?? 'level';
    const moves = props.markets.quotes.filter((q) => q.change_pct !== null && q.symbol !== '^VIX').map((q) => q.change_pct!);
    const big = moves.reduce((a, b) => (Math.abs(b) > Math.abs(a) ? b : a), 0);
    const kp = props.space?.kp?.at(-1)?.v ?? 0;
    switch (s.key) {
        case 'hazards': return props.hazards.some((h) => (h.severity ?? 0) >= 3) ? 'grave' : 'concerned';
        case 'situation': return moodOfText(sitItems.value[0]?.text, 'concerned');
        case 'markets': return Math.abs(big) >= 2 ? (big < 0 ? 'concerned' : 'excited') : 'level';
        case 'pulse': return 'skeptical';                 // odds and searches: beliefs, not facts
        case 'space': return kp >= 5 ? 'concerned' : 'curious';
        case 'launches': return 'excited';
        case 'webcams': case 'local': return 'warm';
        case 'clocks': case 'sky': return 'curious';
        case 'around': return (props.hereAround?.air?.aqi.v ?? 0) > 100 || (props.hereAround?.cape?.v ?? 0) >= 2500 ? 'concerned' : 'level';
        case 'earth': return 'concerned';
        case 'weather': return (props.hereAround?.cape?.v ?? 0) >= 2500 ? 'concerned' : 'level';
        default: return moodOfText(captionNow.value, 'level');
    }
});
watch(index, () => {
    // a glance at the new slide, unless the news is heavy; a startle when something urgent arrives
    if (!HEAVY.includes(reporterMood.value)) setTimeout(() => reporter.value?.play('glance'), 400);
});
watch(() => (props.watches?.open ?? []).some((w) => w.level === 'urgent'), (u, was) => { if (u && !was) reporter.value?.play('startle'); });
let stopVoice = () => {};
let lineTick: ReturnType<typeof setInterval>;
onMounted(() => {
    if (player) stopVoice = followVoice(player, reporterFace as any);
    lineTick = setInterval(() => { linePos.value = player && player.duration ? player.currentTime / player.duration : 0; }, 250);
});
onUnmounted(() => { stopVoice(); clearInterval(lineTick); });

function go(step: number) {
    const n = slides.value.length;
    const next = (index.value + step + n) % n;
    if (step > 0 && next === 0) slides.value = programme();   // a new cycle: re-plan with the latest data
    index.value = next;
    elapsed.value = 0;
}
let timer: ReturnType<typeof setInterval>;
let reload: ReturnType<typeof setTimeout>;
const onKey = (e: KeyboardEvent) => {
    if (e.key === 'ArrowRight') go(1);
    if (e.key === 'ArrowLeft') go(-1);
    if (e.key === ' ') paused.value = !paused.value;
    if (e.key === 'm' || e.key === 'M') toggleSound();
};
onMounted(() => {
    timer = setInterval(() => {
        if (paused.value) return;
        elapsed.value += 0.25;
        // hold the slide while its line is still being spoken (at most 30 s extra)
        if (elapsed.value >= seconds && (!speaking.value || elapsed.value >= seconds + 30)) go(1);
    }, 250);
    window.addEventListener('keydown', onKey);
    narrateTimer = setTimeout(narrate, 2500);
    window.addEventListener('resize', onResize);
    reload = setTimeout(() => window.location.reload(), 6 * 3600_000);   // pick up new versions of the app
});
onUnmounted(() => {
    clearInterval(timer);
    clearTimeout(reload);
    clearTimeout(narrateTimer);
    stopNarration();
    window.removeEventListener('keydown', onKey);
    window.removeEventListener('resize', onResize);
});

const cursorIdle = useIdleCursor(3000);   // pointer hides after 3 s without movement

// --- time slide: date, sun, moon -------------------------------------------------------------
const homeTz = computed(() => homePlace.value?.timezone ?? 'UTC');
const fullDate = computed(() => new Intl.DateTimeFormat('en-US', { timeZone: homeTz.value, weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }).format(now.value));
const moon = computed(() => moonPhase(now.value));
const moonDay = (d: Date) => new Intl.DateTimeFormat('en-US', { timeZone: homeTz.value, weekday: 'short', month: 'short', day: 'numeric' }).format(d);
const sun = computed(() => {
    const d = wx.value?.daily?.[0];
    if (!d) return null;
    const mins = Math.round((d.sunset - d.sunrise) / 60);
    return { rise: clock(new Date(d.sunrise * 1000), homeTz.value), set: clock(new Date(d.sunset * 1000), homeTz.value), length: `${Math.floor(mins / 60)} h ${mins % 60} min` };
});

// --- sky & calendar slide ------------------------------------------------------------------------
const SKY_ICON: Record<string, string> = { season: '☀️', eclipse: '🌘', meteor: '☄️', holiday: '🎉' };
const moonIcon = (t: string) => ({ 'New Moon': '🌑', 'First Quarter': '🌓', 'Full Moon': '🌕', 'Last Quarter': '🌗' } as Record<string, string>)[t] ?? '🌙';
const skyPhases = computed(() => (props.sky?.events ?? []).filter((e) => e.kind === 'moon').slice(0, 4));
const skyUpcoming = computed(() => (props.sky?.events ?? []).filter((e) => e.kind !== 'moon').slice(0, 7));
const skyHolidays = computed(() => [...(props.sky?.holidays_today ?? []).map((h) => ({ ...h, when: 'Today' })),
    ...(props.sky?.holidays_tomorrow ?? []).map((h) => ({ ...h, when: 'Tomorrow' }))]);
const skyDate = (e: SkyEvent) => new Date(`${e.date}T12:00:00`).toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
function skyIn(e: SkyEvent): string {
    const days = Math.round((Date.parse(`${e.date}T12:00:00`) - Date.parse(`${props.sky.today}T12:00:00`)) / 86_400_000);
    return days === 0 ? 'today' : days === 1 ? 'tomorrow' : `in ${days} days`;
}

// next daylight-saving change among Here + Regulars ("Mar 8: clocks change in Denver, Seattle +4 more")
const clockChange = computed(() => {
    const c = soonestChange(props.locations.filter((p) => p.layer === 'here' || p.layer === 'regular'));
    if (!c) return '';
    const names = c.names.length > 3 ? `${c.names.slice(0, 3).join(', ')} +${c.names.length - 3} more` : c.names.join(', ');
    return `${new Date(c.at).toLocaleDateString('en-US', { month: 'short', day: 'numeric' })}: clocks change in ${names}`;
});
const { mark } = useNewsroom();
</script>

<template>
    <Head title="Kiosk" />
    <div :class="{ 'cursor-none': cursorIdle }" class="tv flex h-screen flex-col overflow-hidden bg-surface px-[2.5vh] pt-[1.8vh] pb-[1.2vh] select-none">
        <!-- header -->
        <header class="flex items-center gap-[2.5vh] pb-[1.5vh]">
            <div class="t-l font-semibold tracking-tight">{{ mark[0] }}<span class="text-series-1">{{ mark[1] }}</span></div>
            <div class="t-xl text-ink">{{ slide.title }}</div>
            <div class="ml-auto flex items-baseline gap-[3vh] tabular">
                <span v-if="homePlace" class="t-xl text-ink"><span class="t-m text-warning">{{ homePlace.name }}</span> {{ clock(now, homePlace.timezone) }}</span>
                <span class="t-l text-ink-2"><span class="t-s">UTC</span> {{ clock(now, 'UTC') }}</span>
                <span v-if="paused" class="t-s text-warning">paused</span>
            </div>
        </header>

        <div class="flex min-h-0 flex-1 gap-[3vh]">
            <!-- shared globe for globe slides -->
            <div v-show="slide.globe" class="h-full w-[42%] shrink-0">
                <Globe :data="globe" :places="locations" :focus="focus" :auto-rotate="slide.key === 'situation'" />
            </div>

            <div class="min-w-0 flex-1 overflow-hidden">
                <!-- ===== TOP STORY ===== -->
                <div v-if="slide.story" class="grid h-full items-center gap-[4vh]" :class="slide.story.image ? 'grid-cols-[1.25fr_1fr]' : ''">
                    <div class="grid content-center gap-[3vh]">
                    <div class="t-l text-ink-3"><span :class="slide.story.status === 'breaking' ? 'font-semibold text-critical' : slide.story.status === 'developing' || slide.story.update ? 'text-warning' : ''">{{ slide.story.status === 'breaking' ? '● Breaking' : slide.story.update ? '● Update' : slide.story.status === 'developing' ? '● Developing' : slide.story.status === 'steady' ? 'Ongoing' : 'Fading' }}</span>
                        <span v-if="slide.story.happened"> · {{ eventLabel(slide.story.happened, slide.story.last) }}</span>
                        · {{ slide.story.sources }} outlets<span v-if="slide.story.countries.length"> · {{ slide.story.countries.slice(0, 3).map((c) => c === 'United States of America' ? 'United States' : c).join(', ') }}</span></div>
                    <h1 class="t-clock leading-[1.05] font-semibold" style="font-size: 8.5vh">{{ slide.story.title }}</h1>
                    <ul class="t-xl list-disc space-y-[1.2vh] pl-[4vh] text-ink-2"><li v-for="k in slide.story.known.slice(0, 3)" :key="k">{{ k }}</li></ul>
                    <div v-if="slide.story.thread" class="t-m text-ink-3">Part of: {{ slide.story.thread }}</div>
                    </div>
                    <StoryImage v-if="slide.story.image" :image="slide.story.image" img-class="h-[58vh] w-full" class="t-s" />
                </div>
                <!-- ===== AROUND YOU: sea, air, ground, storm energy at Here ===== -->
                <div v-else-if="slide.key === 'around' && hereAround" class="grid h-full grid-cols-2 grid-rows-2 gap-[3vh]">
                    <div v-if="hereAround.sea?.now" class="rounded-2xl border border-line bg-panel p-[3vh]">
                        <div class="t-l text-ink-3">⚓ Sea at {{ hereAround.sea.name }}</div>
                        <div class="t-huge font-semibold tabular">{{ hereAround.sea.now.wave_height?.toFixed(1) }} m</div>
                        <div class="t-l text-ink-2">waves · water {{ hereAround.sea.now.sea_surface_temperature?.toFixed(0) }}°C · next 24 h up to {{ Math.max(0, ...hereAround.sea.next.map((h) => h.waves ?? 0)).toFixed(1) }} m</div>
                    </div>
                    <div v-if="hereAround.air" class="rounded-2xl border border-line bg-panel p-[3vh]">
                        <div class="t-l text-ink-3">🌫 Air</div>
                        <div class="t-huge font-semibold tabular" :class="hereAround.air.aqi.v <= 50 ? 'text-good' : hereAround.air.aqi.v <= 100 ? 'text-warning' : 'text-critical'">AQI {{ Math.round(hereAround.air.aqi.v) }}</div>
                        <div class="t-l text-ink-2">{{ hereAround.air.cause }} · dust {{ Math.round(hereAround.air.dust) }} µg/m³</div>
                    </div>
                    <div class="rounded-2xl border border-line bg-panel p-[3vh]">
                        <div class="t-l text-ink-3">◉ Ground and nature nearby</div>
                        <div v-for="(e, i) in [...hereAround.ground, ...hereAround.nature].slice(0, 3)" :key="i" class="t-l mt-[1vh] truncate">{{ e.title }} <span class="text-ink-3">· {{ e.km }} km {{ e.dir }}</span></div>
                        <div v-if="!hereAround.ground.length && !hereAround.nature.length" class="t-xl mt-[1vh] text-good">Quiet</div>
                    </div>
                    <div class="rounded-2xl border border-line bg-panel p-[3vh]">
                        <div class="t-l text-ink-3">⛈ Storm energy</div>
                        <div class="t-huge font-semibold tabular" :class="(hereAround.cape?.v ?? 0) >= 2500 ? 'text-warning' : ''">{{ hereAround.cape ? Math.round(hereAround.cape.v) : '–' }}</div>
                        <div class="t-l text-ink-2">{{ (hereAround.cape?.v ?? 0) >= 2500 ? 'strong: storms could be severe' : (hereAround.cape?.v ?? 0) >= 1000 ? 'moderate' : 'low' }} · CAPE, J/kg</div>
                    </div>
                </div>
                <!-- ===== EARTH AND SYSTEMS: the cross-reading note, with the slow trends ===== -->
                <div v-else-if="slide.key === 'earth' && planet?.note" class="grid h-full grid-cols-[1.6fr_1fr] gap-[4vh]">
                    <p class="t-xl self-center leading-snug">{{ planet.note.content }}</p>
                    <div class="grid content-center gap-[2.5vh]">
                        <div v-if="planet.vitals?.enso" class="rounded-2xl border border-line bg-panel p-[2.5vh]"><div class="t-m text-ink-3">El Niño</div>
                            <div class="t-xl font-semibold">{{ planet.vitals.enso.oni > 0 ? '+' : '' }}{{ planet.vitals.enso.oni }} °C · {{ planet.vitals.enso.state }}</div></div>
                        <div v-if="planet.vitals?.coral" class="rounded-2xl border border-line bg-panel p-[2.5vh]"><div class="t-m text-ink-3">Coral, {{ (planet.vitals.coral.reef ?? 'the reef').replace(/^the /, '') }}</div>
                            <div class="t-xl font-semibold">{{ planet.vitals.coral.alert }} · {{ planet.vitals.coral.dhw }} heat weeks</div></div>
                        <div v-if="planet.vitals?.co2" class="rounded-2xl border border-line bg-panel p-[2.5vh]"><div class="t-m text-ink-3">CO₂</div>
                            <div class="t-xl font-semibold tabular">{{ planet.vitals.co2.ppm }} ppm · +{{ planet.vitals.co2.change }} in a year</div></div>
                    </div>
                </div>
                <!-- ===== TODAY IN BRIEF ===== -->
                <div v-else-if="slide.key === 'daily'" class="grid h-full grid-cols-[1.7fr_1fr] gap-[4vh]">
                    <template v-if="daily">
                        <div class="flex min-h-0 flex-col">
                            <h1 class="t-h1 mb-[2vh] line-clamp-3 leading-tight font-semibold">{{ dailyParts.title }}</h1>
                            <div class="min-h-0 flex-1"><FitText :max="4.6 * vh" :min="3 * vh" :watch-key="daily.updated_at">
                                <p class="text-ink-2">{{ dailyParts.lead }}</p></FitText></div>
                            <div class="t-s mt-[1vh] text-ink-3">Written by {{ writtenBy(daily.meta?.model) }} from the last 24 h of news · full text on the Daily page · updated {{ relative(daily.updated_at, now.getTime()) }}</div>
                        </div>
                        <div class="flex min-h-0 flex-col border-l border-line pl-[4vh]">
                            <div class="t-m mb-[1.5vh] tracking-widest text-ink-3 uppercase">What connects</div>
                            <div class="min-h-0 flex-1"><FitText :max="3.8 * vh" :min="2.8 * vh" :watch-key="daily.updated_at">
                                <ul class="space-y-[0.8em]"><li v-for="(s, i) in dailyParts.connects" :key="i" class="flex gap-[0.5em]"><span class="text-series-1">●</span><span>{{ s }}</span></li></ul>
                            </FitText></div>
                        </div>
                    </template>
                    <p v-else class="t-xl text-ink-3">The daily summary is written early each morning.</p>
                </div>

                <!-- ===== WHAT CHANGED (situation) ===== -->
                <div v-else-if="slide.key === 'situation'" class="flex h-full flex-col">
                    <div class="t-m mb-[1.5vh] text-ink-3">
                        Checked {{ situation.latest ? relative(situation.latest.at, now.getTime()) : '–' }} · Qwen checks every 10 minutes
                    </div>
                    <ul v-if="sitItems.length" class="flex min-h-0 flex-1 flex-col gap-[1.6vh]">
                        <li v-for="it in sitItems" :key="it.key" class="flex items-center gap-[2vh]">
                            <LogIcon :category="it.category" :severity="it.severity" :size="7 * vh" />
                            <div class="min-w-0 flex-1">
                                <div class="t-l line-clamp-2 leading-tight" :class="it.severity >= 2 ? 'text-ink font-medium' : 'text-ink-2'">{{ it.text }}</div>
                                <div class="t-s text-ink-3">
                                    <span v-if="it.isNew" class="mr-[1vh] rounded bg-series-1 px-[0.8vh] font-semibold text-black">NEW</span>
                                    <span v-else>since {{ homePlace ? clock(new Date(it.since), homePlace.timezone) : '' }}</span>
                                    <span v-if="it.severity >= 1" class="ml-[1vh]">· {{ ['', 'notable', 'important', 'critical'][it.severity] }}</span>
                                </div>
                            </div>
                        </li>
                    </ul>
                    <p v-else class="t-h1 mt-[10vh] text-ink-2">🟢 All quiet</p>
                </div>

                <!-- ===== WEATHER (home: now + 7 days) ===== -->
                <div v-else-if="slide.key === 'weather'" class="flex h-full flex-col gap-[2.5vh]">
                    <template v-if="wx && homePlace">
                        <div class="flex items-center gap-[4vh]">
                            <WeatherIcon :code="wx.current.code" :is-day="wx.current.is_day" :size="20 * vh" />
                            <div>
                                <div class="t-l text-ink-2">{{ homePlace.name }} now · {{ weatherLabel(wx.current.code).label }}</div>
                                <div class="flex items-baseline gap-[2vh]">
                                    <span class="t-huge font-semibold tabular">{{ Math.round(wx.current.temp) }}°C</span>
                                    <span class="t-xl text-ink-2 tabular">{{ fToC(wx.current.temp) }}°F</span>
                                </div>
                                <div class="t-m text-ink-2">Feels {{ Math.round(wx.current.feels) }}° · humidity {{ wx.current.humidity }}% ·
                                    wind {{ compass(wx.current.dir) }} {{ Math.round(wx.current.wind) }} kt (gusts {{ Math.round(wx.current.gust) }})</div>
                            </div>
                            <div class="t-m ml-auto self-start text-right text-ink-2">
                                <div v-if="wx.daily[0]" class="flex items-center justify-end gap-[1vh]"><Sunrise :size="3.5 * vh" color="#fab219" /> {{ clock(new Date(wx.daily[0].sunrise * 1000), homePlace.timezone) }}</div>
                                <div v-if="wx.daily[0]" class="flex items-center justify-end gap-[1vh]"><Sunset :size="3.5 * vh" color="#ec835a" /> {{ clock(new Date(wx.daily[0].sunset * 1000), homePlace.timezone) }}</div>
                                <div v-if="wx.daily[0]?.uv" class="mt-[0.5vh]" :style="{ color: uvLevel(wx.daily[0].uv!).color }">UV {{ Math.round(wx.daily[0].uv!) }} {{ uvLevel(wx.daily[0].uv!).label }}</div>
                            </div>
                        </div>
                        <!-- 7-day forecast -->
                        <div class="grid flex-1 grid-cols-7 gap-[1.5vh]">
                            <div v-for="(d, i) in wx.daily.slice(0, 7)" :key="d.t"
                                class="flex flex-col items-center justify-between rounded-[1.5vh] border py-[1.5vh]"
                                :class="i === 0 ? 'border-series-1 bg-series-1/10' : 'border-line bg-panel'">
                                <div class="t-l font-medium">{{ dayName(d.t, i) }}</div>
                                <WeatherIcon :code="d.code" :size="10 * vh" />
                                <div class="t-s text-ink-2 text-center leading-tight">{{ weatherLabel(d.code).label }}</div>
                                <div class="text-center tabular"><span class="t-xl font-semibold">{{ Math.round(d.max) }}°</span> <span class="t-l text-ink-3">{{ Math.round(d.min) }}°</span></div>
                                <div class="t-s flex items-center gap-[0.6vh] text-ink-2"><Droplets :size="2.8 * vh" color="#3987e5" /> {{ d.rain ?? '–' }}%</div>
                                <div class="t-s flex items-center gap-[0.6vh] text-ink-2">
                                    <Navigation2 :size="2.6 * vh" :style="{ transform: `rotate(${((d.dir ?? 0) + 180) % 360}deg)` }" /> {{ Math.round(d.wind_max) }} kt
                                </div>
                            </div>
                        </div>
                        <div class="t-m flex items-center gap-[2vh] text-ink-2">
                            <span class="shrink-0" :style="{ color: kiteState(wx.current.wind, wx.current.gust).color }">{{ kiteNote }}</span>
                            <div class="min-w-0 flex-1"><WindChart :hours="wx.hourly" :timezone="homePlace.timezone" :height="15 * vh" :scale="2.4" /></div>
                        </div>
                    </template>
                    <p v-else class="t-xl text-ink-3">Waiting for weather data…</p>
                </div>

                <!-- ===== AROUND THE WORLD (clocks + today's weather) ===== -->
                <div v-else-if="slide.key === 'clocks'" class="grid h-full grid-cols-[1.25fr_1fr] gap-[4vh]">
                    <!-- home: time, date, sun and moon -->
                    <div v-if="homePlace" class="flex flex-col justify-between rounded-[1.5vh] border border-warning/60 bg-warning/5 p-[3vh]">
                        <div class="t-xl">{{ homePlace.name }} <span class="t-s tracking-wider text-warning uppercase">home</span></div>
                        <div class="t-huge font-semibold tabular leading-none">{{ clock(now, homePlace.timezone) }}</div>
                        <div class="t-xl text-ink-2">{{ fullDate }}</div>
                        <div class="flex items-center gap-[4vh]">
                            <MoonIcon :illumination="moon.illumination" :waxing="moon.waxing" :size="22 * vh" />
                            <div class="t-l space-y-[0.8vh]">
                                <div class="t-xl">{{ moon.name }}</div>
                                <div class="text-ink-2">{{ Math.round(moon.illumination * 100) }}% lit</div>
                                <div class="t-m text-ink-3">{{ moon.name === 'Full moon' ? 'New moon' : 'Full moon' }} {{ moonDay(moon.name === 'Full moon' ? moon.nextNew : moon.nextFull) }}</div>
                            </div>
                        </div>
                        <div v-if="sun" class="t-l flex gap-[4vh] tabular">
                            <span>🌅 {{ sun.rise }}</span><span>🌇 {{ sun.set }}</span><span class="text-ink-3">{{ sun.length }} of daylight</span>
                        </div>
                    </div>
                    <!-- Regulars, compared with Here, in two columns -->
                    <div class="flex min-h-0 flex-col">
                        <div class="grid flex-1 grid-flow-col grid-cols-2 grid-rows-7 gap-x-[3vh]">
                            <div v-for="p in others.slice(0, 14)" :key="p.id" class="flex items-center gap-[1.5vh] border-b border-line">
                                <div class="min-w-0 flex-1">
                                    <div class="t-m truncate">{{ p.name }}</div>
                                    <div class="t-s text-ink-3">{{ relativeShort(p, homePlace) }}</div>
                                </div>
                                <div class="t-l font-semibold tabular">{{ clock(now, p.timezone) }}</div>
                                <span v-if="p.weather" class="t-m w-[7vh] text-right tabular text-ink-2">{{ Math.round(p.weather.current.temp) }}°</span>
                            </div>
                        </div>
                        <div v-if="clockChange" class="t-s mt-[1vh] text-ink-3">⏰ {{ clockChange }}</div>
                    </div>
                </div>

                <!-- ===== SKY & CALENDAR ===== -->
                <div v-else-if="slide.key === 'sky'" class="grid h-full grid-cols-[1fr_1.35fr] gap-[4vh]">
                    <div class="flex min-h-0 flex-col gap-[2.5vh]">
                        <div v-for="h in skyHolidays" :key="h.when + h.title + h.detail" class="rounded-[1.2vh] border border-warning/60 bg-warning/10 px-[2vh] py-[1.2vh]">
                            <div class="t-s tracking-wider text-warning uppercase">{{ h.when }} · holiday</div>
                            <div class="t-xl">🎉 {{ h.title }}</div>
                            <div class="t-m text-ink-2">{{ h.detail }}</div>
                        </div>
                        <div class="flex items-center gap-[3vh]">
                            <MoonIcon :illumination="moon.illumination" :waxing="moon.waxing" :size="(skyHolidays.length ? 16 : 22) * vh" />
                            <div>
                                <div class="t-xl">{{ moon.name }}</div>
                                <div class="t-l text-ink-2">{{ Math.round(moon.illumination * 100) }}% lit</div>
                            </div>
                        </div>
                        <div class="space-y-[1vh]">
                            <div v-for="e in skyPhases" :key="e.at" class="t-l flex items-baseline gap-[2vh]">
                                <span class="w-[5vh]">{{ moonIcon(e.title) }}</span>
                                <span class="flex-1">{{ e.title }}</span>
                                <span class="text-ink-2 tabular">{{ skyDate(e) }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="flex min-h-0 flex-col gap-[1.6vh] border-l border-line pl-[4vh]">
                        <div class="t-m text-ink-3">Coming up</div>
                        <div v-for="e in skyUpcoming" :key="e.at + e.title" class="flex items-start gap-[2vh] border-b border-line pb-[1.2vh]">
                            <span class="t-xl w-[6vh] shrink-0">{{ SKY_ICON[e.kind] }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="t-l truncate leading-tight">{{ e.title }}</div>
                                <div class="t-s truncate text-ink-3">{{ e.detail }}</div>
                            </div>
                            <div class="shrink-0 text-right">
                                <div class="t-l tabular">{{ skyDate(e) }}</div>
                                <div class="t-s text-ink-3">{{ skyIn(e) }}</div>
                            </div>
                        </div>
                        <p v-if="!skyUpcoming.length" class="t-l text-ink-3">Nothing scheduled in the next two months.</p>
                    </div>
                </div>

                <!-- ===== HEADLINES / LOCAL ===== -->
                <div v-else-if="slide.key === 'news' || slide.key === 'local'" class="grid h-full grid-cols-2 grid-rows-3 gap-x-[4vh] gap-y-[2.5vh]">
                    <div v-for="h in (slide.key === 'news' ? headlines : local).slice(0, 6)" :key="h.id" class="flex min-h-0 flex-col border-t border-line pt-[1.5vh]">
                        <div class="t-xl line-clamp-3 leading-snug">{{ h.title }}</div>
                        <div class="t-s mt-auto text-ink-3">{{ h.source }} · {{ relative(h.at, now.getTime()) }}<span v-if="h.original"> · translated</span></div>
                    </div>
                </div>

                <!-- ===== HAZARDS ===== -->
                <div v-else-if="slide.key === 'hazards'" class="flex h-full flex-col gap-[2.2vh]">
                    <div v-for="e in hazards.slice(0, 5)" :key="e.id" class="flex items-center gap-[2vh] border-b border-line pb-[1.8vh]">
                        <span class="t-m w-[22vh] shrink-0 rounded px-[1vh] text-center font-semibold text-black" :style="{ background: statusColor(SEVERITY[e.severity].role) }">
                            {{ SEVERITY[e.severity].icon }} {{ SEVERITY[e.severity].label }}</span>
                        <div class="min-w-0">
                            <div class="t-xl line-clamp-2 leading-tight">{{ e.title }}</div>
                            <div class="t-m text-ink-3">{{ kindLabel(e) }} · {{ relative(e.at, now.getTime()) }}</div>
                        </div>
                    </div>
                    <p v-if="!hazards.length" class="t-xl text-ink-2">🟢 Nothing significant in the last 24 hours.</p>
                </div>

                <!-- ===== MARKETS ===== -->
                <div v-else-if="slide.key === 'markets'" class="grid h-full grid-cols-[1fr_1.15fr] gap-[5vh]">
                    <div v-if="btc" class="flex min-h-0 flex-col">
                        <div class="t-l text-ink-2">Bitcoin</div>
                        <div class="t-huge font-semibold tabular">${{ price(btc) }}</div>
                        <div class="t-l tabular text-ink-2"><span :style="{ color: trendColor(btc.change_pct) }">{{ pct(btc.change_pct) }}</span> today · <span :style="{ color: trendColor(btc.month_pct) }">{{ pct(btc.month_pct) }}</span> in 30 days</div>
                        <div class="mt-[2vh] min-h-0 flex-1">
                            <MiniLineChart :values="btc.spark" :dates="btc.spark.map((_, i) => new Date((btc!.at - (btc!.spark.length - 1 - i) * 86400) * 1000))"
                                :format="(v: number) => '$' + Math.round(v).toLocaleString('en-US')" :height="34 * vh" big :color="seriesTrendColor(btc.spark)" />
                        </div>
                        <div v-if="markets.fear_greed" class="t-m text-ink-2">Crypto Fear & Greed: <b :style="{ color: fearGreedColor(markets.fear_greed.value) }">{{ markets.fear_greed.value }} {{ markets.fear_greed.label }}</b></div>
                    </div>
                    <table class="t-l w-full self-start tabular">
                        <tbody>
                            <tr v-for="q in quotes" :key="q.symbol" class="border-b border-line">
                                <td class="py-[1.1vh] text-ink-2">{{ q.name }}</td>
                                <td class="py-[1.1vh] text-right">{{ price(q) }}</td>
                                <td class="py-[1.1vh] pl-[2vh] text-right" :class="Math.abs(q.change_pct ?? 0) >= 1.5 ? 'font-semibold' : ''" :style="{ color: trendColor(q.change_pct) }">{{ pct(q.change_pct) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- ===== PULSE: odds & attention (not news) ===== -->
                <div v-else-if="slide.key === 'pulse'" class="grid h-full grid-cols-[1.5fr_1fr] gap-[4vh]">
                    <div class="flex min-h-0 flex-col">
                        <div class="t-m mb-[1vh] text-ink-3">Prediction markets: what people expect</div>
                        <div v-for="m in pulse.markets.slice(0, 6)" :key="m.provider + m.id" class="mb-[1.6vh]">
                            <div class="flex items-baseline gap-[2vh]">
                                <span class="t-l min-w-0 flex-1 line-clamp-2 leading-tight"><span v-if="m.topics.length" class="text-warning">★ </span>{{ m.question }}</span>
                                <span class="t-xl font-semibold tabular">{{ Math.round(m.prob) }}%</span>
                            </div>
                            <div class="mt-[0.6vh] flex items-center gap-[2vh]">
                                <div class="h-[1vh] flex-1 overflow-hidden rounded bg-line"><div class="h-full bg-series-1" :style="{ width: `${m.prob}%` }" /></div>
                                <span v-if="m.change_24h !== null" class="t-s w-[16vh] text-right tabular" :style="{ color: trendColor(m.change_24h) }">
                                    {{ m.change_24h > 0 ? '▲ +' : m.change_24h < 0 ? '▼ ' : '' }}{{ Math.round(m.change_24h) }} pts</span>
                            </div>
                        </div>
                    </div>
                    <div class="flex min-h-0 flex-col gap-[2.5vh] border-l border-line pl-[4vh]">
                        <div v-for="(rows, geo) in pulse.searches" :key="geo">
                            <div class="t-m mb-[0.8vh] text-ink-3">Rising searches · {{ geo === 'MX' ? 'Mexico' : 'US' }}</div>
                            <div v-for="s in rows.slice(0, 4)" :key="s.query" class="t-l truncate"><span v-if="s.topics.length" class="text-warning">★ </span>{{ s.query }}</div>
                        </div>
                        <div v-if="pulse.wikipedia?.spikes.length">
                            <div class="t-m mb-[0.8vh] text-ink-3">Suddenly reading about</div>
                            <div v-for="a in pulse.wikipedia.spikes.slice(0, 3)" :key="a.title" class="t-l truncate">
                                <span class="text-series-1 tabular">{{ a.ratio >= 100 ? Math.round(a.ratio) : a.ratio }}×</span> {{ a.title }}</div>
                        </div>
                    </div>
                </div>

                <!-- ===== SPACE WEATHER & HF ===== -->
                <div v-else-if="slide.key === 'space'" class="grid h-full grid-cols-2 gap-[5vh]">
                    <div class="flex min-h-0 flex-col">
                        <KpChart :data="space.kp.slice(-24)" :height="36 * vh" :scale="2.6" />
                        <div class="mt-[2vh] min-h-0 flex-1"><FitText :max="3.4 * vh" :min="2.5 * vh" :watch-key="summaries.space_brief?.at">
                            <p class="text-ink-2">{{ summaries.space_brief?.content }}</p></FitText></div>
                    </div>
                    <div v-if="space.bands">
                        <table class="t-l w-full">
                            <thead class="t-m text-ink-3"><tr><th class="pb-[1vh] text-left font-normal">HF band</th><th class="pb-[1vh] text-left font-normal">Day</th><th class="pb-[1vh] text-left font-normal">Night</th></tr></thead>
                            <tbody>
                                <tr v-for="(v, name) in space.bands.bands" :key="name" class="border-t border-line">
                                    <td class="py-[1.2vh] tabular">{{ name }}</td>
                                    <td v-for="t in ['day', 'night'] as const" :key="t" class="py-[1.2vh]">
                                        <span class="inline-flex items-center gap-[1vh]"><span class="inline-block h-[2vh] w-[2vh] rounded-full"
                                            :style="{ background: `var(--color-${({ Good: 'good', Fair: 'warning', Poor: 'critical' } as Record<string, string>)[v[t]] ?? 'ink-3'})` }" />{{ v[t] }}</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="t-l mt-[3vh] grid grid-cols-3 gap-[2vh] text-center">
                            <div><div class="t-s text-ink-3">Solar flux</div><div class="t-xl font-semibold tabular">{{ space.bands.solar_flux }}</div></div>
                            <div><div class="t-s text-ink-3">Sunspots</div><div class="t-xl font-semibold tabular">{{ space.bands.sunspots }}</div></div>
                            <div><div class="t-s text-ink-3">K-index</div><div class="t-xl font-semibold tabular">{{ space.bands.k_index }}</div></div>
                        </div>
                    </div>
                </div>

                <!-- ===== LIVE CAMERAS ===== -->
                <div v-else-if="slide.key === 'webcams'" class="grid h-full grid-cols-3 grid-rows-2 gap-[1.5vh]">
                    <figure v-for="c in cams" :key="c.image" class="relative overflow-hidden rounded-[1vh] bg-black">
                        <img :src="`${c.image}${c.image.includes('?') ? '&' : '?'}t=${camTick}`" :alt="c.name" class="h-full w-full object-cover" referrerpolicy="no-referrer" />
                        <figcaption class="t-s absolute inset-x-0 bottom-0 truncate bg-black/70 px-[1.2vh] py-[0.6vh]"><b>{{ c.place }}</b> · {{ c.name }}</figcaption>
                    </figure>
                </div>

                <!-- ===== LAUNCHES ===== -->
                <div v-else-if="slide.key === 'launches'" class="flex h-full flex-col gap-[2.2vh]">
                    <div v-for="l in launches.slice(0, 4)" :key="l.id" class="flex min-h-0 flex-1 items-center gap-[3vh] border-b border-line pb-[1.5vh]">
                        <img v-if="l.image" :src="l.image" alt="" class="h-[16vh] w-[16vh] shrink-0 rounded-[1vh] object-cover" />
                        <div class="min-w-0 flex-1">
                            <div class="t-xl font-semibold tabular text-series-1">{{ countdown(l.net, now.getTime()) }}</div>
                            <div class="t-l truncate">{{ l.name }}</div>
                            <div class="t-s truncate text-ink-3">{{ l.provider }} · {{ l.location }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- the host: over the slides, not part of them (stays put as they change behind her) -->
        <UrgentBanner :watches="watches" />
        <ReporterBox ref="reporter" class="pointer-events-auto fixed right-[2.5vh] bottom-[4.5vh] z-20" :look="host.look" :mood="reporterMood" :speaking="speaking"
            :text="captionNow" :speaker="captionNow ? host.member?.name : null" :role="captionNow ? host.member?.role : null" size="13vh" />

        <!-- progress + slide dots -->
        <footer class="relative flex items-center gap-[2vh] pt-[1.5vh]">
            <!-- narration on/off: shown while the mouse is moving (or when the browser blocked sound) -->
            <button v-if="!audioOff && (soundBlocked || !cursorIdle)" class="t-s absolute right-[18vh] bottom-[3vh] z-30 cursor-pointer rounded-lg border border-line bg-surface px-[1.5vh] py-[0.8vh] text-ink-2 hover:border-ink-3"
                @click="toggleSound">{{ soundLabel }}</button>
            <div class="flex gap-[1vh]">
                <span v-for="(s, i) in slides" :key="`${i}-${s.key}`" class="h-[1.2vh] w-[1.2vh] rounded-full" :class="i === index ? 'bg-ink' : 'bg-line'" />
            </div>
            <div class="h-[0.6vh] flex-1 overflow-hidden rounded bg-line">
                <div class="h-full bg-series-1 transition-[width] duration-200 ease-linear" :style="{ width: `${(elapsed / seconds) * 100}%` }" />
            </div>
        </footer>
    </div>
</template>

<style scoped>
/* TV type scale, in % of screen height (1080p px in brackets). Nothing smaller than t-s. */
.tv .t-s { font-size: 2.3vh; }      /* ~25 px */
.tv .t-m { font-size: 2.9vh; }      /* ~31 px */
.tv .t-l { font-size: 3.6vh; }      /* ~39 px */
.tv .t-xl { font-size: 4.6vh; }     /* ~50 px */
.tv .t-h1 { font-size: 5.8vh; }     /* ~63 px */
.tv .t-clock { font-size: 11vh; }   /* ~119 px */
.tv .t-huge { font-size: 14vh; }    /* ~151 px */
</style>
