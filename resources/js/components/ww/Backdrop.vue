<script setup lang="ts">
/**
 * What is behind whoever is speaking, put together from layers (lib/backdrops.ts has the library and the rules):
 *
 *   the sky      the edition's light: sunrise, a high sun, moon and stars; clouded over by the weather
 *   the land     the season's hills and trees, for places that have them (and through the studio's window)
 *   the weather  rain, snow, fog, wind, a storm: outdoors all around, indoors only beyond the window
 *   the place    its drawing in daylight; then the hour's shade over it; then what glows at night
 *   decorations  in the place's slots, by the calendar
 *
 * Places change with a slow cross-fade. `calm` (heavy news) stops what drifts through the air and takes down
 * anything that is not `quiet`. Pure SVG and CSS; nothing animates with reduced motion.
 */
import { computed, type Component } from 'vue';
import BackdropDecor from '@/components/ww/backdrops/BackdropDecor.vue';
import PlaceCoast from '@/components/ww/backdrops/PlaceCoast.vue';
import PlaceObservatory from '@/components/ww/backdrops/PlaceObservatory.vue';
import PlacePlaza from '@/components/ww/backdrops/PlacePlaza.vue';
import PlaceSteps from '@/components/ww/backdrops/PlaceSteps.vue';
import PlaceTrading from '@/components/ww/backdrops/PlaceTrading.vue';
import PlaceWorldDesk from '@/components/ww/backdrops/PlaceWorldDesk.vue';
import PlaceFarm from '@/components/ww/backdrops/PlaceFarm.vue';
import PlaceHarbour from '@/components/ww/backdrops/PlaceHarbour.vue';
import PlaceLab from '@/components/ww/backdrops/PlaceLab.vue';
import PlaceStreet from '@/components/ww/backdrops/PlaceStreet.vue';
import PlaceStudio from '@/components/ww/backdrops/PlaceStudio.vue';
import PlaceTech from '@/components/ww/backdrops/PlaceTech.vue';
import { PLACES, type Decoration, type Weather } from '@/lib/backdrops';

const props = withDefaults(defineProps<{ place?: string; edition?: string; season?: string; weather?: Weather; decorations?: Decoration[]; calm?: boolean }>(),
    { place: 'studio', edition: 'evening', season: 'autumn', weather: 'clear', decorations: () => [], calm: false });

/** A new place is one line here, one in PLACES and one drawing. */
const ART: Record<string, Component> = { studio: PlaceStudio, lab: PlaceLab, tech: PlaceTech, worlddesk: PlaceWorldDesk, trading: PlaceTrading, steps: PlaceSteps, street: PlaceStreet,
    plaza: PlacePlaza, farm: PlaceFarm, harbour: PlaceHarbour, coast: PlaceCoast, observatory: PlaceObservatory };
const spot = computed(() => PLACES[props.place] ?? PLACES.studio);
const art = computed(() => ART[spot.value.key] ?? PlaceStudio);
const indoor = computed(() => spot.value.setting === 'indoor');
const overcast = computed(() => ['rain', 'storm', 'snow', 'fog'].includes(props.weather));

type Rgb = [number, number, number];
const rgb = (hex: string): Rgb => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16)) as Rgb;
const mix = (a: string, b: string, t: number) => {
    const [x, y] = [rgb(a), rgb(b)];
    return `rgb(${x.map((n, i) => Math.round(n + (y[i] - n) * t)).join(' ')})`;
};

