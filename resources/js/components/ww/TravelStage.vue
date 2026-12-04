<script setup lang="ts">
/**
 * The picture of The Rounds and The Long Way Round: a map that travels from place to place, with the place's webcam,
 * its reading, its three days, its notable things, a list or a title card coming in over it and leaving again
 * (lib/travel.ts says when; app/Support/Stops.php what).
 *
 * The map is one SVG whose view is moved (never remounted), so going from one stop to the next is a visible journey,
 * a HOP: the camera zooms out until both places are in sight, travels across, and zooms back in (lib/travel.ts
 * `between`); on arrival a pin drops on the place. No lines are drawn between places (the owner: "not useful"); the
 * other places of the trip are dots, gold once visited. Pins and their names are drawn over the SVG at a constant
 * size, whatever the zoom.
 *
 * Over the map, on the left (the presenter stands on the right): a webcam, large, which shrinks to make room when the
 * days or the notable things come; or, with no webcam, the reading; the three days or the notable things below; a
 * list of places (a joined line), or a title card (the open, a leg, the close). Each slides in from the left and out
 * the same way. The camera then keeps what the stop is about in the right part of the map.
 *
 * Everything moves by CSS transitions or by the clock (requestAnimationFrame), never by interaction, so the recorder
 * films what a viewer sees.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import WeatherIcon from '@/components/ww/WeatherIcon.vue';
import { COUNTRIES, X, Y } from '@/lib/geo';
import { weatherLabel } from '@/lib/format';
import { between, canShow, travelMs, viewOf } from '@/lib/travel';
import type { Phase, Pin, Stop, View } from '@/lib/travel';

const props = defineProps<{
    /** where the map is (between two visits: where it is going) */
    stop: Stop | null;
    /** what is over the map now */
    phase: Phase;
    /** every place of the show, in order (a dot each, and what an overview frames) */
    route: Pin[];
    /** the places already visited (their dots turn gold) */
    trail: Pin[];
    /** this place's number among the show's places, and how many (a corner mark); 0: none */
    n?: number; of?: number;
    /** the webcam URL for an image (the same one the recorder pre-loads) */
    camUrl: (image: string) => string;
}>();

// --- the box ----------------------------------------------------------------------------------------------------
const el = ref<HTMLDivElement | null>(null);
const size = ref({ w: 1200, h: 600 });
const aspect = computed(() => size.value.w / Math.max(1, size.value.h));
let ro: ResizeObserver | null = null;

// --- what is shown over the map ---------------------------------------------------------------------------------
const camBad = ref<Record<string, boolean>>({});
const camOk = computed(() => !!props.stop?.cam && !camBad.value[props.stop.cam.image]);
const shown = computed<Phase>(() => canShow(props.stop, props.phase, camOk.value));
// what the overlays are drawn from: the stop while something is shown; kept while they leave (so nothing changes
// half-way through its exit)
const ov = ref<Stop | null>(props.stop);
watch([() => props.stop, shown], ([s, p]) => { if (p !== 'map' || !ov.value) ov.value = s; }, { immediate: true });
const has = (p: Phase[]) => p.includes(shown.value);
const camOn = computed(() => has(['cam', 'days', 'notes']) && !!ov.value?.cam && !camBad.value[ov.value.cam.image]);
const nowOn = computed(() => !camOn.value && has(['now', 'days', 'notes']) && ov.value?.current?.temp != null);
const aside = computed(() => shown.value !== 'map');

// --- the camera -------------------------------------------------------------------------------------------------
const target = computed<View | null>(() => viewOf(props.stop, props.route, aspect.value, aside.value));
const cam = ref<View>({ x: 180, y: 50, w: 330 });
const dropDelay = ref(0);                // the pin drops as the journey ends (ms after it starts)
let moveMs = 0, journey = false;
let from: View = cam.value, to: View = cam.value, t0 = 0, raf = 0, placed = false;
function frame(now: number) {
    const t = moveMs ? (now - t0) / moveMs : 1;
    cam.value = t >= 1 ? to : between(from, to, t, journey, aspect.value);
    raf = t >= 1 ? 0 : requestAnimationFrame(frame);
}
let lastKey: string | null = null;
watch(target, (v) => {
    if (!v) return;
    const travel = lastKey !== null && props.stop?.key !== lastKey;
    lastKey = props.stop?.key ?? null;
    if (!placed) { placed = true; cam.value = from = to = v; dropDelay.value = 0; return; }   // the first view: no journey
    from = { ...cam.value };
    to = v;
    // a new stop: the journey (its length by distance); the same stop, something came or went: a short shift
    moveMs = travel ? Math.max(650, travelMs(from, to)) : 650;
    t0 = performance.now();
    journey = travel;
    if (travel) dropDelay.value = moveMs - 150;
    if (!raf) raf = requestAnimationFrame(frame);
}, { immediate: true });

