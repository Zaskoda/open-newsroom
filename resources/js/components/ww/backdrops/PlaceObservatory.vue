<script setup lang="ts">
/**
 * An observatory: space, astronomy, launches, the night sky. A dome on a hill to the right, its slit open and a
 * telescope looking out, a dish beside it, the season's hills around. It is at its best in the evening edition,
 * under the stars. No agency, no mission, no named instrument.
 */
defineProps<{ layer: 'base' | 'lights'; ground?: string; row?: string; sunny?: boolean }>();
</script>

<template>
    <g v-if="layer === 'base'">
        <!-- the hill it stands on -->
        <path d="M700,640 C900,560 1040,470 1250,452 C1420,440 1520,470 1600,500 L1600,900 L700,900 Z" :fill="ground ?? '#72b257'" />
        <path d="M0,640 C300,610 560,640 800,620 C1000,604 1100,560 1250,540 L1250,900 L0,900 Z" :fill="ground ?? '#72b257'" /><path d="M0,640 C300,610 560,640 800,620 C1000,604 1100,560 1250,540 L1250,900 L0,900 Z" fill="#000" opacity="0.08" />
        <!-- a path up -->
        <path d="M520,900 C640,760 860,640 1180,470" fill="none" stroke="#e6d2a4" stroke-width="16" stroke-linecap="round" opacity="0.6" />
        <!-- the dish -->
        <g transform="translate(1530 452)"><path d="M-6,0 L-22,70 H22 L6,0 Z" fill="#8d97b8" /><g transform="rotate(-28)"><path d="M-62,-6 a62,40 0 0 0 124,0 Z" fill="#e9e4d8" /><path d="M0,-6 V-52" stroke="#8d97b8" stroke-width="5" /><circle cy="-56" r="7" fill="#c8553d" /></g></g>
        <!-- the building and the dome -->
        <rect x="1146" y="330" width="320" height="140" fill="#dcd6c8" /><rect x="1146" y="320" width="320" height="16" fill="#b9b09d" /><rect x="1430" y="336" width="36" height="134" fill="#000" opacity="0.07" />
        <path d="M1160,322 a146,146 0 0 1 292,0 Z" fill="#eef1f5" /><path d="M1306,176 a146,146 0 0 1 146,146 H1392 a86,146 0 0 0 -86,-146 Z" fill="#000" opacity="0.08" />
        <path d="M1268,322 V186 a146,146 0 0 1 76,0 V322 Z" fill="#2b3350" />
        <g transform="translate(1306 286) rotate(-38)"><rect x="-22" y="-150" width="44" height="170" rx="8" fill="#c9cfd9" /><rect x="-27" y="-166" width="54" height="26" rx="6" fill="#8d97b8" /></g>
        <rect x="1280" y="392" width="52" height="78" rx="5" fill="#5a4636" /><g fill="#7a8ba6"><rect x="1180" y="372" width="44" height="40" rx="4" /><rect x="1386" y="372" width="44" height="40" rx="4" /></g>
        <!-- a small scope on a tripod, for visitors -->
        <g transform="translate(980 590)"><path d="M0,-40 L-18,0 M0,-40 L18,0 M0,-40 V0" stroke="#5d6884" stroke-width="5" stroke-linecap="round" /><rect x="-30" y="-52" width="60" height="14" rx="5" fill="#e9e4d8" transform="rotate(-30 0 -45)" /></g>
    </g>
    <g v-else>
        <path d="M1268,322 V186 a146,146 0 0 1 76,0 V322 Z" fill="#e25555" opacity="0.28" />
        <ellipse cx="1306" cy="250" rx="110" ry="120" fill="url(#bd-warm)" opacity="0.35" />
        <g fill="#ffd27a"><rect x="1180" y="372" width="44" height="40" rx="4" /><rect x="1386" y="372" width="44" height="40" rx="4" /></g>
        <ellipse cx="1306" cy="486" rx="200" ry="22" fill="url(#bd-warm)" opacity="0.5" /><circle cx="1530" cy="402" r="5" fill="#ff6b6b" />
    </g>
</template>
