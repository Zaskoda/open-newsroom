<script setup lang="ts">
/**
 * One Broadcast picture (a visual of a line): the programme card, the calendar, a headline, a photo, a map, a list,
 * the markets, the weather, the planet's vitals, the close.
 *
 * It fills the box it is given (BroadcastStage) and sizes everything in that box's unit, `--su` (1% of its height),
 * so it works over the anchor's shoulder, beside a presenter and full screen. Photos and maps bleed to the edges of
 * the box; everything else keeps a margin, and keeps clear of the box's right edge by `--safe-r` (set by the page
 * where a presenter overlaps the box), so no text can end up behind a face.
 *
 * Nothing here repeats the spoken line: the words are in the captions.
 *
 * The newer shows' pictures (docs/SHOWS-BIBLE.md, "Pictures"):
 *   route      The Long Way Round's globe: the leg's places as points, a line through the ones `done`, the current one
 *              (`at`: its index or its name) pinned and named. {type:'route', leg, places:[{name,lat,lon,done}], at}
 *   leg        a leg's title card: its name over the map. {type:'leg', leg, title} (also the card between two shows)
 *   hour       On the Hour's clock face at the hour, the count beside it. {type:'hour', hour, count}
 *   hour-item  one change: "2 of 3", its kind, the sentence, and its picture (a photo, a figure with its arrow, or a
 *              pin on the map). {type:'hour-item', n, of, kind, title, image?, figure?, pin?}
 *   rundown    the running order of a part of the news: short titles, the current one lit, the ones told dimmed
 *              (the player shows it on the wall during the anchor's hand-off). {type:'rundown', heading, items, at,
 *              marks?: ['following' | null…] (a followed story, told at the end of the part by its field reporter)}
 *   tiles      a board of readings (space weather, the cyber report's counts). {type:'tiles', heading, tiles:[{label, value, unit, note, warn}]}
 *   opening    the edition's card, with when it was prepared: a calendar leaf, a clock at that time and a morning coffee
 *              (an evening lamp), drawn here. {type:'opening', edition, date, prepared, weekday, day, month, time, part, prepared_label}
 */
import { computed, ref, watch } from 'vue';
import BroadcastPhoto from '@/components/ww/BroadcastPhoto.vue';
import EditionGlyph from '@/components/ww/EditionGlyph.vue';
import WeatherIcon from '@/components/ww/WeatherIcon.vue';
import WorldMap from '@/components/ww/WorldMap.vue';
import { clock, compass, weatherLabel } from '@/lib/format';
import type { BroadcastVisual } from '@/types/ww';

import { useNewsroom, wordParts } from '@/composables/useNewsroom';
const props = defineProps<{
    visual: BroadcastVisual; edition?: string; segTitle?: string; next: { name: string; at: string }; tz: string;
    /** this visual's place among the line's visuals (headlines are numbered) */
    index?: number; count?: number;
    /** the photo fills the whole screen (the 'full' shot): it drifts slowly and its credit moves clear of the top bar */
    full?: boolean;
}>();

const v = computed(() => props.visual);
const type = computed(() => v.value.type);
const EDITION = (e?: string) => (e ? e[0].toUpperCase() + e.slice(1) + ' edition' : '');
const zone = computed(() => v.value.tz ?? props.tz);

// a photo whose link is dead falls back to the map or the title card
const broken = ref(false);
watch(() => v.value.image?.url, () => (broken.value = false));
const hasPhoto = computed(() => !!v.value.image?.url && !broken.value);

// --- an analyst's finding: the reading against its usual band, with the recent series ------------------------
const finding = computed(() => {
    if (type.value !== 'finding') return null;
    const pts = ((v.value.series ?? []) as [number, number][]).filter((p) => Number.isFinite(p[1]));
    const band = (v.value.band ?? null) as [number, number] | null;
    const vals = [...pts.map((p) => p[1]), ...(band ?? []), ...(v.value.value != null ? [Number(v.value.value)] : [])];
    if (pts.length < 2 || !vals.length) return { chart: null, band };
    const lo = Math.min(...vals), hi = Math.max(...vals), pad = (hi - lo || 1) * 0.12;
    const y = (x: number) => 28 - ((x - (lo - pad)) / (hi - lo + 2 * pad)) * 26;
    const t0 = pts[0][0], t1 = pts.at(-1)![0];
    const x = (t: number) => ((t - t0) / Math.max(1, t1 - t0)) * 100;
    return { band, chart: { d: pts.map((p, i) => `${i ? 'L' : 'M'}${x(p[0]).toFixed(1)},${y(p[1]).toFixed(1)}`).join(' '),
        bandY: band ? [y(band[1]), y(band[0])] : null, last: [x(pts.at(-1)![0]), y(pts.at(-1)![1])] } };
});
const CONFIDENCE: Record<string, string> = { preliminary: 'Preliminary: the latest reading can be revised', forecast: 'A forecast', claimed: 'Claims, not confirmed', official: 'Official', measured: 'Measured' };

// --- map ---------------------------------------------------------------------------------------------
const short = (c: string) => (c === 'United States of America' ? 'United States' : c);
const mapCounts = computed(() => Object.fromEntries((v.value.countries ?? []).map((c: string, i: number) => [c, Math.max(1, 5 - i)])));
const mapFocus = computed<string[]>(() => (v.value.countries ?? []).slice(0, 1));
// the specific places a story names (a gulf, a city, an island: Support/Pins), pinned on top of the shaded countries
const mapPins = computed(() => (v.value.pins ?? []).map((p: { name: string; lat: number; lon: number }) => ({ lat: Number(p.lat), lon: Number(p.lon), label: p.name, lit: true, color: '#f0b429' })));
const whereParts = computed(() => {
    const all = [...(v.value.places ?? []), ...(v.value.countries ?? []).map(short)].filter((x: string, i: number, a: string[]) => a.indexOf(x) === i);
    return { main: all[0] ?? '', rest: all.slice(1, 4) };
});

// --- the route (The Long Way Round) ------------------------------------------------------------------------
interface Stop { name: string; lat: number; lon: number; done?: boolean }
const stops = computed<Stop[]>(() => ((v.value.places ?? []) as Stop[]).map((p) => ({ ...p, lat: Number(p.lat), lon: Number(p.lon) })).filter((p) => Number.isFinite(p.lat) && Number.isFinite(p.lon)));
// `at` is the current place: its index in places, or its name
const atIndex = computed(() => { const a = v.value.at; return typeof a === 'number' ? a : stops.value.findIndex((p) => p.name === a); });
const routePoints = computed(() => stops.value.map((p, i) => ({ lat: p.lat, lon: p.lon, label: p.name, lit: i === atIndex.value, color: i === atIndex.value ? '#f0b429' : p.done ? '#f0b429' : '#e8edf5' })));
// the line runs through the places done, and on to the one being spoken about
const routeDone = computed(() => stops.value.filter((p, i) => p.done || i === atIndex.value));
/** Frame the leg: the box round its places, with room, never tighter than 40° of longitude. */
const routeFrame = computed<{ center?: [number, number]; span?: number; mark?: number }>(() => {
    const s = stops.value;
    if (!s.length) return {};
    const lats = s.map((p) => p.lat), lons = s.map((p) => p.lon);
    const [la0, la1, lo0, lo1] = [Math.min(...lats), Math.max(...lats), Math.min(...lons), Math.max(...lons)];
    const span = Math.min(300, Math.max(40, (lo1 - lo0) * 1.35, (la1 - la0) * 1.35 * 1.5));
    return { center: [(la0 + la1) / 2, (lo0 + lo1) / 2], span, mark: Math.min(2, Math.max(0.6, span / 150)) };
});

