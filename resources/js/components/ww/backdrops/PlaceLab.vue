<script setup lang="ts">
/**
 * A laboratory: science, health, technology. Pale tiles, a window on the left, a bench, and (on the right, above
 * and beside where the reporter stands) a shelf of glassware and a chart. No brand, no hazard signs, nothing that
 * says which lab or what is being studied.
 */
defineProps<{ layer: 'base' | 'lights'; ground?: string; row?: string; sunny?: boolean }>();
// the glass on the shelf: [x, kind, colour of what is in it]
const GLASS: [number, 'flask' | 'round' | 'bottle' | 'tube', string][] = [[1096, 'bottle', '#5bb6a8'], [1150, 'flask', '#e58a5e'], [1214, 'round', '#7f8fe0'], [1276, 'tube', '#f2c14e'],
    [1318, 'bottle', '#e58a5e'], [1372, 'flask', '#5bb6a8'], [1436, 'tube', '#7f8fe0'], [1478, 'round', '#f2c14e'], [1540, 'bottle', '#7f8fe0']];
</script>

<template>
    <g v-if="layer === 'base'">
        <path fill-rule="evenodd" fill="#a9bac5" d="M0,0 H1600 V900 H0 Z M132,130 H508 a12,12 0 0 1 12,12 V458 a12,12 0 0 1 -12,12 H132 a12,12 0 0 1 -12,-12 V142 a12,12 0 0 1 12,-12 Z" />
        <!-- tiles -->
        <g stroke="#98abb7" stroke-width="2">
            <path v-for="n in 19" :key="`v${n}`" :d="`M${n * 80},0 V560`" />
            <path v-for="n in 6" :key="`h${n}`" :d="`M0,${n * 80} H1600`" />
        </g>
        <rect x="120" y="130" width="400" height="340" rx="12" fill="#a9bac5" opacity="0" />
        <rect x="120" y="130" width="400" height="340" rx="12" fill="none" stroke="#9fb0bc" stroke-width="12" />
        <path d="M320,130 V470" stroke="#9fb0bc" stroke-width="8" />
        <!-- the shelf of glassware -->
        <rect x="1060" y="216" width="540" height="13" rx="3" fill="#8fa0ad" />
        <g v-for="([x, kind, c], i) in GLASS" :key="i" :transform="`translate(${x} 216)`">
            <template v-if="kind === 'flask'"><path d="M-7,-78 h14 v26 l20,46 a5,5 0 0 1 -5,6 h-44 a5,5 0 0 1 -5,-6 l20,-46 Z" fill="#f4f8fa" stroke="#a9b8c2" stroke-width="2.5" /><path d="M-15,-30 h30 l10,24 a5,5 0 0 1 -5,6 h-40 a5,5 0 0 1 -5,-6 Z" :fill="c" /></template>
            <template v-else-if="kind === 'round'"><path d="M-6,-80 h12 v28 a27,27 0 1 1 -12,0 Z" fill="#f4f8fa" stroke="#a9b8c2" stroke-width="2.5" /><path d="M-25,-22 h50 a26,26 0 0 1 -50,0 Z" :fill="c" /></template>
            <template v-else-if="kind === 'bottle'"><rect x="-16" y="-58" width="32" height="58" rx="5" :fill="c" /><rect x="-8" y="-72" width="16" height="16" rx="2" fill="#5d6b76" /><rect x="-11" y="-40" width="22" height="20" rx="2" fill="#f4f8fa" opacity="0.85" /></template>
            <template v-else><rect x="-7" y="-70" width="14" height="70" rx="7" fill="#f4f8fa" stroke="#a9b8c2" stroke-width="2.5" /><rect x="-5" y="-38" width="10" height="36" rx="5" :fill="c" /></template>
        </g>
        <!-- a chart on the wall: a molecule, as plain shapes -->
        <g transform="translate(1528 344)">
            <rect x="-64" y="-84" width="128" height="168" rx="8" fill="#f6f9fb" stroke="#a9b8c2" stroke-width="3" />
            <path d="M0,-44 L26,-29 V1 L0,16 L-26,1 V-29 Z M26,1 L44,26 M-26,1 L-44,26 M0,-44 V-66" fill="none" stroke="#5d7f97" stroke-width="5" stroke-linejoin="round" stroke-linecap="round" />
            <circle cx="44" cy="30" r="9" fill="#e58a5e" /><circle cx="-44" cy="30" r="9" fill="#5bb6a8" /><circle cy="-68" r="9" fill="#7f8fe0" />
            <path d="M-40,56 H40 M-40,68 H16" stroke="#c3ced6" stroke-width="5" stroke-linecap="round" />
        </g>
        <!-- the bench, with a microscope, a rack of tubes and a screen -->
        <rect x="0" y="560" width="1600" height="18" fill="#7f909d" />
        <rect x="0" y="578" width="1600" height="322" fill="#b7c4cd" />
        <g transform="translate(700 560)" fill="#4f5f6b"><rect x="-46" y="-12" width="92" height="12" rx="4" /><path d="M-30,-12 V-96 a26,26 0 0 1 26,-26 h20 v18 h-14 a10,10 0 0 0 -10,10 V-12 Z" /><rect x="6" y="-136" width="20" height="56" rx="4" transform="rotate(24 16 -108)" /><rect x="-8" y="-52" width="48" height="8" rx="3" /></g>
        <g transform="translate(910 560)"><rect x="-56" y="-34" width="112" height="8" rx="3" fill="#7f909d" /><rect x="-56" y="-6" width="112" height="6" rx="3" fill="#7f909d" />
            <g v-for="n in 5" :key="n" :transform="`translate(${n * 22 - 66} 0)`"><rect x="-6" y="-70" width="12" height="66" rx="6" fill="#f4f8fa" stroke="#a9b8c2" stroke-width="2" /><rect x="-4" y="-40" width="8" height="34" rx="4" :fill="['#5bb6a8', '#e58a5e', '#7f8fe0', '#f2c14e', '#5bb6a8'][n - 1]" /></g></g>
        <g transform="translate(300 560)"><rect x="-90" y="-128" width="180" height="108" rx="8" fill="#39464f" /><rect x="-80" y="-118" width="160" height="88" rx="4" fill="#1f2a33" /><path d="M-66,-56 l26,-22 22,14 28,-34 30,20 22,-10" fill="none" stroke="#5bb6a8" stroke-width="5" stroke-linejoin="round" /><rect x="-8" y="-20" width="16" height="14" fill="#39464f" /><rect x="-40" y="-8" width="80" height="8" rx="3" fill="#39464f" /></g>
    </g>
    <g v-else>
        <ellipse cx="1330" cy="70" rx="330" ry="150" fill="url(#bd-warm)" opacity="0.75" />
        <ellipse cx="480" cy="70" rx="330" ry="150" fill="url(#bd-warm)" opacity="0.61" />
        <rect x="220" y="442" width="160" height="88" rx="4" fill="#7fe0d0" opacity="0.22" />
    </g>
</template>
