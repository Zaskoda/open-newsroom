<script setup lang="ts">
/**
 * The moon as seen from the northern hemisphere: waxing = lit on the right.
 * Lit area = the lit half-disc, plus or minus a half-ellipse (the terminator) whose width
 * depends on how much is illuminated.
 */
import { computed } from 'vue';

const props = withDefaults(defineProps<{ illumination: number; waxing: boolean; size?: number }>(), { size: 120 });
const R = 50;
const path = computed(() => {
    const k = Math.max(0, Math.min(1, props.illumination));
    const e = Math.abs(1 - 2 * k) * R;                       // terminator half-width
    const outer = props.waxing ? 1 : 0;                       // limb arc on the lit side
    const term = (k < 0.5) === props.waxing ? 0 : 1;          // crescent: bulge toward the lit side
    return `M 0 ${-R} A ${R} ${R} 0 0 ${outer} 0 ${R} A ${e} ${R} 0 0 ${term} 0 ${-R} Z`;
});
</script>

<template>
    <svg :width="size" :height="size" viewBox="-55 -55 110 110" role="img" :aria-label="`moon, ${Math.round(illumination * 100)} percent lit`">
        <defs>
            <radialGradient id="moonlit" cx="35%" cy="35%" r="75%">
                <stop offset="0%" stop-color="#fbf8ee" /><stop offset="100%" stop-color="#d9d3c1" />
            </radialGradient>
        </defs>
        <circle r="50" fill="#262b35" stroke="#3a4150" stroke-width="1" />
        <path v-if="illumination > 0.01" :d="path" fill="url(#moonlit)" />
        <circle r="50" fill="none" stroke="#ffffff22" stroke-width="1" />
    </svg>
</template>
