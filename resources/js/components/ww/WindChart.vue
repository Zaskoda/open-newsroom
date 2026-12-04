<script setup lang="ts">
/**
 * Next 24 h wind vs gusts (knots), same unit → one axis.
 * Two series: blue = wind (solid), orange = gusts (dashed) — legend + direct end labels,
 * so identity is never colour alone. Shaded band = rideable kite range (12–25 kt).
 */
import { computed, ref } from 'vue';
import { useWidth } from '@/composables/useWidth';
import { clock, compass } from '@/lib/format';
import type { HourRow } from '@/types/ww';

const props = withDefaults(defineProps<{ hours: HourRow[]; timezone: string; height?: number; scale?: number; kiteBand?: boolean }>(),
    { height: 180, kiteBand: true, scale: 1 });
const box = ref<HTMLDivElement>();
const width = useWidth(box);
const hover = ref<number | null>(null);

const M = { top: 12, right: 52 * props.scale, bottom: 22 * props.scale, left: 28 * props.scale };
const maxV = computed(() => Math.max(30, ...props.hours.map((h) => h.gust)) * 1.05);
const pw = computed(() => width.value - M.left - M.right);
const ph = computed(() => props.height - M.top - M.bottom);
const x = (i: number) => M.left + (i / Math.max(1, props.hours.length - 1)) * pw.value;
const y = (v: number) => M.top + ph.value - (v / maxV.value) * ph.value;
const line = (k: 'wind' | 'gust') => props.hours.map((h, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(h[k]).toFixed(1)}`).join('');
const ticks = computed(() => props.hours.map((h, i) => ({ i, h })).filter((_, i) => i % 3 === 0));
const yTicks = computed(() => [0, 10, 20, 30, 40].filter((v) => v < maxV.value));
const last = computed(() => props.hours.length - 1);
// end labels: keep them at least one line apart when the two lines finish close together
const labelY = computed(() => {
    const h = props.hours[last.value];
    if (!h) return { wind: 0, gust: 0 };
    let [w, g] = [y(h.wind) + 4, y(h.gust) + 4];
    const gap = 12 * props.scale;
    if (Math.abs(w - g) < gap) {
        const mid = (w + g) / 2;
        [g, w] = [mid - gap / 2, mid + gap / 2];   // gusts are higher, so their label goes on top
    }
    return { wind: w, gust: g };
});

function onMove(ev: MouseEvent) {
    const rect = (ev.currentTarget as SVGElement).getBoundingClientRect();
    const i = Math.round(((ev.clientX - rect.left - M.left) / pw.value) * last.value);
    hover.value = Math.max(0, Math.min(last.value, i));
}
</script>

<template>
    <div ref="box" class="relative">
        <div class="mb-1 flex gap-4 text-ink-2" :style="{ fontSize: `${12 * scale}px` }">
            <span class="inline-flex items-center gap-1.5"><svg width="18" height="6"><line x1="0" y1="3" x2="18" y2="3" stroke="var(--color-series-1)" stroke-width="2" /></svg>Wind</span>
            <span class="inline-flex items-center gap-1.5"><svg width="18" height="6"><line x1="0" y1="3" x2="18" y2="3" stroke="var(--color-series-2)" stroke-width="2" stroke-dasharray="4 3" /></svg>Gusts</span>
            <span v-if="kiteBand" class="inline-flex items-center gap-1.5"><span class="inline-block h-2.5 w-4 rounded-sm bg-good/20" />Rideable 12–25 kt</span>
        </div>
        <svg v-if="hours.length" :width="width" :height="height" role="img" aria-label="Wind and gust forecast, next 24 hours, knots"
            @mousemove="onMove" @mouseleave="hover = null">
            <rect v-if="kiteBand" :x="M.left" :width="pw" :y="y(Math.min(25, maxV))" :height="y(12) - y(Math.min(25, maxV))" fill="var(--color-good)" opacity="0.12" />
            <g :font-size="10 * scale" fill="var(--color-ink-3)">
                <template v-for="v in yTicks" :key="v">
                    <line :x1="M.left" :x2="M.left + pw" :y1="y(v)" :y2="y(v)" stroke="var(--color-line)" />
                    <text :x="M.left - 6" :y="y(v) + 3" text-anchor="end">{{ v }}</text>
                </template>
                <text v-for="t in ticks" :key="t.i" :x="x(t.i)" :y="height - 6 * scale" text-anchor="middle">{{ clock(new Date(t.h.t * 1000), timezone) }}</text>
            </g>
            <path :d="line('gust')" fill="none" stroke="var(--color-series-2)" stroke-width="2" stroke-dasharray="5 4" stroke-linejoin="round" />
            <path :d="line('wind')" fill="none" stroke="var(--color-series-1)" stroke-width="2" stroke-linejoin="round" />
            <!-- direct labels at the line ends -->
            <text :x="x(last) + 6" :y="labelY.wind" :font-size="11 * scale" fill="var(--color-ink-2)">wind</text>
            <text :x="x(last) + 6" :y="labelY.gust" :font-size="11 * scale" fill="var(--color-ink-2)">gusts</text>
            <template v-if="hover !== null">
                <line :x1="x(hover)" :x2="x(hover)" :y1="M.top" :y2="M.top + ph" stroke="var(--color-ink-3)" />
                <circle :cx="x(hover)" :cy="y(hours[hover].wind)" r="4" fill="var(--color-series-1)" stroke="var(--color-panel)" stroke-width="2" />
                <circle :cx="x(hover)" :cy="y(hours[hover].gust)" r="4" fill="var(--color-series-2)" stroke="var(--color-panel)" stroke-width="2" />
            </template>
        </svg>
        <div v-if="hover !== null" class="pointer-events-none absolute z-10 rounded border border-line bg-surface px-2 py-1 text-xs shadow"
            :style="{ left: `${Math.min(x(hover) + 10, width - 140)}px`, top: '24px' }">
            <div class="font-semibold">{{ clock(new Date(hours[hover].t * 1000), timezone) }}</div>
            <div class="tabular">Wind {{ Math.round(hours[hover].wind) }} kt · gust {{ Math.round(hours[hover].gust) }} kt</div>
            <div class="text-ink-3">from {{ compass(hours[hover].dir) }} ({{ hours[hover].dir }}°) · rain {{ hours[hover].rain }}%</div>
        </div>
    </div>
</template>