// --- On the Hour ------------------------------------------------------------------------------------------
const hourHand = computed(() => { const h = Number(v.value.hour ?? 0) % 12; const a = (h / 12) * 2 * Math.PI; return [50 + 24 * Math.sin(a), 50 - 24 * Math.cos(a)]; });
const hourWords = computed(() => { const h = Number(v.value.hour ?? 0) % 24; return h === 0 ? 'Midnight' : h === 12 ? 'Noon' : `${h % 12 || 12} o'clock`; });
// a market's figure: its name, its price, and which way it went (always an arrow and a sign as well as a colour)
const figure = computed(() => {
    const f = v.value.figure;
    if (!f) return null;
    const change = Number(f.change_pct ?? f.change ?? 0);
    const value = f.price ?? f.value;
    return { name: f.name ?? f.label ?? '', value: typeof value === 'number' ? price(value) : String(value ?? ''), unit: f.unit ?? '', change, dir: dir(change) };
});
const itemPin = computed(() => {
    const p = v.value.pin;
    if (!p) return null;
    const [lat, lon, name] = Array.isArray(p) ? [Number(p[0]), Number(p[1]), String(p[2] ?? '')] : [Number(p.lat), Number(p.lon), String(p.name ?? '')];
    return Number.isFinite(lat) && Number.isFinite(lon) ? { lat, lon, name } : null;
});
const KIND: Record<string, string> = { story: 'A story broke', move: 'A story moved', log: 'The log', market: 'Markets', warning: 'A warning', quake: 'The ground', sky: 'The sky', own: 'Our own' };

// --- the opening: when the edition was prepared ------------------------------------------------------------
const prepared = computed(() => {
    if (type.value !== 'opening' || !v.value.time) return null;
    const [h, m] = String(v.value.time).split(':').map(Number);
    const ang = (x: number) => (x * Math.PI) / 180;
    const hourA = ang(((h % 12) + m / 60) * 30), minA = ang(m * 6);
    return {
        label: v.value.prepared_label ?? `Prepared ${v.value.weekday ?? ''} ${v.value.day ?? ''} ${v.value.month ?? ''}, ${v.value.time}`,
        month: String(v.value.month ?? '').slice(0, 3), day: v.value.day, weekday: String(v.value.weekday ?? '').slice(0, 3),
        morning: (v.value.part ?? 'morning') === 'morning',
        hour: [50 + 22 * Math.sin(hourA), 50 - 22 * Math.cos(hourA)], minute: [50 + 32 * Math.sin(minA), 50 - 32 * Math.cos(minA)],
    };
});