// the hour: the sky, and the shade it lays over a place drawn in daylight (outdoors; indoors the lamps are on)
const SKY: Record<string, { stops: [number, string][]; shade: string; depth: number; haze: string; out: string | null; room: string | null; grey: string }> = {
    morning: { stops: [[0, '#171d48'], [0.38, '#4b3f84'], [0.66, '#b9617a'], [0.86, '#f0986a'], [1, '#ffd08e']], shade: '#3b2a5c', depth: 0.5, haze: '#ffc48a', out: '#d9c2cf', room: '#e6d5d8', grey: '#7c8194' },
    midday: { stops: [[0, '#0d4796'], [0.5, '#2478cc'], [1, '#8cc8f0']], shade: '#2a66a8', depth: 0.1, haze: '#cfe8fa', out: null, room: null, grey: '#8b97a8' },
    evening: { stops: [[0, '#04061a'], [0.55, '#0c1240'], [1, '#2a2568']], shade: '#070a22', depth: 0.8, haze: '#4a3f9a', out: '#4c569a', room: '#a3a9cf', grey: '#1b2136' },
};
const LAND: Record<string, { hills: [string, string, string]; trees: string[]; trunk: string; row: string }> = {
    winter: { hills: ['#b7c7dc', '#93a9c4', '#dfe8f2'], trees: ['#2f5560', '#3a6470', '#2a4c58'], trunk: '#4a3b34', row: '#b9c8da' },
    spring: { hills: ['#8cc39a', '#5fa873', '#8ed07d'], trees: ['#f6b5d0', '#f9c9dc', '#7fc46f'], trunk: '#6b4a3a', row: '#5fa873' },
    summer: { hills: ['#6aa98a', '#3f8c60', '#72b257'], trees: ['#2c7a49', '#35894f', '#27693f'], trunk: '#5a4030', row: '#3f8c60' },
    autumn: { hills: ['#c29a6c', '#a86a3e', '#cc9448'], trees: ['#dd6a2c', '#eaa53c', '#b8452b'], trunk: '#5a3a2a', row: '#a86a3e' },
};
const sky = computed(() => SKY[props.edition] ?? SKY.evening);
const land = computed(() => LAND[props.season] ?? LAND.autumn);
// seen through a window the land is lit here (the room's shade is light); outdoors the hour's shade does it
const lit = (hex: string, extra = 0) => (indoor.value ? mix(hex, sky.value.shade, Math.min(0.94, sky.value.depth + extra)) : extra > 0.1 ? mix(hex, '#9db4d0', 0.3) : hex);
const hills = computed(() => [lit(land.value.hills[0], 0.2), lit(land.value.hills[1], 0.05), lit(land.value.hills[2], -0.05)]);
const shade = computed(() => {
    const hour = indoor.value ? sky.value.room : sky.value.out;
    const wet = overcast.value && !indoor.value ? (props.weather === 'storm' ? '#8d95a6' : '#b9c0cc') : null;
    return [hour, wet].filter((c): c is string => !!c);
});
// the sun is out: by day, and not under rain, snow, fog or a storm (some places bring things out for it)
const sunny = computed(() => props.edition !== 'evening' && !overcast.value);
const night = computed(() => props.edition === 'evening' || (props.weather === 'storm' && !indoor.value));

const TREES: [number, number, number][] = [[118, 577, 1], [176, 566, 1.25], [246, 557, 0.95], [318, 553, 1.15], [905, 556, 0.9], [972, 551, 1.2], [1046, 548, 1], [1378, 571, 1.1], [1452, 576, 0.9], [1528, 571, 1.2]];
const pine = computed(() => props.season === 'winter');
const seq = (n: number, seed: number) => Array.from({ length: n }, (_, i) => { const x = Math.sin((i + 1) * 127.1 + seed * 311.7) * 43758.5453; return x - Math.floor(x); });
const stars = computed(() => { const [a, b, c] = [seq(46, 1), seq(46, 2), seq(46, 3)]; return a.map((x, i) => ({ x: x * 1600, y: b[i] * 430, r: 0.8 + c[i] * 1.5, d: (c[i] * 6).toFixed(1) })); });
const CLOUDS: [number, number, number, number][] = [[560, 150, 1, 0.5], [930, 236, 0.76, 0.38], [1420, 300, 0.88, 0.42], [60, 330, 0.7, 0.34]];
const MORE: [number, number, number, number][] = [[250, 210, 1.5, 0.7], [760, 300, 1.7, 0.62], [1180, 170, 1.6, 0.7], [1500, 420, 1.3, 0.55], [420, 400, 1.2, 0.5]];

