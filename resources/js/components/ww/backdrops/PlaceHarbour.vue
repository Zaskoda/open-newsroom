<script setup lang="ts">
/**
 * A harbour: shipping, trade, energy, transport. The sea to the horizon, a container ship on it, and on the right
 * a gantry crane and stacked containers on the quay. Any port: no flags, no names, no logos on the boxes.
 */
defineProps<{ layer: 'base' | 'lights'; ground?: string; row?: string; sunny?: boolean }>();
const BOX = ['#c8553d', '#4f7cac', '#e3b23c', '#5fa873', '#8d97b8', '#d9824a'];
// the ship's cargo: rows of boxes, fewer towards the top
const cargo = [0, 1, 2].flatMap((row) => Array.from({ length: 10 - row * 2 }, (_, i) => ({ x: 340 + row * 42 + i * 42, y: 408 - row * 24, c: BOX[(i * 7 + row * 3) % BOX.length] })));
const stack = [0, 1, 2, 3, 4, 5].flatMap((row) => [0, 1].map((i) => ({ x: 1470 + i * 70, y: 574 - row * 34, c: BOX[(row * 5 + i * 2 + 1) % BOX.length] }))).filter((b) => !(b.x > 1500 && b.y < 440));
</script>

<template>
    <g v-if="layer === 'base'">
        <!-- the sea -->
        <rect y="470" width="1600" height="430" fill="url(#bd-sea)" />
        <g stroke="#ffffff" stroke-width="3" stroke-linecap="round" opacity="0.28"><path d="M80,506 h70 M260,540 h110 M620,512 h60 M900,548 h120 M1060,500 h50 M440,580 h90 M1180,566 h70 M740,596 h80" /></g>
        <!-- the ship -->
        <rect v-for="(b, i) in cargo" :key="`c${i}`" :x="b.x" :y="b.y" width="40" height="22" :fill="b.c" stroke="#1d2536" stroke-width="1.5" />
        <path d="M806,330 h70 v100 h-70 Z" fill="#eef1f5" /><path d="M806,346 h70 M806,366 h70" stroke="#4f7cac" stroke-width="6" /><rect x="826" y="296" width="24" height="36" fill="#c8553d" />
        <path d="M270,430 H930 L896,486 H306 Z" fill="#273248" /><path d="M300,476 H902 L896,486 H306 Z" fill="#b8473a" />
        <!-- the quay -->
        <rect y="606" width="1600" height="294" fill="#5a616d" /><rect y="606" width="1600" height="10" fill="#7b838f" />
        <g v-for="n in 8" :key="n"><rect :x="n * 190 - 120" y="596" width="16" height="14" rx="3" fill="#2b313b" /></g>
        <!-- boxes on the quay -->
        <rect v-for="(b, i) in stack" :key="`s${i}`" :x="b.x" :y="b.y" width="68" height="32" :fill="b.c" stroke="#1d2536" stroke-width="2" />
        <!-- the crane -->
        <g stroke="#d9722c" stroke-linecap="round" fill="none">
            <path d="M1396,610 L1426,172 M1556,610 L1528,172 M1408,440 H1546 M1416,320 H1538 M1408,440 L1538,320 M1546,440 L1416,320" stroke-width="13" />
            <path d="M1110,160 H1600" stroke-width="20" />
            <path d="M1426,160 L1478,74 L1528,160 M1478,74 L1130,152 M1478,74 L1600,138" stroke-width="7" />
        </g>
        <rect x="1438" y="176" width="80" height="50" rx="6" fill="#eef1f5" /><rect x="1448" y="186" width="60" height="18" fill="#4f7cac" />
        <rect x="1190" y="170" width="52" height="20" rx="4" fill="#3a4250" /><path d="M1204,190 V300 M1228,190 V300" stroke="#3a4250" stroke-width="3" />
        <rect x="1180" y="300" width="72" height="34" fill="#4f7cac" stroke="#1d2536" stroke-width="2" />
        <!-- gulls -->
        <path d="M560,220 q14,-14 26,0 q12,-14 26,0 M700,286 q10,-10 18,0 q8,-10 18,0 M1010,196 q10,-10 18,0 q8,-10 18,0" fill="none" stroke="#eef1f5" stroke-width="4" stroke-linecap="round" opacity="0.8" />
    </g>
    <g v-else fill="#ffd27a">
        <g><circle cx="1478" cy="74" r="6" /><circle cx="1130" cy="152" r="5" /><circle cx="1396" cy="600" r="5" /><circle cx="1556" cy="600" r="5" /><circle cx="1216" cy="196" r="5" /></g>
        <circle cx="1478" cy="74" r="60" fill="url(#bd-warm)" opacity="0.7" /><circle cx="1216" cy="210" r="80" fill="url(#bd-warm)" opacity="0.5" />
        <rect x="1448" y="186" width="60" height="18" opacity="0.9" />
        <g><rect v-for="n in 5" :key="n" :x="806 + n * 12 - 6" y="342" width="7" height="8" /><rect v-for="n in 5" :key="`b${n}`" :x="806 + n * 12 - 6" y="362" width="7" height="8" /></g>
        <ellipse cx="600" cy="500" rx="330" ry="18" fill="url(#bd-warm)" opacity="0.5" />
    </g>
</template>
