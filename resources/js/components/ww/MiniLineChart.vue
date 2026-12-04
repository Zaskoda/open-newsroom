<script setup lang="ts">
/**
 * Small single-series line chart with hover: crosshair + tooltip (date, value).
 * One series → one colour, no legend (the card names it); high and low are labelled directly.
 */
import { computed, ref } from 'vue';
import { useWidth } from '@/composables/useWidth';

const props = withDefaults(defineProps<{
    values: number[]; dates: Date[]; height?: number; format?: (v: number) => string; big?: boolean; color?: string;
}>(), { color: 'var(--color-series-1)', height: 72, format: (v: number) => v.toLocaleString('en-US', { maximumFractionDigits: 0 }), big: false });

const box = ref<HTMLDivElement>();
const width = useWidth(box, 300);
const hover = ref<number | null>(null);
const M = computed(() => ({ top: props.big ? 34 : 14, bottom: props.big ? 34 : 14, left: 2, right: 2 }));
const min = computed(() => Math.min(...props.values));
const max = computed(() => Math.max(...props.values));
const x = (i: number) => M.value.left + (i / Math.max(1, props.values.length - 1)) * (width.value - M.value.left - M.value.right);
const y = (v: number) => M.value.top + (1 - (v - min.value) / Math.max(1e-9, max.value - min.value)) * (props.height - M.value.top - M.value.bottom);
const path = computed(() => props.values.map((v, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(v).toFixed(1)}`).join(''));
const iMax = computed(() => props.values.indexOf(max.value));
const iMin = computed(() => props.values.indexOf(min.value));
const fs = computed(() => (props.big ? 26 : 10));
const anchor = (i: number) => (x(i) < 40 ? 'start' : x(i) > width.value - 40 ? 'end' : 'middle');
const day = (d: Date) => d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });

function onMove(ev: MouseEvent) {
    const r = (ev.currentTarget as SVGElement).getBoundingClientRect();
    const i = Math.round(((ev.clientX - r.left) / r.width) * (props.values.length - 1));
    hover.value = Math.max(0, Math.min(props.values.length - 1, i));
}
</script>

<template>
    <div ref="box" class="relative">
        <svg v-if="values.length > 1" :width="width" :height="height" role="img"
            :aria-label="`Line chart, ${values.length} points, from ${format(values[0])} to ${format(values.at(-1)!)}`"
            @mousemove="onMove" @mouseleave="hover = null">
            <path :d="path" fill="none" :stroke="color" :stroke-width="big ? 4 : 2" stroke-linejoin="round" />
            <!-- direct labels: high and low -->
            <text :x="x(iMax)" :y="y(max) - 5" :font-size="fs" :text-anchor="anchor(iMax)" fill="var(--color-ink-3)">{{ format(max) }}</text>
            <text :x="x(iMin)" :y="y(min) + fs + 3" :font-size="fs" :text-anchor="anchor(iMin)" fill="var(--color-ink-3)">{{ format(min) }}</text>
            <circle :cx="x(values.length - 1)" :cy="y(values.at(-1)!)" r="3.5" :fill="color" stroke="var(--color-panel)" stroke-width="2" />
            <template v-if="hover !== null">
                <line :x1="x(hover)" :x2="x(hover)" :y1="M.top - 4" :y2="height - M.bottom + 4" stroke="var(--color-ink-3)" />
                <circle :cx="x(hover)" :cy="y(values[hover])" r="4" :fill="color" stroke="var(--color-panel)" stroke-width="2" />
            </template>
        </svg>
        <div v-if="hover !== null" class="pointer-events-none absolute top-0 z-10 rounded border border-line bg-surface px-2 py-1 text-xs shadow"
            :style="{ left: `${Math.min(Math.max(0, x(hover) - 50), width - 110)}px` }">
            <div class="font-semibold tabular">{{ format(values[hover]) }}</div>
            <div class="text-ink-3">{{ day(dates[hover]) }}</div>
        </div>
    </div>
</template>
