<script setup lang="ts">
/**
 * A tech room: technology, security, software, networks, the internet, radio. A dim room with a server rack and
 * wall screens on the right (above and beside the reporter), a desk of monitors on the left. No logos, no
 * readable code, no brand of anything: the screens show bars and lines only.
 */
defineProps<{ layer: 'base' | 'lights'; ground?: string; row?: string; sunny?: boolean }>();
const UNITS = Array.from({ length: 13 }, (_, i) => 118 + i * 40);
const led = (i: number, k: number) => ['#5fe08a', '#5fe08a', '#f2c14e', '#5fb6ff', '#5fe08a'][(i * 3 + k * 2) % 5];
const LINES: [number, number, string][] = [[0, 70, '#5fb6ff'], [1, 110, '#8d97b8'], [2, 54, '#5fe08a'], [3, 96, '#8d97b8'], [4, 40, '#f2c14e'], [5, 84, '#8d97b8']];
</script>

<template>
    <g v-if="layer === 'base'">
        <rect width="1600" height="900" fill="#1b2233" />
        <rect width="1600" height="900" fill="url(#bd-room)" />
        <g stroke="#232c42" stroke-width="3"><path v-for="n in 9" :key="n" :d="`M${n * 180 - 60},0 V640`" /></g>
        <!-- wall screens: a list and a graph, as plain marks -->
        <g transform="translate(1090 112)">
            <rect width="140" height="132" rx="8" fill="#0d1220" stroke="#3a4560" stroke-width="5" />
            <rect v-for="([i, w, c]) in LINES" :key="i" x="16" :y="18 + i * 17" :width="w" height="7" rx="3" :fill="c" opacity="0.85" />
        </g>
        <g transform="translate(1244 112)">
            <rect width="140" height="132" rx="8" fill="#0d1220" stroke="#3a4560" stroke-width="5" />
            <path d="M16,100 l22,-26 20,12 24,-44 22,18 20,-30" fill="none" stroke="#5fe08a" stroke-width="6" stroke-linejoin="round" stroke-linecap="round" />
            <path d="M16,112 H124" stroke="#3a4560" stroke-width="4" />
        </g>
        <!-- the rack -->
        <rect x="1404" y="96" width="188" height="548" rx="8" fill="#0f1524" stroke="#3a4560" stroke-width="6" />
        <g v-for="(y, i) in UNITS" :key="i">
            <rect x="1418" :y="y" width="160" height="30" rx="4" fill="#232c42" />
            <rect x="1426" :y="y + 9" width="64" height="12" rx="2" fill="#151b2b" />
            <circle v-for="k in 4" :key="k" :cx="1506 + k * 16" :cy="y + 15" r="4.5" :fill="led(i, k)" opacity="0.55" />
        </g>
        <!-- a shelf with a small radio and its aerial -->
        <rect x="1090" y="262" width="294" height="10" rx="3" fill="#3a4560" />
        <g transform="translate(1150 262)"><rect x="-34" y="-34" width="68" height="34" rx="5" fill="#46527c" /><circle cx="-14" cy="-17" r="9" fill="#1b2233" /><rect x="6" y="-24" width="20" height="5" rx="2" fill="#8d97b8" /><rect x="6" y="-14" width="20" height="5" rx="2" fill="#8d97b8" /><path d="M24,-34 L52,-92" stroke="#8d97b8" stroke-width="4" stroke-linecap="round" /></g>
        <!-- the desk and its monitors -->
        <rect x="0" y="566" width="1600" height="16" fill="#3a4560" /><rect x="0" y="582" width="1600" height="318" fill="#262f47" />
        <g v-for="(x, i) in [260, 520, 800]" :key="x" :transform="`translate(${x} 566)`">
            <rect x="-110" y="-170" width="220" height="140" rx="8" fill="#0d1220" stroke="#3a4560" stroke-width="5" />
            <rect v-for="([k, w, c]) in LINES" :key="k" x="-92" :y="-154 + k * 19" :width="w * (i === 1 ? 1.5 : 1.1)" height="8" rx="3" :fill="c" opacity="0.8" />
            <rect x="-10" y="-30" width="20" height="22" fill="#3a4560" /><rect x="-52" y="-10" width="104" height="10" rx="4" fill="#3a4560" />
        </g>
        <rect x="350" y="548" width="150" height="14" rx="4" fill="#46527c" /><rect x="640" y="548" width="150" height="14" rx="4" fill="#46527c" />
    </g>
    <g v-else>
        <g v-for="(y, i) in UNITS" :key="i"><circle v-for="k in 4" :key="k" :cx="1506 + k * 16" :cy="y + 15" r="4.5" :fill="led(i, k)" /></g>
        <ellipse cx="1498" cy="370" rx="170" ry="320" fill="url(#bd-cool)" opacity="0.34" />
        <rect x="1090" y="112" width="294" height="132" rx="8" fill="#5fb6ff" opacity="0.12" />
        <ellipse cx="1237" cy="180" rx="230" ry="130" fill="url(#bd-cool)" opacity="0.34" />
        <ellipse cx="520" cy="480" rx="520" ry="150" fill="url(#bd-cool)" opacity="0.31" />
    </g>
</template>