const viewH = computed(() => cam.value.w / aspect.value);
const viewBox = computed(() => `${(cam.value.x - cam.value.w / 2).toFixed(3)} ${(cam.value.y - viewH.value / 2).toFixed(3)} ${cam.value.w.toFixed(3)} ${viewH.value.toFixed(3)}`);
/** A place on the map, in % of the box (for the pins drawn over the SVG). */
const at = (p: Pin) => ({ left: `${((X(p.lon) - (cam.value.x - cam.value.w / 2)) / cam.value.w) * 100}%`, top: `${((Y(p.lat) - (cam.value.y - viewH.value / 2)) / viewH.value) * 100}%` });

// --- the places of the trip -----------------------------------------------------------------------------------------
const here = computed<Pin[]>(() => (props.stop && (props.stop.kind === 'place' || props.stop.kind === 'group') ? props.stop.pins : []));
const isHere = (p: Pin) => here.value.some((h) => h.lat === p.lat && h.lon === p.lon);
const visited = (p: Pin) => props.trail.some((h) => h.lat === p.lat && h.lon === p.lon);
const dots = computed(() => props.route.filter((p) => !isHere(p)));

// --- display helpers ------------------------------------------------------------------------------------------------
const day = (t: number, tz?: string) => new Intl.DateTimeFormat('en-US', { timeZone: tz || undefined, weekday: 'short' }).format(new Date(t * 1000));
const sky = (code?: number, isDay?: boolean) => (code == null ? '' : weatherLabel(code, isDay !== false).label);
const deg = (n?: number | null) => (n == null ? '' : `${Math.round(n)}°`);
const spanOf = (ds: NonNullable<Stop['days']>) => { const lo = Math.min(...ds.map((d) => d.min)), hi = Math.max(...ds.map((d) => d.max)); return { lo, r: Math.max(1, hi - lo) }; };

onMounted(() => {
    const fit = () => { if (el.value && el.value.clientWidth && el.value.clientHeight) size.value = { w: el.value.clientWidth, h: el.value.clientHeight }; };
    fit();
    ro = new ResizeObserver(fit);
    if (el.value) ro.observe(el.value);
});
onBeforeUnmount(() => { ro?.disconnect(); cancelAnimationFrame(raf); });
</script>