// what is in the air. The season gives petals, leaves and fireflies; snow falls only when the weather says so.
const air = computed(() => {
    if (props.weather === 'rain' || props.weather === 'storm') return 'rain';
    if (props.weather === 'snow') return 'snow';
    if (props.weather === 'fog') return 'fog';
    if (props.weather === 'wind') return 'wind';
    if (props.calm || !spot.value.land) return null;
    if (props.season === 'spring') return 'petal';
    if (props.season === 'autumn') return 'leaf';
    return props.season === 'summer' && props.edition === 'evening' ? 'firefly' : null;
});
const motes = computed(() => {
    const n = air.value === 'rain' ? 44 : air.value === 'snow' ? 34 : air.value === 'fog' ? 4 : air.value === 'wind' ? 12 : 18;
    const [a, b, c] = [seq(n, 7), seq(n, 8), seq(n, 9)];
    return a.map((x, i) => ({ left: `${(x * 110 - 4).toFixed(1)}%`, top: `${(8 + b[i] * 56).toFixed(1)}%`, k: 0.6 + c[i] * 0.8,
        delay: `${(-b[i] * 30).toFixed(2)}s`, dur: `${(air.value === 'rain' ? 0.7 + c[i] * 0.4 : air.value === 'wind' ? 2 + c[i] * 2 : air.value === 'fog' ? 50 + c[i] * 40 : 20 + c[i] * 16).toFixed(2)}s` }));
});
// indoors the air is only beyond the window (the art is 1600×900, cut to cover the screen)
const airClip = computed(() => {
    const w = spot.value.window;
    if (!indoor.value) return undefined;
    if (!w) return 'inset(50%)';
    return `inset(${(w[1] / 9).toFixed(1)}% ${(100 - w[2] / 16).toFixed(1)}% ${(100 - w[3] / 9).toFixed(1)}% ${(w[0] / 16).toFixed(1)}%)`;
});
const hasView = computed(() => !indoor.value || !!spot.value.window);
// signals are drawn last, so the umbrella is never hidden behind the tree
const shown = computed(() => props.decorations.filter((d) => spot.value.slots[d.slot] && (d.quiet || !props.calm)).sort((a, b) => Number(a.kind === 'signal') - Number(b.kind === 'signal')));
</script>

