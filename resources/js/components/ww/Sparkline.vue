<script setup lang="ts">
/** Tiny single-series line (no axes, no legend: the row label names it). Dot marks the latest value. */
import { computed } from 'vue';

const props = withDefaults(defineProps<{ values: number[]; width?: number; height?: number; color?: string }>(), { width: 96, height: 24, color: 'var(--color-series-1)' });
const pts = computed(() => {
    const v = props.values;
    if (v.length < 2) return [];
    const min = Math.min(...v), max = Math.max(...v), span = max - min || 1;
    return v.map((y, i) => [(i / (v.length - 1)) * (props.width - 4) + 2, props.height - 2 - ((y - min) / span) * (props.height - 4)]);
});
const d = computed(() => pts.value.map(([x, y], i) => `${i ? 'L' : 'M'}${x.toFixed(1)},${y.toFixed(1)}`).join(''));
</script>

<template>
    <svg :width="width" :height="height" aria-hidden="true">
        <path :d="d" fill="none" :stroke="color" stroke-width="1.5" stroke-linejoin="round" />
        <circle v-if="pts.length" :cx="pts.at(-1)![0]" :cy="pts.at(-1)![1]" r="2.5" :fill="color" />
    </svg>
</template>
