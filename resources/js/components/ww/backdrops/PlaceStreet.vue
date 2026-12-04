<script setup lang="ts">
/**
 * A city street: society, the economy, politics, crime, culture, the courts (until there are steps to stand on).
 * A hazy skyline, a row of plain buildings, a lamp and a tree. Any city: no landmarks, no signs with words, no
 * people, so it is as right behind a protest as behind a budget.
 */
defineProps<{ layer: 'base' | 'lights'; ground?: string; row?: string; sunny?: boolean }>();
interface Block { x: number; y: number; w: number; c: string; cols: number; rows: number; glass: string }
const BLOCKS: Block[] = [
    { x: 0, y: 190, w: 250, c: '#b9c2ce', cols: 4, rows: 8, glass: '#7391b3' },
    { x: 262, y: 310, w: 250, c: '#d8ba8e', cols: 4, rows: 6, glass: '#6f8fb0' },
    { x: 524, y: 250, w: 230, c: '#93a0b6', cols: 4, rows: 7, glass: '#5f7da0' },
    { x: 1150, y: 232, w: 236, c: '#ab7a61', cols: 4, rows: 7, glass: '#6f8fb0' },
    { x: 1398, y: 92, w: 202, c: '#cbbba9', cols: 3, rows: 10, glass: '#7391b3' },
];
const windows = BLOCKS.flatMap((b, bi) => {
    const out: { x: number; y: number; w: number; h: number; c: string; lit: boolean }[] = [];
    const gap = b.w / (b.cols + 0.6);
    for (let r = 0; r < b.rows; r++) for (let c = 0; c < b.cols; c++) {
        const y = b.y + 30 + r * 50;
        if (y > 540) continue;
        out.push({ x: b.x + gap * (c + 0.5), y, w: gap * 0.58, h: 32, c: b.glass, lit: (bi * 7 + r * 3 + c * 5) % 5 < 2 });
    }
    return out;
});
</script>

<template>
    <g v-if="layer === 'base'">
        <!-- the skyline, far off -->
        <path d="M0,620 V420 h70 v-60 h80 v90 h60 v-130 h90 v150 h70 v-70 h100 v-80 h60 v120 h110 v-170 h80 v190 h90 v-90 h120 v-60 h70 v130 h100 v-150 h90 v100 h70 v-60 h110 v160 V620 Z" fill="#8ea3c4" opacity="0.6" />
        <!-- the buildings -->
        <g v-for="(b, i) in BLOCKS" :key="i">
            <rect :x="b.x" :y="b.y" :width="b.w" :height="640 - b.y" :fill="b.c" />
            <rect :x="b.x" :y="b.y" :width="b.w" height="12" fill="#000" opacity="0.14" />
            <rect :x="b.x + b.w - 18" :y="b.y" width="18" :height="640 - b.y" fill="#000" opacity="0.07" />
        </g>
        <rect v-for="(w, i) in windows" :key="`w${i}`" :x="w.x" :y="w.y" :width="w.w" :height="w.h" rx="3" :fill="w.c" />
        <!-- shopfronts: an awning and a door, no words -->
        <g><path d="M1166,560 h204 l14,34 h-232 Z" fill="#c8553d" /><path d="M1183,560 l-6,34 M1217,560 l-3,34 M1251,560 v34 M1285,560 l3,34 M1319,560 l6,34 M1353,560 l9,34" stroke="#f3ece0" stroke-width="10" /><rect x="1180" y="594" width="176" height="46" fill="#3a2f2c" /></g>
        <g><path d="M276,566 h222 l12,30 h-246 Z" fill="#4f7cac" /><rect x="288" y="596" width="198" height="44" fill="#2e3542" /></g>
        <!-- a tree and a lamp -->
        <g transform="translate(890 640)"><rect x="-7" y="-110" width="14" height="112" fill="#5a4030" /><circle cy="-170" r="72" fill="#4f9a62" /><circle cx="-40" cy="-140" r="44" fill="#5fae70" /><circle cx="40" cy="-146" r="48" fill="#458c58" /></g>
        <g transform="translate(1112 640)" stroke="#3a4250" stroke-linecap="round" fill="none"><path d="M0,0 V-330 q0,-40 -44,-40" stroke-width="10" /><path d="M-66,-370 h44" stroke-width="16" /></g>
        <!-- the pavement and the road -->
        <rect y="636" width="1600" height="16" fill="#aab1bb" /><rect y="652" width="1600" height="248" fill="#3b4150" />
        <path d="M40,760 h150 M330,760 h150 M620,760 h150 M910,760 h150 M1200,760 h150 M1490,760 h110" stroke="#e9e4d8" stroke-width="9" opacity="0.6" />
    </g>
    <g v-else>
        <template v-for="(w, i) in windows" :key="i"><rect v-if="w.lit" :x="w.x" :y="w.y" :width="w.w" :height="w.h" rx="3" fill="#ffd27a" /></template>
        <rect x="1180" y="594" width="176" height="46" fill="#ffd27a" opacity="0.75" /><rect x="288" y="596" width="198" height="44" fill="#ffe7bd" opacity="0.6" />
        <ellipse cx="1268" cy="668" rx="150" ry="26" fill="url(#bd-warm)" opacity="0.68" />
        <circle cx="1068" cy="270" r="13" fill="#fff1c9" /><circle cx="1068" cy="270" r="90" fill="url(#bd-warm)" opacity="0.68" /><ellipse cx="1068" cy="660" rx="130" ry="24" fill="url(#bd-warm)" opacity="0.61" />
    </g>
</template>
