<script setup lang="ts">
/**
 * UTC first: the world clock (UTC, with the date, day of year and ISO week), your local time
 * at Here in 24-hour and am/pm, and a live day/night map — night and twilight shaded from the
 * sun's real position, a BLUE line at 0° (UTC) and an AMBER line through Here (same colours as
 * the two clocks), the line where it is midnight now, the sun, and your Regulars as dots.
 */
import { feature } from 'topojson-client';
import land from 'world-atlas/land-110m.json';
import { computed, onMounted, ref, watch } from 'vue';
import { useNow } from '@/composables/useNow';
import { relativeShort, relativeTo, soonestChange, utcLabel } from '@/lib/places';
import { dayOfYear, isoWeek, subsolarPoint, sunAltitude } from '@/lib/sun';
import type { Place } from '@/types/ww';

const props = defineProps<{ here: Place | null; places: Place[] }>();
const now = useNow(1000);
const W = 720, H = 360;
const X = (lon: number) => ((lon + 180) / 360) * W;
const Y = (lat: number) => ((90 - lat) / 180) * H;

// land outlines (drawn once): equirectangular, breaking lines that wrap around the edge
const landPath = (() => {
    const geo = feature(land as any, (land as any).objects.land) as any;
    let d = '';
    const ring = (pts: number[][]) => {
        pts.forEach(([lon, lat], i) => {
            const jump = i > 0 && Math.abs(lon - pts[i - 1][0]) > 180;
            d += `${i === 0 || jump ? 'M' : 'L'}${X(lon).toFixed(1)} ${Y(lat).toFixed(1)}`;
        });
        d += 'Z';
    };
    for (const f of geo.features ?? [geo]) {
        const g = f.geometry;
        const polys = g.type === 'Polygon' ? [g.coordinates] : g.coordinates;
        polys.forEach((p: number[][][]) => p.forEach(ring));
    }
    return d;
})();

// night & twilight: a small raster of the sun's altitude, stretched over the map (redrawn every minute)
const canvas = ref<HTMLCanvasElement | null>(null);
const minute = computed(() => Math.floor(now.value.getTime() / 60_000));
const sun = computed(() => (minute.value, subsolarPoint(new Date())));
function paint() {
    const c = canvas.value;
    if (!c) return;
    const cw = 360, ch = 180, ctx = c.getContext('2d')!;
    const img = ctx.createImageData(cw, ch);
    for (let y = 0; y < ch; y++) {
        const lat = 90 - (y + 0.5) * (180 / ch);
        for (let x = 0; x < cw; x++) {
            const alt = sunAltitude(lat, -180 + (x + 0.5) * (360 / cw), sun.value);
            // day 0 → full night 0.62 opacity, with civil/nautical/astronomical twilight in between
            const a = alt > 0 ? 0 : alt > -6 ? 0.22 : alt > -12 ? 0.38 : alt > -18 ? 0.5 : 0.62;
            const i = (y * cw + x) * 4;
            img.data[i] = 4; img.data[i + 1] = 8; img.data[i + 2] = 24; img.data[i + 3] = Math.round(a * 255);
        }
    }
    ctx.putImageData(img, 0, 0);
}
onMounted(paint);
watch(minute, paint);

const midnightLon = computed(() => (((sun.value.lon + 360) % 360) - 180));   // opposite the sun
const herePos = computed(() => (props.here ? { x: X(props.here.lon), y: Y(props.here.lat) } : null));
const regulars = computed(() => props.places.filter((p) => p.layer === 'regular').map((p) => ({ p, x: X(p.lon), y: Y(p.lat),
    day: sunAltitude(p.lat, p.lon, sun.value) > 0 })));
// your Regulars in time-zone columns, west to east (by their current UTC offset), names in order within each
const zones = computed(() => {
    const m = new Map<number, typeof regulars.value>();
    for (const r of [...regulars.value].sort((a, b) => a.p.clock.offset - b.p.clock.offset || a.p.name.localeCompare(b.p.name))) {
        m.set(r.p.clock.offset, [...(m.get(r.p.clock.offset) ?? []), r]);
    }
    return [...m.entries()].map(([offset, places]) => ({ offset, places }));
});