// --- calendar ----------------------------------------------------------------------------------------
const day = (d: string) => new Date(d + 'T12:00:00Z');
const fmt = (d: string, o: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat('en-US', { ...o, timeZone: 'UTC' }).format(day(d));

// --- lists -------------------------------------------------------------------------------------------
interface Item { title: string; source: string | null; pct: number | null }
const items = computed<Item[]>(() => ((v.value.items ?? []) as string[]).slice(0, 5).map((raw) => {
    let title = String(raw);
    let pct: number | null = null;
    let source: string | null = null;
    const p = title.match(/^(\d{1,3})\s?%\s*[·:–-]\s*(.+)$/);
    if (p) { pct = Math.min(100, Number(p[1])); title = p[2]; }
    const s = title.lastIndexOf(' — ');
    if (s > 12) { source = title.slice(s + 3); title = title.slice(0, s); }
    return { title, source, pct };
}));

// --- markets -----------------------------------------------------------------------------------------
interface Quote { name: string; price: number; change_pct: number | null; notes?: string[] }
const quotes = computed<Quote[]>(() => {
    const q = [...((v.value.quotes ?? []) as Quote[])];
    const b = q.findIndex((x) => /bitcoin|btc/i.test(x.name));
    if (b > 0) q.unshift(...q.splice(b, 1));   // Bitcoin first, always
    return q.slice(0, 9);
});
const price = (n: number) => (n >= 1000 ? Math.round(n).toLocaleString('en-US') : n.toFixed(2));
const dir = (c: number | null) => ((c ?? 0) > 0.004 ? 'up' : (c ?? 0) < -0.004 ? 'down' : 'flat');
const pct = (c: number | null) => `${(c ?? 0) > 0 ? '+' : (c ?? 0) < 0 ? '−' : ''}${Math.abs(c ?? 0).toFixed(1)}%`;
const arrow = (c: number | null) => ({ up: '▲', down: '▼', flat: '●' })[dir(c)];

// --- weather -----------------------------------------------------------------------------------------
const dayName = (t: number, long = false) => new Intl.DateTimeFormat('en-US', { timeZone: zone.value, weekday: long ? 'long' : 'short' }).format(new Date(t * 1000));
// a place report's side column: its live webcam and a small map with its pin (then the weather keeps two days)
const side = computed(() => !!(v.value.pin || v.value.cam));
const camBroken = ref(false);
watch(() => v.value.cam?.image, () => (camBroken.value = false));
const camSrc = computed(() => (v.value.cam?.image ? `${v.value.cam.image}${v.value.cam.image.includes('?') ? '&' : '?'}t=${Math.floor(Date.now() / 60000)}` : ''));
const pinPoints = computed(() => (v.value.pin ? [{ lat: Number(v.value.pin[0]), lon: Number(v.value.pin[1]), label: v.value.place ?? '', here: true, lit: true, color: '#f0b429' }] : []));
const days = computed(() => ((v.value.days ?? []) as { t: number; max: number; min: number; code: number; rain?: number | null; sunrise?: number; sunset?: number }[]).slice(0, side.value ? 2 : 4));
const span = computed(() => {
    const lo = Math.min(...days.value.map((d) => d.min));
    const hi = Math.max(...days.value.map((d) => d.max));
    return { lo, range: Math.max(1, hi - lo) };
});
const sunTime = (t?: number) => (t ? clock(new Date(t * 1000), zone.value) : null);

// --- vitals ------------------------------------------------------------------------------------------
/** A series as an SVG path in a 100×30 box (the last `keep` points), plus where it ends. */
function spark(series: number[] | undefined, keep = 120, against?: number[]) {
    const s = (series ?? []).filter((n) => Number.isFinite(n)).slice(-keep);
    if (s.length < 3) return null;
    const ref2 = (against ?? []).slice(-keep);
    const all = [...s, ...ref2];
    const lo = Math.min(...all);
    const hi = Math.max(...all);
    const y = (n: number) => 27 - ((n - lo) / Math.max(1e-9, hi - lo)) * 24;
    const line = (a: number[]) => a.map((n, i) => `${i ? 'L' : 'M'}${((i / (a.length - 1)) * 96 + 2).toFixed(1)},${y(n).toFixed(1)}`).join('');
    return { d: line(s), ref: ref2.length > 2 ? line(ref2) : null, end: [98, y(s[s.length - 1])] as [number, number] };
}
const signed = (n: number, d = 2) => `${n > 0 ? '+' : n < 0 ? '−' : ''}${Math.abs(n).toFixed(d)}`;
const vitals = computed(() => {
    const x = v.value;
    const out: { key: string; label: string; value: string; unit: string; note: string; warn: boolean; spark: ReturnType<typeof spark> }[] = [];
    if (x.enso) out.push({ key: 'enso', label: 'El Niño index', value: signed(Number(x.enso.oni)), unit: '°C', note: x.enso.state ?? '', warn: Math.abs(Number(x.enso.oni)) >= 1.5, spark: spark(x.enso.series, 36) });
    if (x.coral) out.push({ key: 'coral', label: `Coral heat stress · ${(x.coral.reef ?? 'the reef').replace(/^the /, '')}`, value: Number(x.coral.dhw).toFixed(1), unit: 'heating weeks', note: x.coral.alert ?? '', warn: Number(x.coral.level ?? 0) >= 1, spark: spark(x.coral.series, 180) });
    if (x.co2) out.push({ key: 'co2', label: 'CO₂ · Mauna Loa', value: Number(x.co2.ppm).toFixed(1), unit: 'ppm', note: `${signed(Number(x.co2.change), 1)} in a year`, warn: false, spark: spark(x.co2.series, 400) });
    if (x.ice) out.push({ key: 'ice', label: 'Arctic sea ice', value: Number(x.ice.mkm2).toFixed(2), unit: 'M km²', note: `${signed(Number(x.ice.anomaly))} vs normal`, warn: false, spark: spark(x.ice.series, 180, x.ice.normal_series) });
    return out;
});
const { name: newsroomName } = useNewsroom();
const brandMark = computed(() => wordParts(v.value.name ?? newsroomName.value));
</script>

<template>
    <div class="pic" :class="[`pic-${type}`, { full }]">
        <!-- the programme's own card: the opening, and a segment's name while the anchor introduces it -->
        <div v-if="type === 'opening' || type === 'brand'" class="card center">
            <div class="ident">
                <div class="mark"><EditionGlyph :edition="v.edition ?? edition" /></div>
                <div class="wordmark">{{ brandMark[0] }}<span>{{ brandMark[1] }}</span></div>
                <div class="rule" />
                <div class="ident-title">{{ type === 'brand' ? segTitle : EDITION(v.edition ?? edition) }}</div>
                <div v-if="v.date && !prepared" class="ident-sub">{{ v.date }}</div>
                <!-- when it was made: the calendar, the clock, and the time of day (coffee in the morning, a lamp in the evening) -->
                <div v-if="prepared" class="prep">
                    <div class="leaf prep-leaf"><span class="leaf-m">{{ prepared.month }}</span><span class="leaf-d">{{ prepared.day }}</span><span class="leaf-w">{{ prepared.weekday }}</span></div>
                    <svg viewBox="0 0 100 100" class="prep-clock" aria-hidden="true">
                        <circle cx="50" cy="50" r="45" class="cf-rim" />
                        <line v-for="k in 12" :key="k" :x1="50 + 36 * Math.sin((k / 12) * 2 * Math.PI)" :y1="50 - 36 * Math.cos((k / 12) * 2 * Math.PI)"
                            :x2="50 + 41 * Math.sin((k / 12) * 2 * Math.PI)" :y2="50 - 41 * Math.cos((k / 12) * 2 * Math.PI)" class="cf-tick" :class="{ major: k % 3 === 0 }" />
                        <line x1="50" y1="50" :x2="prepared.hour[0]" :y2="prepared.hour[1]" class="cf-hour" />
                        <line x1="50" y1="50" :x2="prepared.minute[0]" :y2="prepared.minute[1]" class="cf-min" />
                        <circle cx="50" cy="50" r="3" class="cf-dot" />
                    </svg>
                    <svg v-if="prepared.morning" viewBox="0 0 100 100" class="prep-cup" aria-hidden="true">
                        <path class="steam" d="M38,30 c-6,-8 6,-12 0,-22 M52,30 c-6,-8 6,-12 0,-22 M66,30 c-6,-8 6,-12 0,-22" />
                        <path class="cup" d="M22,38 h56 v22 a24,24 0 0 1 -24,24 h-8 a24,24 0 0 1 -24,-24 z" />
                        <path class="handle" d="M78,44 h6 a10,10 0 0 1 0,20 h-7" />
                        <ellipse class="saucer" cx="50" cy="88" rx="38" ry="5" />
                    </svg>
                    <svg v-else viewBox="0 0 100 100" class="prep-cup" aria-hidden="true">
                        <path class="glow" d="M50,18 m-30,0 a30,30 0 1 0 60,0 a30,30 0 1 0 -60,0" />
                        <path class="shade" d="M32,14 h36 l10,26 h-56 z" />
                        <path class="stem" d="M50,40 v38" />
                        <path class="base" d="M34,86 h32 l-4,-8 h-24 z" />
                    </svg>
                    <div class="prep-text">{{ prepared.label }}</div>
                </div>
            </div>
        </div>

        <!-- the running order of a part (on the anchor's wall in the player; drawn here for the read view) -->
        <div v-else-if="type === 'rundown'" class="card board">
            <div class="eyebrow">{{ v.heading }}</div>
            <ol class="list rundown">
                <li v-for="(t, i) in ((v.items ?? []) as string[]).slice(0, 7)" :key="i" :class="{ now: i === v.at, past: i < (v.at ?? 0) }">
                    <span class="num">{{ i + 1 }}</span><span class="item"><span class="item-title">{{ t }}</span><span v-if="(v.marks as (string | null)[] | undefined)?.[i]" class="item-mark">{{ (v.marks as string[])[i] }}</span></span>
                </li>
            </ol>
        </div>

        <!-- a board of readings: space weather, the cyber report's counts -->
        <div v-else-if="type === 'tiles'" class="card board">
            <div class="eyebrow">{{ v.heading }}</div>
            <div class="vitals tiles">
                <div v-for="(t, i) in ((v.tiles ?? []) as { label: string; value: string; unit?: string; note?: string; warn?: boolean }[]).slice(0, 6)" :key="i" class="vital" :class="{ warn: t.warn }">
                    <div class="v-label">{{ t.label }}</div>
                    <div class="v-value">{{ t.value }}<small v-if="t.unit">{{ t.unit }}</small></div>
                    <div v-if="t.note" class="v-note"><span v-if="t.warn" class="v-flag">▲</span>{{ t.note }}</div>
                </div>
            </div>
        </div>

        <!-- coming up on the calendar -->
        <div v-else-if="type === 'calendar'" class="card board">
            <div class="eyebrow">Coming up</div>
            <div class="cal">
                <div v-for="c in (v.items ?? []).slice(0, 3)" :key="c.date + c.name" class="cal-row">
                    <div class="leaf"><span class="leaf-m">{{ fmt(c.date, { month: 'short' }) }}</span><span class="leaf-d">{{ fmt(c.date, { day: 'numeric' }) }}</span></div>
                    <div class="cal-text">
                        <div class="cal-name">{{ c.name }}</div>
                        <div class="cal-note">{{ fmt(c.date, { weekday: 'long' }) }}<template v-if="c.where"> · {{ c.where }}</template><template v-if="c.note"> · {{ c.note }}</template></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- one of the headlines: its photo (or where it is), numbered, with its title -->
        <div v-else-if="type === 'headline'" class="bleed">
            <BroadcastPhoto v-if="hasPhoto" :image="v.image" @failed="broken = true" />
            <WorldMap v-else-if="v.countries?.length" class="map" :counts="mapCounts" :focus="mapFocus" :points="mapPins" cover height="100%" />
            <div v-else class="plain" />
            <div class="scrim" />
            <div class="over">
                <div v-if="count && count > 1" class="count"><b>{{ (index ?? 0) + 1 }}</b> / {{ count }}</div>
                <div class="headline">{{ v.title }}</div>
            </div>
        </div>

        <!-- a photo: filling the box, or (a flag, a portrait, a logo: anything with a caption) shown whole beside its name -->
        <div v-else-if="type === 'image' && hasPhoto" class="bleed">
            <BroadcastPhoto :image="v.image" :whole="!!v.caption" :drift="full" @failed="broken = true" />
            <template v-if="v.caption">
                <div class="scrim low" />
                <div class="over"><div class="where"><span class="where-main">{{ v.caption }}</span><span v-if="v.image?.alt && v.image.alt.length < 60" class="where-rest">{{ v.image.alt }}</span></div></div>
            </template>
        </div>

        <!-- where it happened -->
        <div v-else-if="type === 'map'" class="bleed">
            <WorldMap class="map" :counts="mapCounts" :focus="mapFocus" :points="mapPins" cover height="100%" />
            <div class="scrim low" />
            <div class="over">
                <div v-if="whereParts.main" class="where">
                    <svg viewBox="0 0 24 24" class="pin" aria-hidden="true"><path d="M12,2 a7.5,7.5 0 0 0 -7.5,7.5 c0,5.6 7.5,12.5 7.5,12.5 s7.5,-6.9 7.5,-12.5 A7.5,7.5 0 0 0 12,2 Z m0,10.3 a2.9,2.9 0 1 1 0,-5.8 a2.9,2.9 0 0 1 0,5.8 Z" fill="currentColor" /></svg>
                    <span class="where-main">{{ whereParts.main }}</span>
                    <span v-if="whereParts.rest.length" class="where-rest">{{ whereParts.rest.join(' · ') }}</span>
                </div>
            </div>
        </div>

        <!-- a title card: a story with no pictures (or whose photo would not load) -->
        <div v-else-if="type === 'title' || type === 'story' || type === 'image'" class="card">
            <div class="title-card">
                <div v-if="v.places?.length" class="eyebrow">{{ v.places.slice(0, 3).join(' · ') }}</div>
                <h1 class="title-big">{{ v.title ?? v.caption ?? segTitle }}</h1>
            </div>
        </div>

        <!-- a list (the angles of a situation, local headlines, subjects, what people are betting on) -->
        <div v-else-if="type === 'list'" class="card board">
            <div class="eyebrow">{{ v.heading }}</div>
            <div :class="{ 'list-side': side }">
            <ol class="list" :class="{ roomy: items.length <= 3 }">
                <li v-for="(t, i) in items" :key="i">
                    <span v-if="t.pct !== null" class="odds"><b>{{ t.pct }}<small>%</small></b><i><u :style="{ width: `${t.pct}%` }" /></i></span>
                    <span v-else class="num">{{ i + 1 }}</span>
                    <span class="item"><span class="item-title">{{ t.title }}</span><span v-if="t.source" class="item-source"> {{ t.source }}</span></span>
                </li>
            </ol>
                <div v-if="side" class="side">
                    <figure v-if="v.cam && !camBroken" class="cam">
                        <img :src="camSrc" :alt="v.cam.name ?? 'Live camera'" referrerpolicy="no-referrer" @error="camBroken = true" />
                        <figcaption><i />Live<span v-if="v.cam.name"> · {{ v.cam.name }}</span></figcaption>
                    </figure>
                    <div v-if="v.pin" class="mini"><WorldMap :points="pinPoints" :center="[Number(v.pin[0]), Number(v.pin[1])]" :span="34" cover height="100%" /></div>
                </div>
            </div>
        </div>

        <!-- markets: Bitcoin first and largest; direction is always an arrow and a sign as well as a colour -->
        <div v-else-if="type === 'markets'" class="card board">
            <div class="eyebrow">Markets</div>
            <div class="quotes" :class="{ few: quotes.length <= 4 }">
                <div v-for="(q, i) in quotes" :key="q.name" class="quote" :class="[dir(q.change_pct), { lead: i === 0 && quotes.length > 4 }]">
                    <div class="q-name">{{ q.name }}</div>
                    <div class="q-price">{{ price(q.price) }}</div>
                    <div class="q-change"><span class="q-arrow">{{ arrow(q.change_pct) }}</span> {{ pct(q.change_pct) }}</div>
                    <!-- Bitcoin's notes (fear and greed, network fees), said right after its price -->
                    <div v-for="(n, k) in (q.notes ?? []).slice(0, 2)" :key="k" class="q-note">{{ n }}</div>
                </div>
            </div>
        </div>

        <!-- weather: now, then the days ahead on one temperature scale -->
        <div v-else-if="type === 'weather'" class="card board">
            <div class="eyebrow">Weather · {{ v.place }}</div>
            <div class="wx" :class="{ 'with-side': side }">
                <div v-if="v.current" class="now">
                    <div class="now-main">
                        <WeatherIcon class="now-icon" :code="v.current.code" :night="v.current.is_day === false" />
                        <span class="now-temp">{{ Math.round(v.current.temp) }}°</span>
                    </div>
                    <div class="now-label">{{ weatherLabel(v.current.code, v.current.is_day !== false).label }}</div>
                    <div class="now-facts">
                        <span>Feels {{ Math.round(v.current.feels) }}°</span>
                        <span v-if="v.current.humidity != null">Humidity {{ Math.round(v.current.humidity) }}%</span>
                        <span v-if="v.current.dir != null">Wind from {{ compass(v.current.dir) }}</span>
                    </div>
                    <div v-if="days[0]?.sunrise" class="sun">
                        <span><b>↑</b> {{ sunTime(days[0].sunrise) }}</span><span><b>↓</b> {{ sunTime(days[0].sunset) }}</span>
                    </div>
                </div>
                <div class="days">
                    <div v-for="(d, i) in days" :key="d.t" class="day">
                        <div class="day-name">{{ i === 0 ? 'Today' : dayName(d.t, days.length <= 3) }}</div>
                        <WeatherIcon class="day-icon" :code="d.code" />
                        <div class="day-temps"><b>{{ Math.round(d.max) }}°</b><span>{{ Math.round(d.min) }}°</span></div>
                        <div class="range"><i :style="{ left: `${((d.min - span.lo) / span.range) * 100}%`, right: `${100 - ((d.max - span.lo) / span.range) * 100}%` }" /></div>
                        <div class="rain"><svg viewBox="0 0 12 16" aria-hidden="true"><path d="M6,1 C6,1 1,7.5 1,10.5 a5,5 0 0 0 10,0 C11,7.5 6,1 6,1 Z" fill="currentColor" /></svg> {{ Math.round(d.rain ?? 0) }}%</div>
                    </div>
                </div>
                <div v-if="side" class="side">
                    <figure v-if="v.cam && !camBroken" class="cam">
                        <img :src="camSrc" :alt="v.cam.name ?? 'Live camera'" referrerpolicy="no-referrer" @error="camBroken = true" />
                        <figcaption><i />Live<span v-if="v.cam.name"> · {{ v.cam.name }}</span></figcaption>
                    </figure>
                    <div v-if="v.pin" class="mini"><WorldMap :points="pinPoints" :center="[Number(v.pin[0]), Number(v.pin[1])]" :span="34" cover height="100%" /></div>
                </div>
            </div>
        </div>

        <!-- the planet's slow trends: each number with where it has been heading -->
        <div v-else-if="type === 'vitals'" class="card board">
            <div class="eyebrow">Planet vitals</div>
            <div class="vitals">
                <div v-for="t in vitals" :key="t.key" class="vital" :class="{ warn: t.warn }">
                    <div class="v-label">{{ t.label }}</div>
                    <div class="v-value">{{ t.value }}<small>{{ t.unit }}</small></div>
                    <div class="v-note"><span v-if="t.warn" class="v-flag">▲</span>{{ t.note }}</div>
                    <svg v-if="t.spark" viewBox="0 0 100 30" preserveAspectRatio="none" class="v-spark" aria-hidden="true">
                        <path v-if="t.spark.ref" :d="t.spark.ref" class="ref" vector-effect="non-scaling-stroke" />
                        <path :d="t.spark.d" vector-effect="non-scaling-stroke" />
                    </svg>
                </div>
            </div>
        </div>

        <!-- an analyst's finding: the number, how unusual, its usual range, the recent series -->
        <div v-else-if="type === 'finding'" class="card board">
            <div class="eyebrow">{{ v.stream }}<template v-if="v.place"> · {{ v.place }}</template></div>
            <div class="finding">
                <div class="f-head">
                    <div v-if="v.value != null" class="f-value">{{ v.value }}<small v-if="v.unit">{{ v.unit }}</small></div>
                    <div v-else class="f-title">{{ v.title }}</div>
                    <div v-if="v.unusual" class="f-flag">{{ v.unusual }}</div>
                </div>
                <div v-if="finding?.band" class="f-normal">Usual: {{ finding.band[0] }} to {{ finding.band[1] }}{{ v.unit ? ` ${v.unit}` : '' }}</div>
                <svg v-if="finding?.chart" viewBox="0 0 100 30" preserveAspectRatio="none" class="f-chart" aria-hidden="true">
                    <rect v-if="finding.chart.bandY" x="0" :y="finding.chart.bandY[0]" width="100" :height="Math.max(0.4, finding.chart.bandY[1] - finding.chart.bandY[0])" class="f-band" />
                    <path :d="finding.chart.d" class="f-line" vector-effect="non-scaling-stroke" />
                    <circle :cx="finding.chart.last[0]" :cy="finding.chart.last[1]" r="1.2" class="f-dot" />
                </svg>
                <div v-if="v.confidence" class="f-note">{{ CONFIDENCE[v.confidence] ?? v.confidence }}</div>
            </div>
        </div>

        <!-- The Long Way Round: the route so far, the place being spoken about pinned -->
        <div v-else-if="type === 'route'" class="bleed">
            <WorldMap class="map" :points="routePoints" :route="routeDone" :plan="stops" :center="routeFrame.center" :span="routeFrame.span" :mark="routeFrame.mark" cover height="100%" />
            <div class="scrim low" />
            <div class="over">
                <div class="route-meta"><span class="eyebrow">{{ v.leg }}</span><span class="route-n">{{ Math.max(0, atIndex) + 1 }} / {{ stops.length }}</span></div>
            </div>
        </div>

        <!-- a leg's title card (and the card between two shows): its name over the map -->
        <div v-else-if="type === 'leg'" class="bleed">
            <WorldMap class="map dim" :points="stops.length ? routePoints : []" :plan="stops" :center="routeFrame.center" :span="routeFrame.span" cover height="100%" />
            <div class="card center leg-card">
                <div class="eyebrow">{{ v.eyebrow ?? 'The Long Way Round' }}</div>
                <div class="leg-title">{{ v.title ?? v.leg }}</div>
                <div class="rule" />
            </div>
        </div>

        <!-- On the Hour: the clock at the hour, and how many things changed -->
        <div v-else-if="type === 'hour'" class="card">
            <div class="hour">
                <svg viewBox="0 0 100 100" class="clockface" role="img" :aria-label="hourWords">
                    <circle cx="50" cy="50" r="46" class="cf-rim" />
                    <line v-for="k in 12" :key="k" :x1="50 + 38 * Math.sin((k / 12) * 2 * Math.PI)" :y1="50 - 38 * Math.cos((k / 12) * 2 * Math.PI)"
                        :x2="50 + 43 * Math.sin((k / 12) * 2 * Math.PI)" :y2="50 - 43 * Math.cos((k / 12) * 2 * Math.PI)" class="cf-tick" :class="{ major: k % 3 === 0 }" />
                    <line x1="50" y1="50" :x2="hourHand[0]" :y2="hourHand[1]" class="cf-hour" />
                    <line x1="50" y1="50" x2="50" y2="14" class="cf-min" />
                    <circle cx="50" cy="50" r="3" class="cf-dot" />
                </svg>
                <div class="hour-text">
                    <div class="eyebrow">On the Hour</div>
                    <div class="hour-words">{{ hourWords }}</div>
                    <div class="hour-count"><b>{{ v.count }}</b> {{ Number(v.count) === 1 ? 'thing' : 'things' }} changed</div>
                </div>
            </div>
        </div>

        <!-- On the Hour: one change, numbered, with its picture -->
        <div v-else-if="type === 'hour-item'" class="card board">
            <div class="item-head"><span class="count"><b>{{ v.n }}</b> of {{ v.of }}</span><span class="eyebrow">{{ KIND[v.kind] ?? v.kind }}</span></div>
            <div class="hour-item" :class="{ bare: !hasPhoto && !figure && !itemPin }">
                <div class="hi-title">{{ v.title }}</div>
                <div v-if="hasPhoto" class="hi-pic"><BroadcastPhoto :image="v.image" @failed="broken = true" /></div>
                <div v-else-if="figure" class="hi-pic quote" :class="figure.dir">
                    <div class="q-name">{{ figure.name }}</div>
                    <div class="q-price">{{ figure.value }}<small v-if="figure.unit"> {{ figure.unit }}</small></div>
                    <div class="q-change"><span class="q-arrow">{{ arrow(figure.change) }}</span> {{ pct(figure.change) }}</div>
                </div>
                <div v-else-if="itemPin" class="hi-pic mini">
                    <WorldMap :points="[{ lat: itemPin.lat, lon: itemPin.lon, label: itemPin.name, lit: true, color: '#f0b429' }]" :center="[itemPin.lat, itemPin.lon]" :span="40" cover height="100%" />
                </div>
            </div>
        </div>

        <!-- close -->
        <div v-else class="card center">
            <div class="ident">
                <div class="wordmark small">{{ brandMark[0] }}<span>{{ brandMark[1] }}</span></div>
                <div class="ident-title big">Thank you for watching</div>
                <div class="rule" />
                <div class="ident-sub"><EditionGlyph :edition="next.name" /> The {{ next.name }} edition is at {{ clock(new Date(next.at), tz) }}</div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.pic { --u: var(--su, 0.565vh); --pad: calc(var(--u) * 7); position: absolute; inset: 0; color: var(--color-ink); line-height: 1.2; }
.card { position: absolute; inset: 0; display: flex; flex-direction: column; justify-content: center; gap: calc(var(--u) * 4.5);
    padding: var(--pad) calc(var(--pad) + var(--safe-r, 0px)) var(--pad) var(--pad); }
.card.center { align-items: center; text-align: center; }
.card.board { justify-content: flex-start; gap: calc(var(--u) * 4); }
.card.board > :last-child { flex: 1 1 0; min-height: 0; }
.bleed { position: absolute; inset: 0; }
.eyebrow { font-size: calc(var(--u) * 4.2); font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--accent, var(--color-series-1)); }

/* the ident (opening, segment card, close) */
.ident { display: flex; flex-direction: column; align-items: center; gap: calc(var(--u) * 2.6); }
.mark { font-size: calc(var(--u) * 13); color: var(--accent, var(--color-series-1)); line-height: 1; }
.wordmark { font-size: calc(var(--u) * 17); font-weight: 600; letter-spacing: -0.03em; line-height: 1; }
.wordmark span { color: var(--color-series-1); }
.wordmark.small { font-size: calc(var(--u) * 8); color: var(--color-ink-2); }
.rule { width: calc(var(--u) * 16); height: calc(var(--u) * 0.9); border-radius: 99px; background: var(--accent, var(--color-series-1)); }
.ident-title { font-size: calc(var(--u) * 8.4); font-weight: 500; color: var(--color-ink); }
.ident-title.big { font-size: calc(var(--u) * 12.5); font-weight: 600; letter-spacing: -0.02em; }
.ident-sub { font-size: calc(var(--u) * 5.6); color: var(--color-ink-2); }

/* the opening's "prepared" row: a calendar leaf, the clock, coffee or a lamp */
.prep { display: flex; align-items: center; gap: calc(var(--u) * 3.4); margin-top: calc(var(--u) * 1.5); animation: prep-in 0.9s var(--ease, ease) 0.3s both; }
@keyframes prep-in { from { opacity: 0; transform: translateY(calc(var(--u) * 2)); } to { opacity: 1; transform: none; } }
.prep-leaf { width: calc(var(--u) * 13); }
.prep-leaf .leaf-m { font-size: calc(var(--u) * 2.8); }
.prep-leaf .leaf-d { font-size: calc(var(--u) * 7); padding-bottom: 0; }
.leaf-w { display: block; padding-bottom: calc(var(--u) * 0.8); font-size: calc(var(--u) * 2.6); font-weight: 600; color: #4a4f5c; }
.prep-clock, .prep-cup { flex: none; width: calc(var(--u) * 14); height: calc(var(--u) * 14); }
.prep-cup .cup { fill: #f5f3ee; }
.prep-cup .handle { fill: none; stroke: #f5f3ee; stroke-width: 5; }
.prep-cup .saucer { fill: rgba(245, 243, 238, 0.7); }
.prep-cup .steam { fill: none; stroke: rgba(255, 255, 255, 0.55); stroke-width: 3; stroke-linecap: round; animation: steam 2.4s ease-in-out infinite; }
@keyframes steam { 0%, 100% { opacity: 0.25; transform: translateY(2px); } 50% { opacity: 0.8; transform: translateY(-2px); } }
.prep-cup .glow { fill: rgba(255, 200, 87, 0.22); }
.prep-cup .shade { fill: #ffc857; }
.prep-cup .stem { stroke: #d8d4c8; stroke-width: 4; }
.prep-cup .base { fill: #d8d4c8; }
.prep-text { max-width: calc(var(--u) * 60); text-align: left; font-size: calc(var(--u) * 4.6); font-weight: 600; color: var(--color-ink-2); line-height: 1.2; }
/* the running order, drawn as a list (the read view) */
.list.rundown li.past { opacity: 0.4; }
.list.rundown li.now .item-title { color: var(--accent, var(--color-series-1)); font-weight: 700; }
.list.rundown .item-mark { margin-left: 0.6em; padding: 0.05em 0.45em; border-radius: 0.3em; background: #e8a33d33; color: #e8a33d; font-size: 0.7em; text-transform: uppercase; letter-spacing: 0.06em; vertical-align: middle; }
.vitals.tiles { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.vitals.tiles .vital { padding-right: calc(var(--u) * 4); }

/* calendar */
.cal { display: flex; flex-direction: column; justify-content: center; gap: calc(var(--u) * 6); }
.cal-row { display: flex; align-items: center; gap: calc(var(--u) * 5); min-width: 0; }
.leaf { flex: none; width: calc(var(--u) * 19); border-radius: calc(var(--u) * 2.2); overflow: hidden; background: #f5f3ee; color: #14161c; text-align: center;
    box-shadow: 0 calc(var(--u) * 1) calc(var(--u) * 3) rgba(0, 0, 0, 0.4); }
.leaf-m { display: block; padding: calc(var(--u) * 0.7) 0; background: var(--accent, var(--color-series-1)); font-size: calc(var(--u) * 3.6); font-weight: 700; letter-spacing: 0.16em; text-transform: uppercase; }
.leaf-d { display: block; padding: calc(var(--u) * 0.6) 0 calc(var(--u) * 1.4); font-size: calc(var(--u) * 10.5); font-weight: 700; line-height: 1; font-variant-numeric: tabular-nums; }
.cal-text { min-width: 0; }
.cal-name { font-size: calc(var(--u) * 9); font-weight: 600; letter-spacing: -0.01em; line-height: 1.1; }
.cal-note { margin-top: calc(var(--u) * 1); font-size: calc(var(--u) * 4.9); color: var(--color-ink-2); }

/* photos and maps: the text sits on a scrim at the bottom */
.plain { position: absolute; inset: 0; background: radial-gradient(ellipse at 30% 20%, #1c2a4a 0%, #0b1020 70%); }
.map { position: absolute; inset: 0; width: 100%; height: 100%; }
.scrim { position: absolute; inset: 35% 0 0 0; background: linear-gradient(to bottom, rgba(4, 6, 14, 0) 0%, rgba(4, 6, 14, 0.78) 62%, rgba(4, 6, 14, 0.94) 100%); }
.scrim.low { inset: 62% 0 0 0; }
.over { position: absolute; left: var(--pad); right: calc(var(--pad) + var(--safe-r, 0px)); bottom: calc(var(--u) * 6); display: flex; flex-direction: column; gap: calc(var(--u) * 2); }
.count { align-self: flex-start; padding: calc(var(--u) * 0.6) calc(var(--u) * 2.2); border-radius: calc(var(--u) * 1.2); background: var(--accent, var(--color-series-1)); color: #0b0d12;
    font-size: calc(var(--u) * 4.4); font-weight: 600; font-variant-numeric: tabular-nums; }
.count b { font-weight: 700; }
.headline { font-size: calc(var(--u) * 9.6); font-weight: 700; letter-spacing: -0.015em; line-height: 1.08; text-wrap: balance; text-shadow: 0 calc(var(--u) * 0.4) calc(var(--u) * 2) rgba(0, 0, 0, 0.6);
    display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; overflow: hidden; }
.where { display: flex; align-items: baseline; flex-wrap: wrap; gap: calc(var(--u) * 1) calc(var(--u) * 3); }
.pin { align-self: center; width: calc(var(--u) * 7); height: calc(var(--u) * 7); color: var(--accent, var(--color-series-1)); flex: none; margin-right: calc(var(--u) * -1); }
.where-main { font-size: calc(var(--u) * 9); font-weight: 700; letter-spacing: -0.01em; }
.where-rest { font-size: calc(var(--u) * 5.2); color: var(--color-ink-2); }
.full .over { bottom: calc(var(--u) * 20); }
.full :deep(.credit) { top: 11vh; right: 3vw; }

/* title card */
.title-card { display: flex; flex-direction: column; gap: calc(var(--u) * 3.5); padding-left: calc(var(--u) * 5); border-left: calc(var(--u) * 1.2) solid var(--accent, var(--color-series-1)); }
.title-big { margin: 0; font-size: calc(var(--u) * 13); font-weight: 700; letter-spacing: -0.02em; line-height: 1.05; text-wrap: balance; }

/* lists */
.list { display: flex; flex-direction: column; justify-content: center; margin: 0; padding: 0; list-style: none; }
.list li { display: flex; align-items: center; gap: calc(var(--u) * 4); min-width: 0; padding: calc(var(--u) * 2.1) 0; border-top: 1px solid rgba(255, 255, 255, 0.1); }
.list li:first-child { border-top: none; padding-top: 0; }
.num { flex: none; width: calc(var(--u) * 6); font-size: calc(var(--u) * 6.4); font-weight: 700; color: var(--accent, var(--color-series-1)); font-variant-numeric: tabular-nums; text-align: center; }
.item { min-width: 0; font-size: calc(var(--u) * 5.8); line-height: 1.22; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; }
.item-title { font-weight: 500; }
.item-source { color: var(--color-ink-3); font-size: 0.86em; white-space: nowrap; }
.item-source::before { content: '· '; }
.list.roomy li { padding: calc(var(--u) * 3.4) 0; }
.list.roomy .item { font-size: calc(var(--u) * 7.4); }
.odds { flex: none; width: calc(var(--u) * 21); display: flex; flex-direction: column; gap: calc(var(--u) * 1); }
.odds b { font-size: calc(var(--u) * 8.6); font-weight: 700; line-height: 1; font-variant-numeric: tabular-nums; }
.odds small { font-size: 0.55em; font-weight: 600; color: var(--color-ink-2); margin-left: 0.08em; }
.odds i { display: block; height: calc(var(--u) * 1.1); border-radius: 99px; background: rgba(255, 255, 255, 0.14); overflow: hidden; }
.odds u { display: block; height: 100%; border-radius: 99px; background: var(--accent, var(--color-series-1)); }

/* markets */
.quotes { display: grid; grid-template-columns: 1.35fr 1fr 1fr 1fr; grid-auto-rows: 1fr; gap: calc(var(--u) * 2.6); }
.quotes.few { grid-template-columns: repeat(auto-fit, minmax(0, 1fr)); }
.quote { min-width: 0; display: flex; flex-direction: column; justify-content: center; gap: calc(var(--u) * 0.8); padding: calc(var(--u) * 3.2) calc(var(--u) * 3.6);
    border-radius: calc(var(--u) * 2.4); background: rgba(255, 255, 255, 0.055); border: 1px solid rgba(255, 255, 255, 0.09); border-left: calc(var(--u) * 0.9) solid var(--color-ink-3); }
.quote.up { border-left-color: var(--color-up, #0ca30c); }
.quote.down { border-left-color: var(--color-down, #e66767); }
.quote.lead { grid-row: span 2; gap: calc(var(--u) * 1.8); background: rgba(255, 255, 255, 0.09); }
.q-name { font-size: calc(var(--u) * 4.2); color: var(--color-ink-2); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.q-price { font-size: calc(var(--u) * 7.4); font-weight: 600; letter-spacing: -0.01em; line-height: 1; font-variant-numeric: tabular-nums; }
.q-change { font-size: calc(var(--u) * 4.8); font-weight: 600; font-variant-numeric: tabular-nums; color: var(--color-ink-2); }
.q-note { font-size: calc(var(--u) * 3.6); color: var(--color-ink-2); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.q-arrow { font-size: 0.78em; }
.up .q-change { color: #3ecf4a; }
.down .q-change { color: var(--color-down, #e66767); }
.lead .q-name { font-size: calc(var(--u) * 5.4); }
.lead .q-price { font-size: calc(var(--u) * 12.5); }
.lead .q-change { font-size: calc(var(--u) * 6.4); }

/* weather */
.wx { display: grid; grid-template-columns: minmax(0, 0.8fr) minmax(0, 1.2fr); align-items: stretch; gap: calc(var(--u) * 6); }
.now { display: flex; flex-direction: column; justify-content: center; gap: calc(var(--u) * 1.6); min-width: 0; }
.now-main { display: flex; align-items: center; gap: calc(var(--u) * 3); }
.now-icon { font-size: calc(var(--u) * 22); }
.now-temp { font-size: calc(var(--u) * 25); font-weight: 700; letter-spacing: -0.04em; line-height: 0.9; font-variant-numeric: tabular-nums; }
.now-label { font-size: calc(var(--u) * 7); font-weight: 600; }
.now-facts { display: flex; flex-wrap: wrap; gap: calc(var(--u) * 0.6) calc(var(--u) * 3.6); font-size: calc(var(--u) * 4.4); color: var(--color-ink-2); }
.sun { display: flex; gap: calc(var(--u) * 4); font-size: calc(var(--u) * 4.4); color: var(--color-ink-2); font-variant-numeric: tabular-nums; }
.sun b { color: #ffc857; }
.days { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); gap: calc(var(--u) * 2.6); }
.day { display: flex; flex-direction: column; align-items: center; gap: calc(var(--u) * 1.8); min-width: 0; padding: calc(var(--u) * 3.6) calc(var(--u) * 2.6);
    border-radius: calc(var(--u) * 2.4); background: rgba(255, 255, 255, 0.055); border: 1px solid rgba(255, 255, 255, 0.09); }
.day-name { font-size: calc(var(--u) * 4.6); font-weight: 600; color: var(--color-ink-2); }
.day-icon { font-size: calc(var(--u) * 14); }
.day-temps { display: flex; align-items: baseline; gap: calc(var(--u) * 2); font-variant-numeric: tabular-nums; }
.day-temps b { font-size: calc(var(--u) * 8.4); font-weight: 700; line-height: 1; }
.day-temps span { font-size: calc(var(--u) * 5.6); color: var(--color-ink-3); }
.range { position: relative; width: 100%; height: calc(var(--u) * 1.2); border-radius: 99px; background: rgba(255, 255, 255, 0.12); }
.range i { position: absolute; top: 0; bottom: 0; border-radius: 99px; background: linear-gradient(to right, #6cb6ff, #ffc857); }
.rain { display: flex; align-items: center; gap: calc(var(--u) * 1.2); font-size: calc(var(--u) * 4.6); font-weight: 600; color: #8cc4ff; font-variant-numeric: tabular-nums; }
.rain svg { width: calc(var(--u) * 3); height: calc(var(--u) * 4); }

/* vitals */
.vitals { display: grid; grid-template-columns: 1fr 1fr; grid-auto-rows: 1fr; gap: calc(var(--u) * 2.8); }
.vital { position: relative; min-width: 0; overflow: hidden; display: flex; flex-direction: column; justify-content: center; gap: calc(var(--u) * 1.2); padding: calc(var(--u) * 3.4) 36% calc(var(--u) * 3.4) calc(var(--u) * 4);
    border-radius: calc(var(--u) * 2.4); background: rgba(255, 255, 255, 0.055); border: 1px solid rgba(255, 255, 255, 0.09); }
.v-label { font-size: calc(var(--u) * 4.2); color: var(--color-ink-2); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.v-value { font-size: calc(var(--u) * 10.5); white-space: nowrap; font-weight: 700; letter-spacing: -0.02em; line-height: 1; font-variant-numeric: tabular-nums; }
.v-value small { margin-left: 0.4em; font-size: 0.46em; font-weight: 500; letter-spacing: 0; color: var(--color-ink-2); }
.v-note { font-size: calc(var(--u) * 4.6); color: var(--color-ink-2); }
.vital.warn .v-note { color: var(--color-warning, #fab219); font-weight: 600; }
.v-flag { margin-right: 0.4em; font-size: 0.8em; }
.v-spark { position: absolute; right: calc(var(--u) * 4); top: 27%; width: 29%; height: 46%; overflow: visible; }
.v-spark path { fill: none; stroke: var(--accent, var(--color-series-1)); stroke-width: calc(var(--u) * 0.75); stroke-linecap: round; stroke-linejoin: round; }
.v-spark path.ref { stroke: var(--color-ink-3); stroke-width: calc(var(--u) * 0.45); stroke-dasharray: 3 3; }
.finding { display: flex; flex-direction: column; gap: calc(var(--u) * 2.6); min-height: 0; }
.f-head { display: flex; align-items: baseline; gap: calc(var(--u) * 4); flex-wrap: wrap; }
.f-value { font-size: calc(var(--u) * 17); font-weight: 700; line-height: 1; letter-spacing: -0.02em; }
.f-value small { margin-left: calc(var(--u) * 1.5); font-size: calc(var(--u) * 5); font-weight: 500; opacity: 0.7; }
.f-title { font-size: calc(var(--u) * 7); font-weight: 700; line-height: 1.15; }
.f-flag { padding: calc(var(--u) * 0.8) calc(var(--u) * 2.6); border-radius: 99px; background: rgb(250 178 25 / 0.18); color: var(--color-warning, #fab219);
    font-size: calc(var(--u) * 4); font-weight: 700; }
.f-normal { font-size: calc(var(--u) * 4.4); opacity: 0.75; }
.f-chart { flex: 1 1 0; min-height: calc(var(--u) * 20); width: 100%; }
.f-band { fill: rgb(120 160 255 / 0.14); }
.f-line { fill: none; stroke: var(--accent, var(--color-series-1)); stroke-width: 2.5; }
.f-dot { fill: var(--color-warning, #fab219); }
.f-note { font-size: calc(var(--u) * 3.6); opacity: 0.6; }
.wx.with-side { grid-template-columns: minmax(0, 0.8fr) minmax(0, 0.9fr) minmax(0, 0.85fr); gap: calc(var(--u) * 4); }
.list-side { display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(0, 0.85fr); gap: calc(var(--u) * 5); min-height: 0; }
.side { display: flex; flex-direction: column; gap: calc(var(--u) * 2.4); min-width: 0; min-height: 0; }
.cam { position: relative; margin: 0; flex: none; aspect-ratio: 16 / 9; overflow: hidden; border-radius: calc(var(--u) * 1.6); background: #000; box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.12); }
.cam img { width: 100%; height: 100%; object-fit: cover; display: block; }
.cam figcaption { position: absolute; left: calc(var(--u) * 1.6); bottom: calc(var(--u) * 1.4); right: calc(var(--u) * 1.6); display: flex; align-items: center; gap: calc(var(--u) * 1);
    font-size: calc(var(--u) * 2.9); font-weight: 600; color: #fff; text-shadow: 0 1px 3px #000; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cam figcaption i { flex: none; width: calc(var(--u) * 1.6); height: calc(var(--u) * 1.6); border-radius: 50%; background: #ef4444; box-shadow: 0 0 calc(var(--u) * 1.4) #ef4444; }
/* the route and the legs */
.map.dim { opacity: 0.45; }
.route-meta { display: flex; align-items: baseline; gap: calc(var(--u) * 3); }
.route-n { font-size: calc(var(--u) * 4.6); color: var(--color-ink-2); font-variant-numeric: tabular-nums; }
.leg-card { background: radial-gradient(ellipse at center, rgba(4, 6, 14, 0.55) 0%, rgba(4, 6, 14, 0) 70%); }
.leg-title { font-size: calc(var(--u) * 15); font-weight: 700; letter-spacing: -0.025em; line-height: 1.02; text-wrap: balance; text-shadow: 0 calc(var(--u) * 0.4) calc(var(--u) * 3) rgba(0, 0, 0, 0.7); }

/* On the Hour */
.hour { display: flex; align-items: center; gap: calc(var(--u) * 8); }
.clockface { flex: none; width: calc(var(--u) * 62); height: calc(var(--u) * 62); }
.cf-rim { fill: rgba(255, 255, 255, 0.06); stroke: rgba(255, 255, 255, 0.35); stroke-width: 1.6; }
.cf-tick { stroke: rgba(255, 255, 255, 0.4); stroke-width: 1.4; stroke-linecap: round; }
.cf-tick.major { stroke: #fff; stroke-width: 2.6; }
.cf-hour { stroke: var(--accent, var(--color-series-1)); stroke-width: 5; stroke-linecap: round; }
.cf-min { stroke: #fff; stroke-width: 2.6; stroke-linecap: round; }
.cf-dot { fill: #fff; }
.hour-text { display: flex; flex-direction: column; gap: calc(var(--u) * 2.4); min-width: 0; }
.hour-words { font-size: calc(var(--u) * 14); font-weight: 700; letter-spacing: -0.025em; line-height: 1; }
.hour-count { font-size: calc(var(--u) * 7); color: var(--color-ink-2); }
.hour-count b { font-size: 1.6em; color: var(--accent, var(--color-series-1)); font-variant-numeric: tabular-nums; margin-right: 0.15em; }
.item-head { display: flex; align-items: center; gap: calc(var(--u) * 3.6); }
.item-head .count { align-self: center; }
.hour-item { display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr); align-items: center; gap: calc(var(--u) * 6); min-height: 0; }
.hour-item.bare { grid-template-columns: minmax(0, 1fr); }
.hi-title { font-size: calc(var(--u) * 8.6); font-weight: 700; letter-spacing: -0.015em; line-height: 1.12; text-wrap: balance;
    display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 4; overflow: hidden; }
.hi-pic { position: relative; align-self: stretch; min-height: calc(var(--u) * 40); overflow: hidden; border-radius: calc(var(--u) * 2.4); }
.hi-pic.quote { align-self: center; min-height: 0; padding: calc(var(--u) * 5); gap: calc(var(--u) * 1.6); }
.hi-pic.quote .q-name { font-size: calc(var(--u) * 5.4); }
.hi-pic.quote .q-price { font-size: calc(var(--u) * 13); }
.hi-pic.quote .q-price small { font-size: 0.4em; color: var(--color-ink-2); }
.hi-pic.quote .q-change { font-size: calc(var(--u) * 7); }
.mini { flex: 1 1 0; min-height: calc(var(--u) * 16); overflow: hidden; border-radius: calc(var(--u) * 1.6); box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.12); }
</style>