<template>
    <div ref="el" class="travel" :style="{ '--u': `${size.h / 100}px` }">
        <!-- the map: one view, moved -->
        <svg class="map" :viewBox="viewBox" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
            <rect x="-400" y="-300" width="1160" height="780" class="sea" />
            <g v-once>
                <path v-for="c in COUNTRIES" :key="c.name" :d="c.d" class="land" vector-effect="non-scaling-stroke" />
            </g>
        </svg>
        <div class="vignette" />

        <!-- the other places of the trip: gold once visited -->
        <i v-for="p in dots" :key="`d-${p.name}-${p.lat}`" class="dot" :class="{ seen: visited(p) }" :style="at(p)" />
        <!-- the place (or places) spoken about: a pin dropped as the map arrives, its name beside it -->
        <div v-for="(p, k) in here" :key="`${stop?.key}-${p.name}`" class="pin" :class="{ main: here.length === 1 }"
            :style="{ ...at(p), animationDelay: `${dropDelay + k * 120}ms` }">
            <span v-if="here.length === 1" class="ring" />
            <svg viewBox="0 0 24 32" class="drop" aria-hidden="true"><path d="M12,1 C5.9,1 1,5.8 1,11.8 C1,19.6 12,31 12,31 C12,31 23,19.6 23,11.8 C23,5.8 18.1,1 12,1 Z" /><circle cx="12" cy="11.6" r="4.3" /></svg>
            <span class="name">{{ p.name }}<b v-if="here.length > 1 && p.temp != null">{{ deg(p.temp) }}</b></span>
        </div>
        <div v-if="n && of && of > 1" class="count"><b>{{ n }}</b> / {{ of }}</div>

        <!-- the webcam: large with the first words, smaller when the days or the notable things come -->
        <figure v-if="ov?.cam && !camBad[ov.cam.image]" class="ov cam" :class="{ on: camOn, small: camOn && shown !== 'cam' }">
            <img :src="camUrl(ov.cam.image)" :alt="ov.cam.name ?? 'Live camera'" referrerpolicy="no-referrer" @error="camBad = { ...camBad, [ov.cam.image]: true }" />
            <figcaption><i />Live<span v-if="ov.cam.name"> · {{ ov.cam.name }}</span></figcaption>
            <div v-if="ov.current?.temp != null" class="chip">
                <WeatherIcon class="chip-icon" :code="ov.current.code ?? 3" :night="ov.current.is_day === false" />
                <b>{{ deg(ov.current.temp) }}</b><span>{{ sky(ov.current.code, ov.current.is_day) }}</span>
            </div>
        </figure>
        <!-- no webcam: the reading -->
        <div v-if="ov?.current?.temp != null" class="ov now" :class="{ on: nowOn, small: nowOn && shown !== 'now' }">
            <div class="now-main">
                <WeatherIcon class="now-icon" :code="ov.current.code ?? 3" :night="ov.current.is_day === false" />
                <span class="now-temp">{{ deg(ov.current.temp) }}</span>
            </div>
            <div class="now-sky">{{ sky(ov.current.code, ov.current.is_day) }}</div>
            <div v-if="ov.current.feels != null || ov.current.humidity != null" class="now-facts">
                <span v-if="ov.current.feels != null">Feels {{ deg(ov.current.feels) }}</span>
                <span v-if="ov.current.humidity != null">Humidity {{ Math.round(ov.current.humidity) }}%</span>
            </div>
        </div>
        <!-- the days ahead, on one temperature scale -->
        <div v-if="ov?.days?.length" class="ov low days" :class="{ on: shown === 'days' }">
            <div v-for="(d, i) in ov.days.slice(0, 3)" :key="d.t" class="day">
                <div class="day-name">{{ i === 0 ? 'Today' : day(d.t, ov.tz) }}</div>
                <WeatherIcon class="day-icon" :code="d.code" />
                <div class="day-temps"><b>{{ deg(d.max) }}</b><span>{{ deg(d.min) }}</span></div>
                <div class="range"><i :style="{ left: `${((d.min - spanOf(ov.days).lo) / spanOf(ov.days).r) * 100}%`, right: `${100 - ((d.max - spanOf(ov.days).lo) / spanOf(ov.days).r) * 100}%` }" /></div>
                <div class="rain">{{ Math.round(d.rain ?? 0) }}%</div>
            </div>
        </div>
        <!-- the notable things -->
        <div v-if="ov?.notes?.length" class="ov low notes" :class="{ on: shown === 'notes' }">
            <div class="eyebrow">Around {{ ov.label }}</div>
            <ol><li v-for="(t, i) in ov.notes.slice(0, 3)" :key="i" :style="{ transitionDelay: shown === 'notes' ? `${0.12 + i * 0.12}s` : '0s' }">{{ t }}</li></ol>
        </div>
        <!-- a joined line: its places, each with its temperature -->
        <div v-if="ov?.kind === 'group'" class="ov side list" :class="{ on: shown === 'list' }">
            <div class="eyebrow">{{ ov.title }}</div>
            <ol>
                <li v-for="(p, i) in ov.pins.slice(0, 7)" :key="p.name" :style="{ transitionDelay: shown === 'list' ? `${0.1 + i * 0.08}s` : '0s' }">
                    <WeatherIcon v-if="p.code != null" class="li-icon" :code="p.code" /><span class="li-name">{{ p.name }}</span><b v-if="p.temp != null">{{ deg(p.temp) }}</b>
                </li>
            </ol>
        </div>
        <!-- the open, a leg, the close -->
        <div v-if="ov?.title && (ov.kind === 'overview' || ov.kind === 'leg')" class="ov side card" :class="{ on: shown === 'card' }">
            <div class="eyebrow">{{ ov.eyebrow }}</div>
            <div class="card-title">{{ ov.title }}</div>
            <div class="rule" />
            <div v-if="ov.sub" class="card-sub">{{ ov.sub }}</div>
            <ul v-if="ov.items?.length" class="card-items"><li v-for="t in ov.items" :key="t">{{ t }}</li></ul>
        </div>
    </div>
