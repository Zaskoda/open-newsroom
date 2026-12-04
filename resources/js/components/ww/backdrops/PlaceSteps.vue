<script setup lang="ts">
/**
 * Government and court steps: politics, the courts, diplomacy, official statements. A stone building with a
 * colonnade and a pediment on the right (its roof line above the reporter), wide steps, a lower wing to the left.
 * Any capital, any courthouse: no flag, no crest, no inscription, no statue.
 */
defineProps<{ layer: 'base' | 'lights'; ground?: string; row?: string; sunny?: boolean }>();
const COLUMNS = [1062, 1150, 1238, 1326, 1414, 1502];
</script>

<template>
    <g v-if="layer === 'base'">
        <!-- the wing, to the left -->
        <rect x="0" y="330" width="1010" height="290" fill="#cfc7b6" /><rect x="0" y="318" width="1010" height="16" fill="#b9b09d" />
        <g fill="#8a94a6"><rect v-for="n in 11" :key="n" :x="n * 88 - 52" y="372" width="40" height="84" rx="20" /><rect v-for="n in 11" :key="`b${n}`" :x="n * 88 - 52" y="492" width="40" height="70" /></g>
        <!-- trees and lamps in front of it -->
        <g v-for="x in [150, 430, 720]" :key="x" :transform="`translate(${x} 624)`"><rect x="-6" y="-70" width="12" height="72" fill="#5a4030" /><ellipse cy="-124" rx="50" ry="64" fill="#4f9a62" /><ellipse cx="-16" cy="-108" rx="28" ry="38" fill="#5fae70" /></g>
        <g v-for="x in [290, 580, 880]" :key="x" :transform="`translate(${x} 624)`"><rect x="-4" y="-150" width="8" height="150" fill="#3a4250" /><circle cy="-160" r="13" fill="#eef1f5" /></g>
        <!-- the main building: pediment, entablature, columns -->
        <rect x="1020" y="250" width="580" height="290" fill="#b9b09d" />
        <path d="M996,222 L1300,96 L1604,222 Z" fill="#e2dccf" /><path d="M1070,208 L1300,116 L1530,208 Z" fill="#cfc7b6" />
        <rect x="1000" y="216" width="600" height="38" fill="#ebe6da" /><rect x="1000" y="216" width="600" height="8" fill="#b9b09d" />
        <g v-for="x in COLUMNS" :key="x"><rect :x="x - 22" y="254" width="44" height="14" fill="#ebe6da" /><rect :x="x - 17" y="268" width="34" height="254" fill="#e2dccf" /><rect :x="x + 6" y="268" width="11" height="254" fill="#000" opacity="0.07" /><rect :x="x - 23" y="522" width="46" height="16" fill="#ebe6da" /></g>
        <rect x="1250" y="372" width="100" height="166" rx="6" fill="#5a4636" /><path d="M1300,372 V538" stroke="#3f3026" stroke-width="5" />
        <!-- the steps -->
        <g v-for="n in 6" :key="n"><rect :x="1010 - n * 22" :y="524 + n * 17" :width="590 + n * 22" height="18" :fill="n % 2 ? '#d6cfc0' : '#c6beac'" /></g>
        <rect x="0" y="620" width="1600" height="280" fill="#9a968c" /><rect x="0" y="620" width="1600" height="10" fill="#b5b0a4" />
    </g>
    <g v-else>
        <rect x="1040" y="268" width="520" height="254" fill="url(#bd-warm)" opacity="0.5" />
        <rect x="1254" y="376" width="92" height="162" rx="5" fill="#ffd27a" opacity="0.55" />
        <g v-for="x in COLUMNS" :key="x"><ellipse :cx="x" cy="500" rx="26" ry="60" fill="url(#bd-warm)" opacity="0.5" /></g>
        <g v-for="x in [290, 580, 880]" :key="x"><circle :cx="x" cy="464" r="13" fill="#fff1c9" /><circle :cx="x" cy="464" r="80" fill="url(#bd-warm)" opacity="0.6" /></g>
        <g fill="#ffd27a"><rect v-for="n in [2, 3, 6, 9]" :key="n" :x="n * 88 - 52" y="372" width="40" height="84" rx="20" opacity="0.8" /></g>
    </g>
</template>
