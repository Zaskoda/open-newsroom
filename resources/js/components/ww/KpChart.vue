<script setup lang="ts">
/**
 * Planetary K-index, 3-hour bars. One series → one colour, no legend (the title names it).
 * Reference line at Kp 5 = start of a geomagnetic storm (NOAA G1).
 * Bars use NOAA's level colours (quiet / active / storm / severe), with a legend so the
 * colour is never the only cue.
 */
import { computed, ref } from 'vue';
import { useWidth } from '@/composables/useWidth';
import { kpLevel } from '@/lib/format';

const props = withDefaults(defineProps<{ data: { t: string; v: number }[]; height?: number; scale?: number }>(), { height: 160, scale: 1 });
const box = ref<HTMLDivElement>();
const width = useWidth(box);
const hover = ref<number | null>(null);

const M = { top: 10, right: 8, bottom: 22 * props.scale, left: 24 * props.scale };
const plotW = computed(() => width.value - M.left - M.right);
const plotH = computed(() => props.height - M.top - M.bottom);
const y = (v: number) => M.top + plotH.value - (v / 9) * plotH.value;
const slot = computed(() => plotW.value / Math.max(1, props.data.length));
const barW = computed(() => Math.max(2, slot.value - 2));          // 2px gap between bars
const x = (i: number) => M.left + i * slot.value + 1;

/** Bar with 4px rounded top, square at the baseline. */
function bar(i: number, v: number): string {
    const h = Math.max(1, plotH.value - (y(v) - M.top)), w = barW.value, r = Math.min(4, w / 2, h);
    const x0 = x(i), y0 = M.top + plotH.value;
    return `M${x0},${y0}V${y0 - h + r}Q${x0},${y0 - h} ${x0 + r},${y0 - h}H${x0 + w - r}Q${x0 + w},${y0 - h} ${x0 + w},${y0 - h + r}V${y0}Z`;
}
const dayTicks = computed(() => props.data.map((d, i) => ({ i, d: new Date(d.t) }))
    .filter(({ d }) => d.getUTCHours() === 0));
const fmt = (t: string) => new Date(t).toUTCString().slice(5, 22) + ' UTC';
const latest = computed(() => props.data.at(-1));
</script>

<template>
    <div ref="box" class="relative">
        <div v-if="latest" class="mb-1 flex items-baseline gap-2">
            <span class="font-semibold tabular" :style="{ fontSize: `${30 * scale}px`, color: kpLevel(latest.v).color }">{{ latest.v.toFixed(1) }}</span>
            <span class="text-ink-3" :style="{ fontSize: `${12 * scale}px` }">Kp now · <span :style="{ color: kpLevel(latest.v).color }">{{ kpLevel(latest.v).label }}</span></span>
            <span class="ml-auto flex gap-3 text-ink-3" :style="{ fontSize: `${10 * scale}px` }">
                <span v-for="lv in [0, 4, 5, 7]" :key="lv" class="inline-flex items-center gap-1">
                    <span class="inline-block rounded-sm" :style="{ width: `${8 * scale}px`, height: `${8 * scale}px`, background: kpLevel(lv).color }" />{{ kpLevel(lv).label }}
                </span>
            </span>
        </div>
        <svg :width="width" :height="height" role="img" :aria-label="`Planetary K-index, last ${data.length} readings`" @mouseleave="hover = null">
            <g class="text-ink-3" :font-size="10 * scale" fill="currentColor">
                <template v-for="v in [0, 3, 5, 7, 9]" :key="v">
                    <line :x1="M.left" :x2="width - M.right" :y1="y(v)" :y2="y(v)" stroke="var(--color-line)" stroke-width="1" />
                    <text :x="M.left - 6" :y="y(v) + 3" text-anchor="end">{{ v }}</text>
                </template>
                <text v-for="tk in dayTicks" :key="tk.i" :x="x(tk.i)" :y="height - 6 * scale">{{ tk.d.toUTCString().slice(5, 11) }}</text>
            </g>
            <path v-for="(d, i) in data" :key="d.t" :d="bar(i, d.v)" :fill="kpLevel(d.v).color"
                :opacity="hover === null || hover === i ? 1 : 0.45" />
            <!-- storm threshold -->
            <line :x1="M.left" :x2="width - M.right" :y1="y(5)" :y2="y(5)" stroke="var(--color-ink-2)" stroke-dasharray="4 3" stroke-width="1" />
            <text :x="width - M.right" :y="y(5) - 4" text-anchor="end" :font-size="10 * scale" fill="var(--color-ink-2)">G1 storm (Kp 5)</text>
            <!-- hit targets wider than the bars -->
            <rect v-for="(d, i) in data" :key="'h' + d.t" :x="M.left + i * slot" :y="M.top" :width="slot" :height="plotH"
                fill="transparent" @mouseenter="hover = i" />
        </svg>
        <div v-if="hover !== null" class="pointer-events-none absolute z-10 rounded border border-line bg-surface px-2 py-1 text-xs shadow"
            :style="{ left: `${Math.min(x(hover), width - 150)}px`, top: '28px' }">
            <div class="font-semibold tabular">Kp {{ data[hover].v.toFixed(2) }}</div>
            <div class="text-ink-3">{{ fmt(data[hover].t) }}</div>
        </div>
    </div>
</template>