// clocks
const tz = computed(() => props.here?.timezone ?? 'UTC');
const fmt = (o: Intl.DateTimeFormatOptions, zone: string) => new Intl.DateTimeFormat('en-GB', { timeZone: zone, ...o }).format(now.value);
const utc24 = computed(() => fmt({ hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' }, 'UTC'));
const utcDate = computed(() => new Intl.DateTimeFormat('en-US', { timeZone: 'UTC', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(now.value));
const local24 = computed(() => fmt({ hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' }, tz.value));
const local12 = computed(() => new Intl.DateTimeFormat('en-US', { timeZone: tz.value, hour: 'numeric', minute: '2-digit', hour12: true }).format(now.value));
const localDate = computed(() => new Intl.DateTimeFormat('en-US', { timeZone: tz.value, weekday: 'long', day: 'numeric', month: 'long' }).format(now.value));
const sameDate = computed(() => fmt({ year: 'numeric', month: '2-digit', day: '2-digit' }, 'UTC') === fmt({ year: 'numeric', month: '2-digit', day: '2-digit' }, tz.value));
const offset = computed(() => {
    const m = props.here?.clock.offset ?? 0;
    return `UTC${m >= 0 ? '+' : '−'}${Math.abs(m) / 60}`;
});
const doy = computed(() => dayOfYear(now.value));
// today's sunrise and sunset at Here (from its forecast) and the next daylight-saving change among Here + Regulars
const sunTimes = computed(() => {
    const t = props.here?.weather?.today;
    if (!t) return null;
    const f = (s: number) => new Intl.DateTimeFormat('en-GB', { timeZone: tz.value, hour: '2-digit', minute: '2-digit' }).format(new Date(s * 1000));
    const m = Math.round((t.sunset - t.sunrise) / 60);
    return { rise: f(t.sunrise), set: f(t.sunset), length: `${Math.floor(m / 60)} h ${m % 60} min` };
});
const nextChange = computed(() => {
    const c = soonestChange(props.places);
    if (!c) return '';
    const names = c.names.length > 3 ? `${c.names.slice(0, 3).join(', ')} +${c.names.length - 3}` : c.names.join(', ');
    return `${new Date(c.at).toLocaleDateString('en-US', { month: 'short', day: 'numeric' })}: clocks change in ${names}`;
});
const week = computed(() => isoWeek(now.value));
const yearLeft = computed(() => {
    const y = now.value.getUTCFullYear();
    return (y % 4 === 0 && y % 100 !== 0) || y % 400 === 0 ? 366 - doy.value : 365 - doy.value;
});
const hereDaylight = computed(() => (props.here ? sunAltitude(props.here.lat, props.here.lon, sun.value) : null));
// the date line: zones run from UTC−12 to UTC+14; a zone is on tomorrow's date once its offset > 24 − UTC hour
const dateEdges = computed(() => {
    const h = now.value.getUTCHours() + now.value.getUTCMinutes() / 60;
    const ahead = Math.max(0, Math.min(1, (h + 14 - 24) / 26)), behind = Math.max(0, Math.min(1, (12 - h) / 26));
    const day = (n: number) => new Intl.DateTimeFormat('en-US', { timeZone: 'UTC', weekday: 'long' }).format(new Date(now.value.getTime() + n * 86_400_000));
    return ahead > 0 ? `${day(1)} has begun in about ${Math.round(ahead * 100)}% of time zones`
        : behind > 0 ? `${day(-1)} is still going in about ${Math.round(behind * 100)}% of time zones` : 'Every time zone shares the same date';
});
</script>

<template>
    <section class="grid gap-5 rounded-xl border border-line bg-panel p-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.25fr)]">
        <div class="flex min-w-0 flex-col gap-3">
            <div class="grid gap-4 sm:grid-cols-2">
                <!-- UTC: the world's clock -->
                <div>
                    <div class="text-xs font-semibold tracking-widest text-series-1 uppercase">UTC · world time</div>
                    <div class="text-5xl font-semibold tabular text-series-1 2xl:text-6xl">{{ utc24 }}</div>
                    <div class="mt-1 text-lg">{{ utcDate }}</div>
                    <div class="text-sm text-ink-3">Day {{ doy }} of the year · week {{ week }} · {{ yearLeft }} days left</div>
                </div>
                <!-- Here -->
                <div v-if="here">
                    <div class="text-xs font-semibold tracking-widest text-warning uppercase">{{ here.name }} · local time</div>
                    <div class="text-5xl font-semibold tabular text-warning 2xl:text-6xl">{{ local24 }}</div>
                    <div class="mt-1 text-lg">{{ local12 }} <span class="text-ink-3">· {{ offset }}</span></div>
                    <div class="text-sm text-ink-3">{{ sameDate ? 'Same date as UTC' : localDate }}
                        <span v-if="hereDaylight !== null"> · {{ hereDaylight > 0 ? `sun ${Math.round(hereDaylight)}° up` : hereDaylight > -6 ? 'twilight' : 'night' }}</span></div>
                </div>
            </div>
            <!-- the sun at Here, the next clock change, the date line -->
            <div class="flex flex-wrap gap-x-5 gap-y-1 border-y border-line py-2 text-sm">
                <span v-if="sunTimes">🌅 {{ sunTimes.rise }} <span class="text-ink-3">sunrise</span></span>
                <span v-if="sunTimes">🌇 {{ sunTimes.set }} <span class="text-ink-3">sunset</span></span>
                <span v-if="sunTimes" class="text-ink-3">{{ sunTimes.length }} of daylight</span>
                <span v-if="nextChange">⏰ {{ nextChange }}</span>
                <span class="text-ink-3">📅 {{ dateEdges }}</span>
            </div>
            <!-- your Regulars in time-zone columns, west to east: each column is one clock -->
            <div class="grid flex-1 content-start gap-x-4 gap-y-3" :style="{ gridTemplateColumns: `repeat(${Math.max(1, zones.length)}, minmax(0, 1fr))` }">
                <div v-for="z in zones" :key="z.offset" class="min-w-0">
                    <div class="border-b border-line pb-1" :class="z.offset === here?.clock.offset ? 'border-warning/60' : ''">
                        <div class="text-xl font-semibold tabular">{{ new Intl.DateTimeFormat('en-GB', { timeZone: z.places[0].p.timezone, hour: '2-digit', minute: '2-digit' }).format(now) }}</div>
                        <div class="text-xs text-ink-3">{{ utcLabel(z.offset) }}<span v-if="here"> · {{ z.offset === here.clock.offset ? 'your time' : relativeShort(z.places[0].p, here) }}</span></div>
                    </div>
                    <div v-for="r in z.places" :key="r.p.id" class="mt-1 flex items-baseline gap-1.5 text-base">
                        <span :title="r.day ? 'day' : 'night'">{{ r.day ? '☀' : '☾' }}</span>
                        <span class="min-w-0 truncate text-ink-2">{{ r.p.name }}</span>
                    </div>
                </div>
            </div>
        </div>
        <!-- day/night map -->
        <div class="min-w-0">
            <div class="relative w-full overflow-hidden rounded-lg" :style="{ aspectRatio: `${W} / ${H}` }">
                <svg :viewBox="`0 0 ${W} ${H}`" class="absolute inset-0 h-full w-full" role="img" aria-label="Day and night on Earth now">
                    <rect :width="W" :height="H" fill="#16324a" />
                    <path :d="landPath" fill="#3f5a45" stroke="#567a5d" stroke-width="0.5" />
                </svg>
                <canvas ref="canvas" width="360" height="180" class="absolute inset-0 h-full w-full" style="image-rendering: auto" />
                <svg :viewBox="`0 0 ${W} ${H}`" class="absolute inset-0 h-full w-full">
                    <line :x1="X(midnightLon)" :x2="X(midnightLon)" y1="0" :y2="H" stroke="#c9c6bf" stroke-width="1" stroke-dasharray="3 4" opacity="0.6" />
                    <text :x="X(midnightLon) + 4" y="14" font-size="11" fill="#c9c6bf" opacity="0.8">midnight</text>
                    <line :x1="X(0)" :x2="X(0)" y1="0" :y2="H" stroke="var(--color-series-1)" stroke-width="2" />
                    <text :x="X(0) + 4" :y="H - 8" font-size="12" font-weight="600" fill="var(--color-series-1)">UTC</text>
                    <template v-if="herePos">
                        <line :x1="herePos.x" :x2="herePos.x" y1="0" :y2="H" stroke="var(--color-warning)" stroke-width="2" />
                        <text :x="herePos.x + 4" y="28" font-size="12" font-weight="600" fill="var(--color-warning)">{{ here!.name }}</text>
                        <circle :cx="herePos.x" :cy="herePos.y" r="5" fill="var(--color-warning)" stroke="#111" stroke-width="1.5" />
                    </template>
                    <circle v-for="r in regulars" :key="r.p.id" :cx="r.x" :cy="r.y" r="3" :fill="r.day ? '#ffe9a8' : '#9fb3d1'" stroke="#111" stroke-width="1">
                        <title>{{ r.p.name }} · {{ new Intl.DateTimeFormat('en-GB', { timeZone: r.p.timezone, hour: '2-digit', minute: '2-digit' }).format(now) }} · {{ relativeTo(r.p, here) || 'Here' }} · {{ r.day ? 'day' : 'night' }}</title>
                    </circle>
                    <circle :cx="X(sun.lon)" :cy="Y(sun.lat)" r="7" fill="#ffd44d" stroke="#fff6c8" stroke-width="2"><title>The sun is overhead here</title></circle>
                </svg>
            </div>
            <div class="mt-1 flex flex-wrap gap-x-4 text-xs text-ink-3">
                <span><span class="text-series-1">━</span> UTC (0°)</span><span><span class="text-warning">━</span> {{ here?.name ?? 'Here' }}</span>
                <span>┆ midnight now</span><span>☀ sun overhead</span><span>● your Regulars (pale = night)</span>
                <span>{{ dateEdges }}</span>
            </div>
        </div>
    </section>
</template>
