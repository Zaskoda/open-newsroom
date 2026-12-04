<script setup lang="ts">
/**
 * A coast: the sea's state, storms and flooding, climate, the shore. Open water to the horizon, a beach, rocks,
 * and a lighthouse on a headland to the right, tall above the reporter. When the sun is out a small sailing boat
 * is on the water; at night the lighthouse is lit. Any coast: no palms or pines to say which sea.
 */
defineProps<{ layer: 'base' | 'lights'; ground?: string; row?: string; sunny?: boolean }>();
</script>

<template>
    <g v-if="layer === 'base'">
        <rect y="480" width="1600" height="420" fill="url(#bd-sea)" />
        <g stroke="#ffffff" stroke-width="3" stroke-linecap="round" opacity="0.3"><path d="M120,516 h80 M380,540 h120 M700,512 h70 M940,548 h110 M250,584 h90 M610,590 h120 M1080,520 h60" /></g>
        <!-- a sail, when the sun is out -->
        <g v-if="sunny" transform="translate(520 500)"><path d="M-46,0 H46 L32,18 H-32 Z" fill="#f3ece0" /><path d="M-4,-4 V-96 L-52,-10 Z" fill="#ffffff" /><path d="M4,-4 V-82 L40,-10 Z" fill="#e25555" /><path d="M0,0 V-100" stroke="#5a4030" stroke-width="4" /></g>
        <!-- the beach, and the surf along it -->
        <path d="M0,640 C300,596 620,628 900,612 C1100,600 1220,590 1320,560 L1600,560 L1600,900 L0,900 Z" fill="#e6d2a4" />
        <path d="M0,640 C300,596 620,628 900,612 C1100,600 1220,590 1320,560" fill="none" stroke="#ffffff" stroke-width="12" stroke-linecap="round" opacity="0.75" />
        <!-- the headland and its rocks -->
        <path d="M1180,620 C1220,520 1300,470 1400,462 C1500,456 1560,470 1600,480 L1600,900 L1180,900 Z" fill="#7d8a72" />
        <path d="M1180,620 C1220,520 1300,470 1400,462 C1500,456 1560,470 1600,480 L1600,520 C1500,500 1340,500 1250,600 Z" fill="#93a184" />
        <g fill="#6b6f78"><path d="M1090,640 q20,-40 60,-30 q30,10 30,40 Z" /><path d="M1010,650 q14,-24 40,-18 q18,6 18,24 Z" /><path d="M930,642 q10,-16 28,-12 q12,4 12,16 Z" /></g>
        <!-- the lighthouse -->
        <path d="M1352,470 L1372,190 H1428 L1448,470 Z" fill="#f3ece0" /><path d="M1360,372 L1366,290 H1434 L1440,372 Z" fill="#d94a4a" />
        <path d="M1428,190 L1448,470 H1420 L1412,190 Z" fill="#000" opacity="0.07" />
        <rect x="1362" y="176" width="76" height="16" rx="3" fill="#3a4250" /><rect x="1376" y="128" width="48" height="50" fill="#bfe0f2" stroke="#3a4250" stroke-width="5" /><path d="M1366,130 L1400,96 L1434,130 Z" fill="#d94a4a" />
        <rect x="1390" y="420" width="20" height="50" rx="10" fill="#5a4636" /><rect x="1392" y="230" width="16" height="24" rx="3" fill="#5d6b7a" />
        <rect x="1460" y="420" width="96" height="50" fill="#f3ece0" /><path d="M1452,424 L1508,388 L1564,424 Z" fill="#d94a4a" /><rect x="1496" y="436" width="22" height="34" fill="#5d6b7a" />
        <path d="M640,250 q14,-14 26,0 q12,-14 26,0 M820,320 q10,-10 18,0 q8,-10 18,0" fill="none" stroke="#eef1f5" stroke-width="4" stroke-linecap="round" opacity="0.8" />
    </g>
    <g v-else>
        <path d="M1400,152 L560,60 L560,250 Z" fill="#fff1c9" opacity="0.13" />
        <rect x="1378" y="130" width="44" height="46" fill="#fff1c9" /><circle cx="1400" cy="152" r="110" fill="url(#bd-warm)" opacity="0.8" />
        <rect x="1496" y="436" width="22" height="34" fill="#ffd27a" /><ellipse cx="1508" cy="486" rx="70" ry="16" fill="url(#bd-warm)" opacity="0.6" />
    </g>
</template>
