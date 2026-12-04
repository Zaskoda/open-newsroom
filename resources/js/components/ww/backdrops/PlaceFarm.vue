<script setup lang="ts">
/**
 * A farm: agriculture, food, the food chain. A barn, a silo and a wind pump on the right (tall, so they show
 * above and beside the reporter), fields, a fence and bales on the left. The fields take the season's colour
 * (`ground`, from the backdrop). Any farm, anywhere: no crop or animal that would place it.
 * When the sun is out (`sunny`: by day, and not under rain, snow, fog or a storm) the red tractor is out in the field.
 */
defineProps<{ layer: 'base' | 'lights'; ground?: string; row?: string; sunny?: boolean }>();
</script>

<template>
    <g v-if="layer === 'base'">
        <!-- the field, and its rows -->
        <path d="M0,596 C400,566 1200,574 1600,596 L1600,900 L0,900 Z" :fill="ground ?? '#8ed07d'" />
        <g fill="none" :stroke="row ?? '#5fa873'" stroke-width="5" opacity="0.55">
            <path d="M-40,660 C300,612 700,606 1020,600 M-40,720 C320,640 720,622 1040,606 M-40,800 C360,676 760,640 1060,612 M120,900 C440,720 800,660 1080,620" />
        </g>
        <!-- a tree, a fence, bales -->
        <g transform="translate(150 600)"><rect x="-8" y="-70" width="16" height="74" fill="#6b4a3a" /><circle cy="-128" r="70" fill="#4f9a62" /><circle cx="-34" cy="-104" r="42" fill="#5fae70" /><circle cx="36" cy="-110" r="46" fill="#458c58" /></g>
        <g stroke="#e9e1d0" stroke-width="7" stroke-linecap="round"><path d="M300,566 H1010 M300,588 H1010" /><path v-for="n in 9" :key="n" :d="`M${220 + n * 80},552 V606`" /></g>
        <g fill="#e2bd62"><ellipse cx="470" cy="612" rx="40" ry="30" /><ellipse cx="560" cy="618" rx="34" ry="26" /></g>
        <g fill="none" stroke="#c79c44" stroke-width="4"><ellipse cx="470" cy="612" rx="22" ry="16" /><ellipse cx="560" cy="618" rx="18" ry="13" /></g>
        <!-- the red tractor: out when the sun is -->
        <g v-if="sunny" transform="translate(790 618)">
            <ellipse cx="-6" cy="2" rx="118" ry="9" fill="#000" opacity="0.16" />
            <rect x="-22" y="-176" width="7" height="50" rx="3" fill="#4a4f58" />
            <path d="M-112,-92 a12,12 0 0 1 12,-12 H2 V-52 H-112 Z" fill="#d23b2f" />
            <path d="M-112,-70 H2" stroke="#a92c24" stroke-width="5" />
            <rect x="-112" y="-96" width="12" height="30" rx="3" fill="#3a3f48" />
            <path d="M2,-168 H70 a8,8 0 0 1 8,8 V-52 H2 Z" fill="#d23b2f" />
            <path d="M12,-156 H66 V-108 H12 Z" fill="#bfe0f2" />
            <rect x="-6" y="-176" width="92" height="10" rx="5" fill="#a92c24" />
            <path d="M-4,-58 a56,56 0 0 1 104,0 Z" fill="#a92c24" />
            <circle cx="48" cy="-44" r="46" fill="#2b2f36" /><circle cx="48" cy="-44" r="24" fill="#e3b23c" /><circle cx="48" cy="-44" r="8" fill="#2b2f36" />
            <circle cx="-78" cy="-26" r="27" fill="#2b2f36" /><circle cx="-78" cy="-26" r="13" fill="#e3b23c" /><circle cx="-78" cy="-26" r="5" fill="#2b2f36" />
        </g>
        <!-- the barn -->
        <rect x="1060" y="398" width="280" height="226" fill="#b8473a" />
        <path d="M1036,404 L1088,270 L1200,178 L1312,270 L1364,404 Z" fill="#7c2f2a" />
        <path d="M1060,404 L1102,284 L1200,204 L1298,284 L1340,404 Z" fill="#c5503f" />
        <g fill="none" stroke="#f3ece0" stroke-width="7" stroke-linejoin="round"><rect x="1150" y="478" width="100" height="146" /><path d="M1150,478 L1250,624 M1250,478 L1150,624" /><rect x="1178" y="286" width="44" height="52" /></g>
        <rect x="1181" y="289" width="38" height="46" fill="#3a2a2a" />
        <!-- the silo -->
        <rect x="1378" y="196" width="92" height="428" fill="#cfd6dc" />
        <path d="M1378,196 a46,36 0 0 1 92,0 Z" fill="#9aa6b1" />
        <path d="M1378,290 H1470 M1378,384 H1470 M1378,478 H1470 M1378,572 H1470" stroke="#aab4bd" stroke-width="5" />
        <rect x="1448" y="196" width="22" height="428" fill="#000" opacity="0.08" />
        <!-- the wind pump -->
        <g stroke="#6b737c" stroke-width="6" stroke-linecap="round" fill="none"><path d="M1546,226 L1512,624 M1546,226 L1580,624 M1522,500 L1570,500 M1530,390 L1562,390 M1524,500 L1568,390 M1568,500 L1532,390" /></g>
        <g transform="translate(1546 218)"><g stroke="#8b949d" stroke-width="12" stroke-linecap="butt"><path v-for="n in 10" :key="n" d="M0,-14 V-52" :transform="`rotate(${n * 36})`" /></g><circle r="10" fill="#6b737c" /><path d="M8,0 L62,-14 L62,14 Z" fill="#b8473a" /></g>
    </g>
    <g v-else>
        <rect x="1181" y="289" width="38" height="46" fill="#ffd27a" />
        <ellipse cx="1200" cy="312" rx="70" ry="70" fill="url(#bd-warm)" opacity="0.68" />
        <rect x="1154" y="482" width="92" height="142" fill="#ffd27a" opacity="0.4" />
        <ellipse cx="1200" cy="640" rx="170" ry="34" fill="url(#bd-warm)" opacity="0.75" />
    </g>
</template>
