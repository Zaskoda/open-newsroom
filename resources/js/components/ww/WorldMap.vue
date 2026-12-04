<script setup lang="ts">
/**
 * A small world map that shades countries by a count (e.g. stories), marks places, and lets
 * you pick a country. Shading always comes with numbers/labels (title tooltips, the legend),
 * never colour alone.
 *
 * `focus` (country names) zooms the map to those countries with room around them for context; a country that
 * spans most of the world (Russia) leaves the whole map. `cover` makes the map fill its box edge to edge instead
 * of fitting inside it. Both are for the Broadcast; without them the map is exactly as before.
 * `route` (the places travelled so far, in order) draws a line through them, and `plan` (every place of the trip) a
 * faint dashed one: The Long Way Round's globe (BroadcastVisual `route`).
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { COUNTRIES, X, Y } from '@/lib/geo';

const props = defineProps<{
    counts?: Record<string, number>; selected?: string | null;
    points?: { lat: number; lon: number; label: string; here?: boolean; id?: number; color?: string; lit?: boolean }[]; height?: string; interactive?: boolean;
    focus?: string[]; cover?: boolean;
    /** zoom to a point ([lat, lon]) with `span` degrees of longitude around it (a place report's pin) */
    center?: [number, number]; span?: number;
    route?: { lat: number; lon: number }[]; plan?: { lat: number; lon: number }[];
    /** how big the points and their names are drawn (1 = as always); a wide view of the route needs them larger */
    mark?: number;
}>();
const m = computed(() => props.mark ?? 1);
const polyline = (pts: { lat: number; lon: number }[]) => pts.map((p) => `${X(p.lon).toFixed(2)},${Y(p.lat).toFixed(2)}`).join(' ');
const emit = defineEmits<{ select: [name: string | null]; point: [id: number] }>();
const max = computed(() => Math.max(1, ...Object.values(props.counts ?? {})));
const fill = (name: string) => {
    const n = props.counts?.[name] ?? 0;
    if (props.selected === name) return '#3987e5';
    if (!n) return '#2a3340';
    return `rgba(57,135,229,${(0.25 + 0.6 * Math.sqrt(n / max.value)).toFixed(2)})`;
};
// crop the poles a little: 80°N to 58°S
const WORLD = { x: 0, y: Y(80), w: 360, h: Y(-58) - Y(80) };
const VIEW = `${WORLD.x} ${WORLD.y} ${WORLD.w} ${WORLD.h}`;

const svg = ref<SVGSVGElement | null>(null);
const view = ref(VIEW);
const zoomed = computed(() => view.value !== VIEW);
/** Zoom to the focus countries: their outline's box, three times over (and never tighter than 64° of longitude). */
function frame() {
    const el = svg.value;
    view.value = VIEW;
    if (el && props.center) {
        const ratio = el.clientWidth && el.clientHeight ? el.clientWidth / el.clientHeight : 4 / 3;
        const w = props.span ?? 40, h = w / ratio;
        view.value = `${(X(props.center[1]) - w / 2).toFixed(1)} ${(Y(props.center[0]) - h / 2).toFixed(1)} ${w.toFixed(1)} ${h.toFixed(1)}`;
        return;
    }
    if (!el || !props.focus?.length) return;
    let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
    el.querySelectorAll<SVGPathElement>('path[data-name]').forEach((p) => {
        if (!props.focus!.includes(p.dataset.name ?? '')) return;
        const b = p.getBBox();
        x0 = Math.min(x0, b.x); y0 = Math.min(y0, b.y); x1 = Math.max(x1, b.x + b.width); y1 = Math.max(y1, b.y + b.height);
    });
    if (!Number.isFinite(x0)) return;
    const ratio = el.clientWidth && el.clientHeight ? el.clientWidth / el.clientHeight : WORLD.w / WORLD.h;
    let w = Math.max((x1 - x0) * 3, 64);
    let h = Math.max((y1 - y0) * 3, 64 / ratio);
    if (w / h < ratio) w = h * ratio; else h = w / ratio;
    if (w > WORLD.w * 0.8 || h > WORLD.h * 1.05) return;
    const x = Math.min(Math.max((x0 + x1) / 2 - w / 2, WORLD.x), WORLD.x + WORLD.w - w);
    const y = h >= WORLD.h ? WORLD.y + (WORLD.h - h) / 2 : Math.min(Math.max((y0 + y1) / 2 - h / 2, WORLD.y), WORLD.y + WORLD.h - h);
    view.value = `${x.toFixed(1)} ${y.toFixed(1)} ${w.toFixed(1)} ${h.toFixed(1)}`;
}
let ro: ResizeObserver | null = null;
onMounted(() => {
    if (!props.focus && !props.center) return;
    frame();
    ro = new ResizeObserver(frame);
    if (svg.value) ro.observe(svg.value);
});
onBeforeUnmount(() => ro?.disconnect());
watch(() => [props.focus?.join('|'), props.center?.join(',')].join(';'), () => nextTick(frame));
</script>

<template>
    <svg ref="svg" :viewBox="view" :style="{ height: height ?? 'auto' }" class="block w-full" :preserveAspectRatio="cover ? 'xMidYMid slice' : 'xMidYMid meet'" role="img" aria-label="World map">
        <rect x="-360" :y="Y(80) - 200" width="1080" :height="Y(-58) - Y(80) + 400" fill="#141a22" />
        <path v-for="c in COUNTRIES" :key="c.name" :d="c.d" :data-name="c.name" :fill="fill(c.name)" stroke="#0d1117" :stroke-width="zoomed ? 1 : 0.25"
            :vector-effect="zoomed ? 'non-scaling-stroke' : undefined"
            :class="interactive && counts?.[c.name] ? 'cursor-pointer hover:opacity-80' : ''"
            @click="interactive && counts?.[c.name] && emit('select', selected === c.name ? null : c.name)">
            <title>{{ c.name }}{{ counts?.[c.name] ? ` · ${counts[c.name]}` : '' }}</title>
        </path>
        <polyline v-if="plan && plan.length > 1" :points="polyline(plan)" fill="none" stroke="#e8edf5" stroke-opacity="0.35" stroke-width="1" stroke-dasharray="3 3"
            vector-effect="non-scaling-stroke" stroke-linejoin="round" />
        <polyline v-if="route && route.length > 1" :points="polyline(route)" fill="none" stroke="#f0b429" stroke-width="3" vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" />
        <!-- places: dim ones first, highlighted (lit) ones on top with their names -->
        <g v-for="p in [...(points ?? [])].sort((a, b) => Number(!!a.lit) - Number(!!b.lit))" :key="p.label" :class="p.id ? 'cursor-pointer' : ''" @click="p.id && emit('point', p.id)">
            <circle :cx="X(p.lon)" :cy="Y(p.lat)" :r="(p.lit ? 2.4 : p.here ? 1.8 : 1.3) * m" :fill="p.color ?? (p.here ? '#f0b429' : '#e8edf5')"
                :opacity="points?.some((x) => x.lit) && !p.lit ? 0.35 : 1" stroke="#0d1117" :stroke-width="0.4 * m"><title>{{ p.label }}</title></circle>
            <text v-if="p.lit" :x="X(p.lon) + 3 * m" :y="Y(p.lat) + 1.2 * m" :font-size="4 * m" fill="#e8edf5" stroke="#0d1117" :stroke-width="0.8 * m" paint-order="stroke">{{ p.label }}</text>
        </g>
    </svg>
</template>