<template>
    <div class="set" :class="[`ed-${edition}`, `wx-${weather}`]" aria-hidden="true">
        <transition name="place">
            <div :key="spot.key" class="layer">
                <!-- the sky, the land and the weather: outdoors, or what the window shows -->
                <svg v-if="hasView" viewBox="0 0 1600 900" preserveAspectRatio="xMidYMid slice" class="scene">
                    <defs>
                        <linearGradient :id="`bd-sky-${edition}`" x1="0" y1="0" x2="0" y2="1"><stop v-for="[at, c] in sky.stops" :key="at" :offset="at" :stop-color="c" /></linearGradient>
                        <radialGradient :id="`bd-glow-${edition}`"><stop offset="0" :stop-color="sky.haze" stop-opacity="0.75" /><stop offset="1" :stop-color="sky.haze" stop-opacity="0" /></radialGradient>
                        <linearGradient :id="`bd-haze-${edition}`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" :stop-color="sky.haze" stop-opacity="0" /><stop offset="1" :stop-color="sky.haze" stop-opacity="0.34" /></linearGradient>
                        <mask :id="`bd-moon-${edition}`"><rect x="1200" y="60" width="200" height="200" fill="#fff" /><circle cx="1316" cy="136" r="40" fill="#000" /></mask>
                    </defs>
                    <rect width="1600" height="640" :fill="`url(#bd-sky-${edition})`" />
                    <template v-if="!overcast">
                        <g v-if="edition !== 'midday'" :opacity="edition === 'evening' ? 1 : 0.35">
                            <circle v-for="(s, i) in stars" :key="i" :cx="s.x" :cy="edition === 'evening' ? s.y : s.y * 0.5" :r="s.r" fill="#fff" class="star" :style="{ animationDelay: `-${s.d}s` }" />
                        </g>
                        <!-- the sun or the moon: where the studio's window shows it, and clear of the reporter outdoors -->
                        <g :transform="indoor ? 'translate(-560 20)' : 'translate(-330 -10)'">
                            <template v-if="edition === 'morning'"><circle cx="1150" cy="590" r="430" :fill="`url(#bd-glow-${edition})`" /><circle cx="1150" cy="590" r="74" fill="#ffe9b8" /></template>
                            <template v-else-if="edition === 'midday'"><circle cx="1310" cy="158" r="330" :fill="`url(#bd-glow-${edition})`" opacity="0.8" /><circle cx="1310" cy="158" r="46" fill="#fff8de" /></template>
                            <template v-else><circle cx="1290" cy="170" r="230" :fill="`url(#bd-glow-${edition})`" opacity="0.55" /><g transform="translate(0 20)"><circle cx="1290" cy="150" r="46" fill="#f4eed8" :mask="`url(#bd-moon-${edition})`" /></g></template>
                        </g>
                    </template>
                    <rect v-else width="1600" height="640" :fill="weather === 'storm' ? mix(sky.grey, '#000000', 0.35) : sky.grey" :opacity="weather === 'fog' ? 0.6 : 0.82" />
                    <g v-if="edition !== 'evening' || weather === 'cloud'" class="clouds" :fill="edition === 'evening' ? '#5a6388' : '#fff'">
                        <path v-for="([x, y, s, o], i) in (weather === 'clear' || weather === 'wind' ? CLOUDS : [...CLOUDS, ...MORE])" :key="i" :transform="`translate(${x} ${y}) scale(${s})`" :opacity="overcast ? o * 0.5 : o"
                            d="M0,0 a17,17 0 0 1 6,-33 a25,25 0 0 1 47,-7 a20,20 0 0 1 11,40 Z" />
                    </g>
                    <rect y="380" width="1600" height="260" :fill="`url(#bd-haze-${edition})`" />
                    <g v-if="spot.land">
                        <path d="M0,560 C200,470 380,520 560,500 C760,476 900,430 1100,480 C1300,530 1450,470 1600,500 L1600,900 L0,900 Z" :fill="hills[0]" />
                        <path d="M0,600 C180,560 330,540 520,570 C700,600 860,560 1040,548 C1240,534 1420,590 1600,560 L1600,900 L0,900 Z" :fill="hills[1]" />
                        <g v-for="([x, y, s], i) in TREES" :key="i" :transform="`translate(${x} ${y}) scale(${s})`">
                            <rect x="-2.5" y="-16" width="5" height="18" :fill="lit(land.trunk)" />
                            <path v-if="pine" d="M0,-66 L18,-12 L-18,-12 Z" :fill="lit(land.trees[i % 3])" />
                            <circle v-else cx="0" cy="-36" r="22" :fill="lit(land.trees[i % 3])" />
                        </g>
                        <path v-if="indoor" d="M0,650 C260,600 520,640 800,630 C1080,620 1340,600 1600,640 L1600,900 L0,900 Z" :fill="hills[2]" />
                    </g>
                </svg>
                <!-- outdoors the place stands under the weather; indoors the weather stays beyond the window -->
                <div v-if="air && hasView && indoor" class="air" :class="air" :style="{ clipPath: airClip }">
                    <i v-for="(m, i) in motes" :key="i" :style="{ left: m.left, top: air === 'firefly' || air === 'wind' || air === 'fog' ? m.top : undefined, animationDelay: m.delay, animationDuration: m.dur, '--k': m.k }" />
                </div>
                <svg viewBox="0 0 1600 900" preserveAspectRatio="xMidYMid slice" class="scene">
                    <defs>
                        <linearGradient id="bd-room" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#000" stop-opacity="0.22" /><stop offset="0.5" stop-color="#000" stop-opacity="0" /><stop offset="1" stop-color="#000" stop-opacity="0.2" /></linearGradient>
                        <radialGradient id="bd-warm"><stop offset="0" stop-color="#ffd9a0" stop-opacity="0.9" /><stop offset="1" stop-color="#ffd9a0" stop-opacity="0" /></radialGradient>
                        <radialGradient id="bd-cool"><stop offset="0" stop-color="#6fbcff" stop-opacity="0.8" /><stop offset="1" stop-color="#6fbcff" stop-opacity="0" /></radialGradient>
                        <linearGradient id="bd-sea" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3a8cc4" /><stop offset="1" stop-color="#1b5a8e" /></linearGradient>
                    </defs>
                    <component :is="art" layer="base" :ground="land.hills[2]" :row="land.row" :sunny="sunny" />
                    <rect v-for="c in shade" :key="c" width="1600" height="900" :fill="c" class="shade" />
                    <component :is="art" v-if="night" layer="lights" />
                    <BackdropDecor v-for="d in shown" :key="d.key" :decoration="d" :at="spot.slots[d.slot]!" :span="spot.window ? spot.window[2] - spot.window[0] : 1240" />
                </svg>
                <!-- outdoors the weather falls in front of the place -->
                <div v-if="air && !indoor" class="air" :class="air">
                    <i v-for="(m, i) in motes" :key="i" :style="{ left: m.left, top: air === 'firefly' || air === 'wind' || air === 'fog' ? m.top : undefined, animationDelay: m.delay, animationDuration: m.dur, '--k': m.k }" />
                </div>
                <div v-if="weather === 'storm' && hasView" class="flash" :style="{ clipPath: airClip }" />
            </div>
        </transition>
        <div class="falloff" />
    </div>
</template>

