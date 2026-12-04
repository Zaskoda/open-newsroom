<script setup lang="ts">
/** A small time series with its normal range as a shaded band: "unusual" is visible without reading numbers. */
import { computed } from 'vue';

const props = withDefaults(defineProps<{ points: [number, number][]; band?: [number, number] | null; width?: number; height?: number; color?: string; unit?: string;
    reference?: [number, number][] | null }>(),   // a second, grey line on the same scale (e.g. the normal for each date)
    { band: null, width: 260, height: 56, color: '#38bdf8', unit: '', reference: null });
const geom = computed(() => {
    const p = props.points;
    if (p.length < 2) return null;
    const vs = [...p.map((x) => x[1]), ...(props.band ?? []), ...(props.reference ?? []).map((x) => x[1])];
    const lo = Math.min(...vs), hi = Math.max(...vs), span = hi - lo || 1;
    const t0 = p[0][0], t1 = p[p.length - 1][0], ts = t1 - t0 || 1;
    const X = (t: number) => ((t - t0) / ts) * (props.width - 4) + 2;
    const Y = (v: number) => props.height - 4 - ((v - lo) / span) * (props.height - 8);
    return { line: p.map((x, i) => `${i ? 'L' : 'M'}${X(x[0]).toFixed(1)},${Y(x[1]).toFixed(1)}`).join(''),
        ref: props.reference?.length ? props.reference.map((x, i) => `${i ? 'L' : 'M'}${X(x[0]).toFixed(1)},${Y(x[1]).toFixed(1)}`).join('') : null,
        band: props.band ? { y: Y(props.band[1]), h: Math.max(1, Y(props.band[0]) - Y(props.band[1])) } : null,
        last: { x: X(t1), y: Y(p[p.length - 1][1]) }, lo, hi };
});
</script>

<template>
    <svg v-if="geom" :width="width" :height="height" :viewBox="`0 0 ${width} ${height}`" role="img" :aria-label="`trend, latest ${points[points.length - 1][1]}${unit}`">
        <rect v-if="geom.band" x="0" :y="geom.band.y" :width="width" :height="geom.band.h" fill="currentColor" class="text-ink-3" opacity="0.15" />
        <path v-if="geom.ref" :d="geom.ref" fill="none" stroke="#64748b" stroke-width="1.2" stroke-dasharray="3 3" />
        <path :d="geom.line" fill="none" :stroke="color" stroke-width="1.6" stroke-linejoin="round" />
        <circle :cx="geom.last.x" :cy="geom.last.y" r="2.6" :fill="color" />
    </svg>
    <span v-else class="text-xs text-ink-3">collecting…</span>
</template>
