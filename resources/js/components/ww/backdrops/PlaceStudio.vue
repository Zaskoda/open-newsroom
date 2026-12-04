<script setup lang="ts">
import { useNewsroom, wordParts } from '@/composables/useNewsroom';
/**
 * The studio: the anchor's home, the same every edition. A wide window (the sky, the weather and the season's
 * hills are seen through it), a ledge under it, a video wall on the right (the world in dots, the station's name)
 * and a narrow shelf beside it. Around this set, in the opening's wide shot, StudioWide.vue draws the studio itself. The wall is drawn with the window cut out.
 * Decorations go in its slots (lib/backdrops.ts): along the top of the window, on the ledge, on the floor at the
 * far left, on the shelf.
 * layer 'base' is the room in daylight; 'lights' is what glows in the evening, drawn over the evening's shade.
 */
defineProps<{ layer: 'base' | 'lights'; ground?: string; row?: string; sunny?: boolean }>();
const BOOKS: [number, number, number, string][] = [[1440, 250, 52, '#c8553d'], [1456, 250, 44, '#e3b23c'], [1472, 250, 58, '#4f7cac'],
    [1536, 360, 46, '#8a5bd6'], [1552, 360, 54, '#c8553d'], [1440, 470, 48, '#4f7cac'], [1456, 470, 56, '#e3b23c']];
// the world on the video wall, as dots (x, y inside a 300 × 250 screen): the continents, roughly
const MAP: [number, number][] = [[46, 62], [58, 54], [70, 60], [62, 74], [74, 78], [54, 88], [66, 96], [84, 132], [92, 146], [96, 162], [88, 176], [100, 124],
    [148, 60], [160, 54], [172, 62], [156, 74], [168, 80], [150, 96], [162, 110], [170, 126], [164, 142], [176, 154], [184, 96], [196, 70], [210, 60], [224, 66],
    [238, 58], [252, 70], [228, 82], [244, 90], [216, 96], [258, 104], [246, 126], [262, 160], [272, 172], [254, 168],
    [34, 70], [50, 76], [78, 66], [86, 74], [72, 90], [60, 104], [90, 118], [104, 138], [86, 160], [98, 178], [140, 70], [176, 72], [158, 88], [172, 98], [156, 122],
    [178, 138], [168, 158], [200, 82], [212, 74], [232, 70], [264, 82], [240, 104], [270, 96], [236, 116], [282, 166], [264, 178]];
const { mark } = useNewsroom();
</script>

<template>
    <g v-if="layer === 'base'">
        <!-- the wall, with the window cut out of it -->
        <path fill-rule="evenodd" fill="#2b3454" d="M0,0 H1600 V900 H0 Z M84,110 H1020 a14,14 0 0 1 14,14 V510 a14,14 0 0 1 -14,14 H84 a14,14 0 0 1 -14,-14 V124 a14,14 0 0 1 14,-14 Z" />
        <rect x="0" y="0" width="1600" height="900" fill="url(#bd-room)" />
        <!-- the window's frame and bars -->
        <rect x="70" y="110" width="964" height="414" rx="14" fill="none" stroke="#4d5a86" stroke-width="12" />
        <path d="M391,110 V524 M713,110 V524" stroke="#4d5a86" stroke-width="9" />
        <!-- the ledge, and the cabinet under it -->
        <rect x="40" y="524" width="1024" height="24" rx="5" fill="#46527c" />
        <rect x="56" y="548" width="992" height="352" fill="#222a46" />
        <path d="M304,566 V900 M552,566 V900 M800,566 V900" stroke="#2f3960" stroke-width="5" />
        <!-- the video wall (a news studio, not a living room): four screens in one frame, the world in dots, the station's name -->
        <rect x="1084" y="118" width="324" height="344" rx="12" fill="#0d1226" stroke="#4d5a86" stroke-width="6" />
        <rect x="1096" y="130" width="300" height="320" rx="6" fill="#111a3a" />
        <g fill="#5aa2f2" opacity="0.9">
            <circle v-for="([x, y], i) in MAP" :key="'m' + i" :cx="1096 + x" :cy="150 + y" r="4.6" />
        </g>
        <path d="M1246,130 V450 M1096,290 H1396" stroke="#0d1226" stroke-width="5" />
        <text x="1246" y="398" text-anchor="middle" font-size="34" font-weight="700" letter-spacing="-1" fill="#f3f6ff" font-family="system-ui, sans-serif">{{ mark[0] }}<tspan fill="#3987e5">{{ mark[1] }}</tspan></text>
        <rect x="1196" y="412" width="100" height="4" rx="2" fill="var(--accent, #f2994a)" />
        <!-- a narrow shelf at the far right keeps the set's one shelf slot -->
        <g fill="#4d5a86"><rect x="1432" y="250" width="150" height="11" rx="3" /><rect x="1432" y="360" width="150" height="11" rx="3" /><rect x="1432" y="470" width="150" height="11" rx="3" /></g>
        <rect v-for="([x, y, h, c], i) in BOOKS" :key="i" :x="x" :y="y - h" width="13" :height="h" rx="2" :fill="c" />
        <g transform="translate(1540 250)"><rect x="-16" y="-6" width="32" height="6" rx="2" fill="#8d97b8" /><rect x="-2" y="-16" width="4" height="12" fill="#8d97b8" /><circle cy="-40" r="24" fill="#4f8fd6" /><path d="M-12,-50 q10,-6 18,2 q-4,10 -14,8 Z M2,-34 q10,-2 14,6 q-8,8 -16,2 Z" fill="#7fb685" /></g>
        <g transform="translate(1540 470)"><path d="M-14,0 L-10,-26 H10 L14,0 Z" fill="#c98a5b" /><path d="M0,-26 q-22,-18 -16,-46 q14,12 16,34 q2,-28 20,-40 q6,28 -20,52 Z" fill="#5fa873" /></g>
        <!-- the studio's own accent light along the top -->
        <rect x="0" y="78" width="1600" height="4" fill="var(--accent, #f2994a)" opacity="0.55" />
    </g>
    <g v-else>
        <rect x="56" y="548" width="992" height="7" fill="#ffd9a0" opacity="0.75" />
        <ellipse cx="552" cy="560" rx="520" ry="34" fill="url(#bd-warm)" opacity="0.48" />
        <rect x="1096" y="130" width="300" height="320" rx="6" fill="#3987e5" opacity="0.16" />
        <ellipse cx="1246" cy="470" rx="220" ry="60" fill="#3987e5" opacity="0.18" />
        <rect x="1432" y="246" width="150" height="4" fill="#ffe7bd" opacity="0.8" />
        <rect x="0" y="78" width="1600" height="4" fill="var(--accent, #f2994a)" />
    </g>
</template>
