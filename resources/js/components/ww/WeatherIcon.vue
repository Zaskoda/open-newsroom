<script setup lang="ts">
/**
 * A weather glyph for a WMO code (Open-Meteo), drawn rather than an emoji so it looks the same on every kiosk and
 * sits in the Broadcast's own style. Always shown next to its label or its numbers, never alone.
 */
import { computed } from 'vue';

const props = withDefaults(defineProps<{ code: number; night?: boolean }>(), { night: false });
type Kind = 'clear' | 'partly' | 'cloud' | 'fog' | 'drizzle' | 'rain' | 'snow' | 'storm';
const kind = computed<Kind>(() => {
    const c = props.code;
    if (c === 0) return 'clear';
    if (c === 1 || c === 2) return 'partly';
    if (c === 3) return 'cloud';
    if (c === 45 || c === 48) return 'fog';
    if ((c >= 51 && c <= 55) || c === 61 || c === 80) return 'drizzle';
    if ((c >= 63 && c <= 67) || c === 81 || c === 82) return 'rain';
    if ((c >= 71 && c <= 77) || c === 85 || c === 86) return 'snow';
    if (c >= 95) return 'storm';
    return 'cloud';
});
const CLOUD = 'M17,47 a11,11 0 0 1 1.5,-21.9 a15,15 0 0 1 28.6,-3.6 a12.5,12.5 0 0 1 0.9,25.5 Z';
const sky = computed(() => kind.value === 'clear' || kind.value === 'partly' || kind.value === 'drizzle');
</script>

<template>
    <svg viewBox="0 0 64 64" class="wx" aria-hidden="true">
        <!-- the sun (or the moon), alone or behind the cloud -->
        <g v-if="sky" :transform="kind === 'clear' ? '' : 'translate(13 -9) scale(0.72)'">
            <template v-if="!night">
                <g stroke="#ffc857" stroke-width="3.4" stroke-linecap="round">
                    <path v-for="a in 8" :key="a" d="M32,7 L32,12.5" :transform="`rotate(${a * 45} 32 32)`" />
                </g>
                <circle cx="32" cy="32" r="13.5" fill="#ffc857" />
                <circle cx="27.5" cy="27.5" r="5" fill="#ffe6a6" opacity="0.7" />
            </template>
            <path v-else d="M40,14 a19,19 0 1 0 10,31 a15,15 0 0 1 -10,-31 Z" fill="#e9e4cf" />
        </g>
        <g v-if="kind !== 'clear'">
            <path :d="CLOUD" :fill="kind === 'storm' || kind === 'rain' ? '#aab6c9' : '#e6ecf5'" transform="translate(0 -3)" />
            <path d="M19,44 h28 a12.5,12.5 0 0 0 9,-6 a14,14 0 0 1 -9,2.6 h-28 a11,11 0 0 1 -9,-5 a11,11 0 0 0 9,8.4 Z" fill="#0b1020" opacity="0.14" />
        </g>
        <g v-if="kind === 'fog'" stroke="#c3ccda" stroke-width="3" stroke-linecap="round">
            <path d="M12,51 H46 M20,58 H54" />
        </g>
        <g v-if="kind === 'drizzle' || kind === 'rain'" stroke="#6cb6ff" stroke-width="3.2" stroke-linecap="round">
            <path d="M23,49 l-3,7 M41,49 l-3,7" />
            <path v-if="kind === 'rain'" d="M32,50 l-3.6,8.5 M49,48 l-2.4,5.6" />
        </g>
        <g v-if="kind === 'snow'" fill="#ffffff">
            <circle cx="21" cy="52" r="2.6" /><circle cx="32" cy="57" r="2.6" /><circle cx="43" cy="52" r="2.6" />
        </g>
        <path v-if="kind === 'storm'" d="M33,42 L24,54 H31 L27,63 L41,49 H33.5 L37,42 Z" fill="#ffd54a" />
    </svg>
</template>

<style scoped>
.wx { display: inline-block; width: 1em; height: 1em; vertical-align: -0.12em; flex: none; }
</style>
