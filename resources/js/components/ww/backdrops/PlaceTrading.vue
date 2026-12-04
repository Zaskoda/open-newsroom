<script setup lang="ts">
/**
 * A trading floor: the markets, the economy, crypto. The markets desk's home. A dim room, a board of prices on the
 * right as bars and arrows, a large chart, rows of screens. No ticker symbols, no numbers, no currency signs: the
 * figures are in the picture panel and the captions, where they are real.
 */
defineProps<{ layer: 'base' | 'lights'; ground?: string; row?: string; sunny?: boolean }>();
const ROWS = Array.from({ length: 11 }, (_, i) => ({ y: 112 + i * 40, w: [150, 96, 180, 120, 76, 164, 110, 140, 90, 172, 104][i], up: [1, 0, 1, 1, 0, 1, 0, 1, 1, 0, 1][i] === 1 }));
</script>

<template>
    <g v-if="layer === 'base'">
        <rect width="1600" height="900" fill="#171d2e" /><rect width="1600" height="900" fill="url(#bd-room)" />
        <!-- the big chart -->
        <rect x="80" y="130" width="980" height="400" rx="14" fill="#0d1220" stroke="#333d5a" stroke-width="5" />
        <g stroke="#1c2438" stroke-width="2"><path v-for="n in 5" :key="n" :d="`M80,${130 + n * 67} H1060`" /></g>
        <path d="M110,450 L200,410 260,430 340,360 420,380 500,300 580,330 660,250 760,280 840,210 930,236 1030,170" fill="none" stroke="#3ecf4a" stroke-width="7" stroke-linejoin="round" stroke-linecap="round" />
        <g v-for="n in 16" :key="n"><rect :x="100 + n * 56" :y="500 - [30, 44, 22, 52, 36, 60, 28, 40, 66, 34, 48, 26, 58, 42, 30, 50][n - 1]" width="30" :height="[30, 44, 22, 52, 36, 60, 28, 40, 66, 34, 48, 26, 58, 42, 30, 50][n - 1]" :fill="n % 3 ? '#2a6f4a' : '#7a3a3a'" /></g>
        <!-- the board: a name, a bar, a direction -->
        <rect x="1110" y="92" width="490" height="460" rx="12" fill="#0d1220" stroke="#333d5a" stroke-width="5" />
        <g v-for="r in ROWS" :key="r.y">
            <rect x="1130" :y="r.y" width="90" height="16" rx="4" fill="#5d6884" /><rect x="1240" :y="r.y" :width="r.w" height="16" rx="4" :fill="r.up ? '#2f9e5b' : '#c8553d'" opacity="0.85" />
            <path v-if="r.up" :d="`M1556,${r.y + 16} l12,-18 12,18 Z`" fill="#3ecf4a" /><path v-else :d="`M1556,${r.y - 1} l12,18 12,-18 Z`" fill="#e66767" />
        </g>
        <!-- the desks -->
        <rect x="0" y="584" width="1600" height="16" fill="#333d5a" /><rect x="0" y="600" width="1600" height="300" fill="#222a40" />
        <g v-for="x in [180, 400, 620, 840]" :key="x" :transform="`translate(${x} 584)`"><rect x="-90" y="-36" width="180" height="26" rx="5" fill="#0d1220" stroke="#333d5a" stroke-width="4" /><path d="M-76,-18 l24,-8 22,6 26,-10 24,6 30,-8" fill="none" :stroke="x % 440 ? '#3ecf4a' : '#e66767'" stroke-width="3" /><rect x="-40" y="-10" width="80" height="10" rx="4" fill="#333d5a" /></g>
    </g>
    <g v-else>
        <ellipse cx="570" cy="330" rx="620" ry="280" fill="url(#bd-cool)" opacity="0.28" />
        <ellipse cx="1356" cy="322" rx="320" ry="300" fill="url(#bd-cool)" opacity="0.3" />
        <g v-for="r in ROWS" :key="r.y"><path v-if="r.up" :d="`M1556,${r.y + 16} l12,-18 12,18 Z`" fill="#6dff7a" /><path v-else :d="`M1556,${r.y - 1} l12,18 12,-18 Z`" fill="#ff8a8a" /></g>
    </g>
</template>
