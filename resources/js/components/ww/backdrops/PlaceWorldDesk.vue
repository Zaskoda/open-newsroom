<script setup lang="ts">
/**
 * The world desk: where a story is told from when it should have no scene of its own (war, disaster) and the
 * home of the world and Americas reporters. A dim newsroom wall with a map of the world in plain shapes and a row
 * of clocks on the right, above the reporter. The map marks nothing: no pins, no borders, no highlighted country.
 */
defineProps<{ layer: 'base' | 'lights'; ground?: string; row?: string; sunny?: boolean }>();
// the continents in a few straight strokes: enough to read as "the world", too little to argue with
const LAND = ['M130,213 L198,200 L319,194 L373,222 L427,255 L373,296 L354,324 L314,343 L292,332 L260,304 L238,260 L171,233 Z', 'M359,365 L413,365 L481,409 L467,453 L419,497 L386,541 L373,503 L386,442 L357,406 Z', 'M548,293 L551,271 L575,255 L562,233 L602,227 L642,200 L683,211 L683,260 L650,282 L615,288 Z', 'M529,351 L548,304 L602,291 L661,307 L691,362 L712,362 L683,406 L669,462 L629,489 L607,442 L597,382 L553,379 Z', 'M683,260 L683,211 L764,191 L871,183 L1033,205 L1006,233 L952,255 L920,293 L898,332 L858,365 L839,371 L818,332 L785,371 L764,332 L729,324 L696,357 L669,307 L650,282 Z', 'M882,453 L925,426 L958,423 L987,467 L968,497 L928,481 L888,486 Z'];
const CLOCKS = [1150, 1270, 1390, 1510];
const hands = [[-40, 100], [60, 200], [150, 320], [250, 30]];
</script>

<template>
    <g v-if="layer === 'base'">
        <rect width="1600" height="900" fill="#1d2438" /><rect width="1600" height="900" fill="url(#bd-room)" />
        <!-- the map wall -->
        <rect x="70" y="150" width="1010" height="430" rx="16" fill="#151b2c" stroke="#333d5a" stroke-width="5" />
        <g stroke="#232c44" stroke-width="2"><path v-for="n in 9" :key="n" :d="`M${70 + n * 101},150 V580`" /><path v-for="n in 4" :key="`h${n}`" :d="`M70,${150 + n * 86} H1080`" /></g>
        <path v-for="(d, i) in LAND" :key="i" :d="d" fill="#3c5a86" stroke="#3c5a86" stroke-width="10" stroke-linejoin="round" opacity="0.9" />
        <!-- the clocks: four cities' time, unnamed -->
        <g v-for="(x, i) in CLOCKS" :key="x" :transform="`translate(${x} 150)`">
            <circle r="46" fill="#e9e4d8" stroke="#333d5a" stroke-width="6" /><g stroke="#8a8f9c" stroke-width="3"><path v-for="n in 12" :key="n" d="M0,-36 V-30" :transform="`rotate(${n * 30})`" /></g>
            <path d="M0,0 V-22" stroke="#1d2438" stroke-width="6" stroke-linecap="round" :transform="`rotate(${hands[i][0]})`" /><path d="M0,0 V-32" stroke="#1d2438" stroke-width="4" stroke-linecap="round" :transform="`rotate(${hands[i][1]})`" /><circle r="4" fill="#c8553d" />
            <rect x="-30" y="58" width="60" height="9" rx="4" fill="#333d5a" />
        </g>
        <!-- a wall panel under the clocks, and shelves of binders -->
        <rect x="1110" y="248" width="490" height="12" rx="3" fill="#333d5a" />
        <g v-for="n in 14" :key="n"><rect :x="1120 + n * 31" :y="[278, 290, 284][n % 3]" width="22" :height="[102, 90, 96][n % 3]" rx="3" :fill="['#46527c', '#5a4a6e', '#3f6a78', '#6e5a4a'][n % 4]" /></g>
        <rect x="1110" y="380" width="490" height="12" rx="3" fill="#333d5a" />
        <!-- the desk -->
        <rect x="0" y="592" width="1600" height="16" fill="#3a4560" /><rect x="0" y="608" width="1600" height="292" fill="#262f47" />
        <g v-for="x in [240, 620]" :key="x" :transform="`translate(${x} 664) scale(0.8)`"><rect x="-96" y="-150" width="192" height="122" rx="8" fill="#0d1220" stroke="#3a4560" stroke-width="5" /><rect x="-76" y="-130" width="110" height="8" rx="3" fill="#5fb6ff" opacity="0.7" /><rect x="-76" y="-110" width="150" height="8" rx="3" fill="#8d97b8" opacity="0.7" /><rect x="-76" y="-90" width="90" height="8" rx="3" fill="#8d97b8" opacity="0.7" /><rect x="-9" y="-28" width="18" height="20" fill="#3a4560" /><rect x="-48" y="-10" width="96" height="10" rx="4" fill="#3a4560" /></g>
    </g>
    <g v-else>
        <rect x="70" y="150" width="1010" height="430" rx="16" fill="#5fb6ff" opacity="0.07" />
        <ellipse cx="575" cy="365" rx="620" ry="300" fill="url(#bd-cool)" opacity="0.3" />
        <g v-for="x in CLOCKS" :key="x"><circle :cx="x" cy="150" r="90" fill="url(#bd-warm)" opacity="0.4" /></g>
        <ellipse cx="1350" cy="60" rx="320" ry="110" fill="url(#bd-warm)" opacity="0.4" />
    </g>
</template>
