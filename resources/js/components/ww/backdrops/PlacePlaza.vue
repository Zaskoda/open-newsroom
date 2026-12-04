<script setup lang="ts">
/**
 * The home-town plaza: local news, "closer to home". A square with an arcade of arches, a clock tower on the right
 * (above the reporter), palms, a bandstand and benches. It is the one place allowed a sense of where home is (warm
 * walls, palms), but it is no real square: no church, no monument, no name. Because it is here, it shows the local
 * weather, and it takes bunting for local celebrations.
 */
defineProps<{ layer: 'base' | 'lights'; ground?: string; row?: string; sunny?: boolean }>();
</script>

<template>
    <g v-if="layer === 'base'">
        <!-- the arcade along the back -->
        <rect x="0" y="296" width="1340" height="330" fill="#e7bd6a" /><rect x="0" y="282" width="1340" height="18" fill="#f6efe0" /><rect x="0" y="430" width="1340" height="10" fill="#f6efe0" />
        <g fill="#7a8ba6"><rect v-for="n in 12" :key="n" :x="n * 110 - 76" y="330" width="46" height="74" rx="6" /></g>
        <g v-for="n in 12" :key="`a${n}`"><path :d="`M${n * 110 - 96},626 V514 a43,43 0 0 1 86,0 V626 Z`" fill="#5d4a3a" /><path :d="`M${n * 110 - 96},626 V514 a43,43 0 0 1 86,0 V626`" fill="none" stroke="#f6efe0" stroke-width="8" /></g>
        <!-- the clock tower -->
        <rect x="1352" y="170" width="150" height="456" fill="#dcae58" /><rect x="1340" y="160" width="174" height="16" fill="#f6efe0" /><rect x="1340" y="330" width="174" height="12" fill="#f6efe0" />
        <path d="M1364,160 a63,56 0 0 1 126,0 Z" fill="#c8553d" /><rect x="1421" y="74" width="12" height="34" fill="#8d97b8" />
        <circle cx="1427" cy="252" r="44" fill="#f6efe0" stroke="#5d4a3a" stroke-width="6" /><path d="M1427,252 V222 M1427,252 L1448,262" stroke="#3a2f2c" stroke-width="6" stroke-linecap="round" />
        <path d="M1398,626 V480 a29,29 0 0 1 58,0 V626 Z" fill="#5d4a3a" /><rect x="1408" y="372" width="38" height="60" rx="19" fill="#7a8ba6" />
        <rect x="1502" y="350" width="98" height="276" fill="#d99a8a" /><rect x="1502" y="340" width="98" height="14" fill="#f6efe0" /><g fill="#7a8ba6"><rect x="1524" y="384" width="34" height="56" rx="4" /><rect x="1524" y="480" width="34" height="56" rx="4" /></g>
        <!-- the bandstand -->
        <g transform="translate(420 626)"><rect x="-86" y="-34" width="172" height="34" fill="#f6efe0" /><g stroke="#f6efe0" stroke-width="7"><path d="M-74,-34 V-130 M-26,-34 V-130 M26,-34 V-130 M74,-34 V-130" /></g><path d="M-104,-130 L0,-196 L104,-130 Z" fill="#c8553d" /><circle cy="-202" r="8" fill="#e3b23c" /></g>
        <!-- palms -->
        <g v-for="([x, h]) in [[150, 300], [760, 340], [1130, 280]]" :key="x" :transform="`translate(${x} 630)`">
            <path :d="`M-8,0 Q6,${-h / 2} -2,${-h} L10,${-h} Q18,${-h / 2} 8,0 Z`" fill="#8a6a4a" />
            <g :transform="`translate(4 ${-h})`" fill="#3f9a5e"><path v-for="a in [-150, -110, -70, -30, 10, 50]" :key="a" d="M0,0 Q52,-34 104,4 Q50,-8 0,0 Z" :transform="`rotate(${a})`" /></g>
        </g>
        <!-- paving, benches -->
        <rect x="0" y="622" width="1600" height="278" fill="#cdb79a" /><g stroke="#b9a384" stroke-width="3"><path d="M0,680 H1600 M0,760 H1600 M-200,900 L500,622 M400,900 L800,622 M1200,900 L1000,622 M1900,900 L1300,622" /></g>
        <g v-for="x in [610, 960]" :key="x" :transform="`translate(${x} 650)`"><rect x="-50" y="-22" width="100" height="8" rx="3" fill="#5a4030" /><rect x="-50" y="-40" width="100" height="8" rx="3" fill="#5a4030" /><path d="M-40,-14 V4 M40,-14 V4" stroke="#3a4250" stroke-width="6" /></g>
    </g>
    <g v-else>
        <g v-for="n in 12" :key="n"><path :d="`M${n * 110 - 92},626 V514 a39,39 0 0 1 78,0 V626 Z`" fill="#ffd27a" :opacity="n % 3 ? 0.5 : 0.2" /></g>
        <g fill="#ffd27a"><rect v-for="n in [2, 5, 6, 9, 11]" :key="n" :x="n * 110 - 76" y="330" width="46" height="74" rx="6" opacity="0.85" /></g>
        <circle cx="1427" cy="252" r="44" fill="#fff1c9" opacity="0.9" /><path d="M1427,252 V222 M1427,252 L1448,262" stroke="#3a2f2c" stroke-width="6" stroke-linecap="round" /><circle cx="1427" cy="252" r="120" fill="url(#bd-warm)" opacity="0.6" />
        <ellipse cx="660" cy="640" rx="700" ry="40" fill="url(#bd-warm)" opacity="0.5" />
        <ellipse cx="420" cy="520" rx="130" ry="110" fill="url(#bd-warm)" opacity="0.5" />
    </g>
</template>