</template>

<style scoped>
.travel { position: absolute; inset: 0; overflow: hidden; background: #0d1422; color: var(--color-ink, #f0efec); line-height: 1.2; }
.map { position: absolute; inset: 0; width: 100%; height: 100%; display: block; }
.sea { fill: #0a1120; }
.land { fill: #2c3a55; stroke: #4a5d80; stroke-width: 0.8; }
.vignette { position: absolute; inset: 0; pointer-events: none; background: radial-gradient(ellipse at 62% 50%, rgba(4, 6, 14, 0) 45%, rgba(4, 6, 14, 0.55) 100%); }

/* the places: a dot each; the one spoken about a pin that drops in (eased, no bounce) with a slow ring */
.dot { position: absolute; width: calc(var(--u) * 1.5); height: calc(var(--u) * 1.5); margin: calc(var(--u) * -0.75) 0 0 calc(var(--u) * -0.75); border-radius: 50%;
    background: #e8edf5; opacity: 0.45; box-shadow: 0 0 0 calc(var(--u) * 0.3) rgba(13, 20, 34, 0.8); }
.dot.seen { background: #f0b429; opacity: 0.85; }
.pin { position: absolute; width: 0; height: 0; animation: pin-in 0.42s cubic-bezier(0.2, 0.8, 0.2, 1) both; }
@keyframes pin-in { from { opacity: 0; transform: translateY(calc(var(--u) * -7)); } }
.drop { position: absolute; left: calc(var(--u) * -2.6); top: calc(var(--u) * -6.6); width: calc(var(--u) * 5.2); height: calc(var(--u) * 6.9); overflow: visible;
    filter: drop-shadow(0 calc(var(--u) * 0.5) calc(var(--u) * 0.8) rgba(0, 0, 0, 0.55)); }
.drop path { fill: #f0b429; stroke: #0d1422; stroke-width: 1.2; }
.drop circle { fill: #0d1422; }
.pin:not(.main) .drop { left: calc(var(--u) * -1.8); top: calc(var(--u) * -4.6); width: calc(var(--u) * 3.6); height: calc(var(--u) * 4.8); }
.ring { position: absolute; left: calc(var(--u) * -3); top: calc(var(--u) * -1.2); width: calc(var(--u) * 6); height: calc(var(--u) * 2.4); border-radius: 50%;
    border: calc(var(--u) * 0.35) solid #f0b429; opacity: 0; animation: ring 2.2s ease-out 0.5s infinite; }
@keyframes ring { 0% { opacity: 0.8; transform: scale(0.4); } 100% { opacity: 0; transform: scale(2.4); } }
.name { position: absolute; left: calc(var(--u) * 3.2); top: calc(var(--u) * -5.4); display: flex; gap: calc(var(--u) * 1.4); align-items: baseline; white-space: nowrap;
    padding: calc(var(--u) * 0.5) calc(var(--u) * 1.6); border-radius: calc(var(--u) * 1); background: rgba(5, 8, 18, 0.82); box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.12);
    font-size: calc(var(--u) * 4.4); font-weight: 700; letter-spacing: -0.01em; }
.name b { color: #f0b429; font-variant-numeric: tabular-nums; }
.pin:not(.main) .name { left: calc(var(--u) * 2.4); top: calc(var(--u) * -4.2); font-size: calc(var(--u) * 3.3); }
.count { position: absolute; right: calc(var(--u) * 3); top: calc(var(--u) * 3); padding: calc(var(--u) * 0.5) calc(var(--u) * 1.8); border-radius: 99px; background: rgba(5, 8, 18, 0.78);
    font-size: calc(var(--u) * 3.6); color: var(--color-ink-2, #c3c2b7); font-variant-numeric: tabular-nums; }
.count b { color: #fff; }

/* over the map: each slides in from the left, and out the same way */
.ov { position: absolute; opacity: 0; transform: translateX(calc(var(--u) * -9)); transition: opacity 0.32s ease, transform 0.45s cubic-bezier(0.2, 0.8, 0.2, 1); pointer-events: none; }
.ov.on { opacity: 1; transform: none; }
.eyebrow { font-size: calc(var(--u) * 3.6); font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--accent, #f0b429); }
.ov.low { left: 3%; bottom: 5%; width: 56%; height: 35%; }
.ov.side { left: 3%; top: 6%; bottom: 6%; width: 44%; }

/* the webcam: 56% of the width, 16:9; smaller (scaled from its corner) when something comes below it */
.cam { left: 3%; top: 5%; width: 56%; aspect-ratio: 16 / 9; margin: 0; overflow: hidden; border-radius: calc(var(--u) * 2.2); background: #000; transform-origin: 0 0;
    box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.16), 0 calc(var(--u) * 2) calc(var(--u) * 6) rgba(0, 0, 0, 0.55); }
.cam.on.small { transform: scale(0.7); }
.cam img { width: 100%; height: 100%; object-fit: cover; display: block; }
.cam figcaption { position: absolute; left: calc(var(--u) * 2); top: calc(var(--u) * 1.8); display: flex; align-items: center; gap: calc(var(--u) * 1); max-width: 90%;
    padding: calc(var(--u) * 0.4) calc(var(--u) * 1.4); border-radius: calc(var(--u) * 0.8); background: rgba(0, 0, 0, 0.55);
    font-size: calc(var(--u) * 3); font-weight: 600; color: #fff; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cam figcaption i { flex: none; width: calc(var(--u) * 1.6); height: calc(var(--u) * 1.6); border-radius: 50%; background: #ef4444; box-shadow: 0 0 calc(var(--u) * 1.2) #ef4444; }
.chip { position: absolute; left: calc(var(--u) * 2); bottom: calc(var(--u) * 2); display: flex; align-items: center; gap: calc(var(--u) * 1.4);
    padding: calc(var(--u) * 0.6) calc(var(--u) * 2.2) calc(var(--u) * 0.6) calc(var(--u) * 1.2); border-radius: calc(var(--u) * 1.4); background: rgba(5, 8, 18, 0.82); }
.chip-icon { width: calc(var(--u) * 7); height: calc(var(--u) * 7); }
.chip b { font-size: calc(var(--u) * 7); font-weight: 700; letter-spacing: -0.03em; font-variant-numeric: tabular-nums; }
.chip span { font-size: calc(var(--u) * 3.8); font-weight: 600; color: var(--color-ink-2, #c3c2b7); }

/* the reading (no webcam) */
.now { left: 3%; top: 6%; width: 40%; padding: calc(var(--u) * 3) calc(var(--u) * 4); border-radius: calc(var(--u) * 2.2); background: rgba(8, 12, 26, 0.86); transform-origin: 0 0;
    box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.1), 0 calc(var(--u) * 2) calc(var(--u) * 6) rgba(0, 0, 0, 0.45); }
.now.on.small { transform: scale(0.78); }
.now-main { display: flex; align-items: center; gap: calc(var(--u) * 2.4); }
.now-icon { width: calc(var(--u) * 17); height: calc(var(--u) * 17); }
.now-temp { font-size: calc(var(--u) * 19); font-weight: 700; letter-spacing: -0.04em; line-height: 0.9; font-variant-numeric: tabular-nums; }
.now-sky { margin-top: calc(var(--u) * 1.4); font-size: calc(var(--u) * 5.6); font-weight: 600; }
.now-facts { margin-top: calc(var(--u) * 1); display: flex; gap: calc(var(--u) * 3); font-size: calc(var(--u) * 3.6); color: var(--color-ink-2, #c3c2b7); }

/* the days */
.days { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: calc(var(--u) * 1.8); }
.day { display: grid; grid-template-columns: auto 1fr; grid-template-rows: auto auto auto; align-items: center; column-gap: calc(var(--u) * 1.6); row-gap: calc(var(--u) * 0.8);
    padding: calc(var(--u) * 2.2) calc(var(--u) * 2.4); border-radius: calc(var(--u) * 2); background: rgba(8, 12, 26, 0.88); box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.1); }
.day-name { grid-column: 1 / -1; font-size: calc(var(--u) * 3.8); font-weight: 600; color: var(--color-ink-2, #c3c2b7); }
.day-icon { width: calc(var(--u) * 9.5); height: calc(var(--u) * 9.5); grid-row: 2; }
.day-temps { grid-row: 2; display: flex; align-items: baseline; gap: calc(var(--u) * 1.2); font-variant-numeric: tabular-nums; }
.day-temps b { font-size: calc(var(--u) * 6.4); font-weight: 700; }
.day-temps span { font-size: calc(var(--u) * 4.4); color: var(--color-ink-3, #8a897f); }
.range { grid-column: 1 / -1; position: relative; height: calc(var(--u) * 1); border-radius: 99px; background: rgba(255, 255, 255, 0.12); }
.range i { position: absolute; top: 0; bottom: 0; border-radius: 99px; background: linear-gradient(to right, #6cb6ff, #ffc857); }
.rain { grid-column: 1 / -1; font-size: calc(var(--u) * 3.4); font-weight: 600; color: #8cc4ff; font-variant-numeric: tabular-nums; }
.rain::before { content: 'Rain '; color: var(--color-ink-3, #8a897f); font-weight: 500; }
.days .day { opacity: 0; transform: translateY(calc(var(--u) * 3)); transition: opacity 0.3s ease, transform 0.4s cubic-bezier(0.2, 0.8, 0.2, 1); }
.days.on .day { opacity: 1; transform: none; }
.days.on .day:nth-child(2) { transition-delay: 0.08s; }
.days.on .day:nth-child(3) { transition-delay: 0.16s; }

/* the notable things, the list, the card: a dark board */
.notes, .list, .card { padding: calc(var(--u) * 3) calc(var(--u) * 3.6); border-radius: calc(var(--u) * 2.2); background: rgba(8, 12, 26, 0.9); box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.1); }
.notes ol, .list ol { margin: calc(var(--u) * 1.6) 0 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: calc(var(--u) * 1.4); }
.notes li { font-size: calc(var(--u) * 4.6); font-weight: 600; line-height: 1.2; padding-left: calc(var(--u) * 3); position: relative;
    opacity: 0; transform: translateX(calc(var(--u) * -3)); transition: opacity 0.3s ease, transform 0.4s ease; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; }
.notes li::before { content: ''; position: absolute; left: 0; top: 0.42em; width: calc(var(--u) * 1.4); height: calc(var(--u) * 1.4); border-radius: 0.2em; background: var(--color-warning, #fab219); transform: rotate(45deg); }
.list li { display: flex; align-items: center; gap: calc(var(--u) * 1.8); padding-bottom: calc(var(--u) * 1.2); border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    font-size: calc(var(--u) * 4.8); opacity: 0; transform: translateX(calc(var(--u) * -3)); transition: opacity 0.3s ease, transform 0.4s ease; }
.notes.on li, .list.on li { opacity: 1; transform: none; }
.li-icon { flex: none; width: calc(var(--u) * 6); height: calc(var(--u) * 6); }
.li-name { flex: 1 1 auto; min-width: 0; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.list li b { font-weight: 700; font-variant-numeric: tabular-nums; }
.card { display: flex; flex-direction: column; justify-content: center; gap: calc(var(--u) * 2.2); }
.card-title { font-size: calc(var(--u) * 10); font-weight: 700; letter-spacing: -0.025em; line-height: 1.04; text-wrap: balance; }
.rule { width: calc(var(--u) * 12); height: calc(var(--u) * 0.8); border-radius: 99px; background: var(--accent, #f0b429); }
.card-sub { font-size: calc(var(--u) * 4.4); color: var(--color-ink-2, #c3c2b7); line-height: 1.3; }
.card-items { margin: 0; padding: 0; list-style: none; display: flex; flex-wrap: wrap; gap: calc(var(--u) * 1) calc(var(--u) * 1.2); }
.card-items li { padding: calc(var(--u) * 0.5) calc(var(--u) * 1.6); border-radius: 99px; background: rgba(255, 255, 255, 0.1); font-size: calc(var(--u) * 3.8); font-weight: 600; }

@media (prefers-reduced-motion: reduce) {
    .ov, .pin, .day, li { transition-duration: 0.01s; animation-duration: 0.01s; }
}
</style>