<style scoped>
.set { position: absolute; inset: 0; overflow: hidden; background: #070a16; }
.layer { position: absolute; inset: 0; }
.scene { position: absolute; inset: 0; width: 100%; height: 100%; }
.shade { mix-blend-mode: multiply; }
.place-enter-active, .place-leave-active { transition: opacity 0.9s ease; }
.place-enter-from, .place-leave-to { opacity: 0; }
.star { animation: twinkle 6s ease-in-out infinite; }
@keyframes twinkle { 0%, 100% { opacity: 0.9; } 50% { opacity: 0.35; } }
.clouds { animation: clouds 180s linear infinite alternate; }
.wx-wind .clouds { animation-duration: 40s; }
@keyframes clouds { from { transform: translateX(-40px); } to { transform: translateX(90px); } }
.falloff { position: absolute; inset: 0; background: radial-gradient(ellipse 120% 90% at 50% 38%, rgba(5, 7, 16, 0) 50%, rgba(5, 7, 16, 0.38) 100%); }

/* what is in the air */
.air { position: absolute; inset: 0; overflow: hidden; }
.air i { position: absolute; top: -6vh; display: block; animation: fall linear infinite; }
.snow i { width: calc(0.9vh * var(--k)); height: calc(0.9vh * var(--k)); border-radius: 50%; background: #fff; opacity: 0.8; animation-name: snow; }
.petal i { width: calc(1.3vh * var(--k)); height: calc(0.8vh * var(--k)); border-radius: 60% 40% 60% 40%; background: #f9c3d8; opacity: 0.75; }
.leaf i { width: calc(1.6vh * var(--k)); height: calc(0.9vh * var(--k)); border-radius: 80% 10% 80% 10%; background: #e58a3a; opacity: 0.8; }
.leaf i:nth-child(3n) { background: #c9502c; }
.leaf i:nth-child(3n + 1) { background: #eab04a; }
.rain i { width: 0.22vh; height: calc(5vh * var(--k)); border-radius: 99px; background: linear-gradient(to bottom, rgba(205, 225, 255, 0), rgba(205, 225, 255, 0.7)); animation-name: rain; }
.wind i { width: calc(11vw * var(--k)); height: 0.22vh; border-radius: 99px; background: linear-gradient(to right, rgba(255, 255, 255, 0), rgba(255, 255, 255, 0.45), rgba(255, 255, 255, 0)); animation-name: gust; }
.fog i { left: -20% !important; width: 140%; height: 20vh; background: radial-gradient(closest-side, rgba(235, 240, 246, 0.5), rgba(235, 240, 246, 0)); animation-name: fog; animation-direction: alternate; animation-timing-function: ease-in-out; }
.firefly i { width: 0.7vh; height: 0.7vh; border-radius: 50%; background: #fff3a6; box-shadow: 0 0 1.2vh 0.3vh rgba(255, 236, 140, 0.7); animation-name: glow; animation-timing-function: ease-in-out; }
@keyframes fall { from { transform: translate3d(0, 0, 0) rotate(0deg); } to { transform: translate3d(-9vw, 78vh, 0) rotate(300deg); } }
@keyframes snow { from { transform: translate3d(0, 0, 0); } to { transform: translate3d(-4vw, 82vh, 0); } }
@keyframes rain { from { transform: translate3d(0, 0, 0) rotate(12deg); } to { transform: translate3d(-14vh, 84vh, 0) rotate(12deg); } }
@keyframes gust { from { transform: translate3d(-30vw, 0, 0); } to { transform: translate3d(120vw, 2vh, 0); } }
@keyframes fog { from { transform: translate3d(-6vw, 0, 0); } to { transform: translate3d(6vw, 0, 0); } }
@keyframes glow { 0%, 100% { opacity: 0; transform: translate3d(0, 0, 0); } 30% { opacity: 0.9; } 50% { opacity: 0.2; transform: translate3d(2vw, -3vh, 0); } 70% { opacity: 0.9; } }
.flash { position: absolute; inset: 0; background: #dfe8ff; opacity: 0; animation: flash 11s linear infinite; }
@keyframes flash { 0%, 61%, 63.2%, 100% { opacity: 0; } 61.6% { opacity: 0.32; } 62.2% { opacity: 0.05; } 62.6% { opacity: 0.22; } }
@media (prefers-reduced-motion: reduce) { .star, .clouds { animation: none; } .air:not(.fog), .flash { display: none; } .fog i { animation: none; } }
</style>
