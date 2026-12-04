<script setup lang="ts">
/**
 * A decoration, drawn at its slot. The slot is its foot: [x, y, scale] in the place's coordinates (a garland's is
 * the left end of the line it hangs along; the sky's is the middle of where fireworks burst).
 * Small, flat and quiet: these sit in the background of a news programme.
 */
import { computed } from 'vue';
import type { Decoration } from '@/lib/backdrops';

const props = defineProps<{ decoration: Decoration; at: [number, number, number]; span?: number }>();
const span = computed(() => props.span ?? 964);
// a garland: pennants (or lamps) along a shallow curve, in swags
const hung = computed(() => {
    const n = props.decoration.art === 'lights' ? 34 : 24;
    const colors = props.decoration.colors ?? ['#e25555', '#f2c14e', '#5fb6ff', '#5fe08a'];
    return Array.from({ length: n }, (_, i) => {
        const t = (i + 0.5) / n;
        return { x: t * span.value, y: 26 * Math.abs(Math.sin(t * Math.PI * 4)), c: colors[i % colors.length] };
    });
});
const swag = computed(() => [0, 1, 2, 3].map((k) => { const w = span.value / 4; return `M${k * w},0 Q${k * w + w / 2},56 ${(k + 1) * w},0`; }).join(' '));
const tint = computed(() => props.decoration.colors?.[0] ?? '#c92f45');
// lanterns: fewer and larger than pennants, hung at the low points and between
const lanterns = computed(() => {
    const colors = props.decoration.colors ?? ['#d63a2f', '#e8b230'];
    const n = 9;
    return Array.from({ length: n }, (_, i) => { const t = (i + 0.5) / n; return { x: t * span.value, y: 26 * Math.abs(Math.sin(t * Math.PI * 4)), c: colors[i % colors.length] }; });
});
const EGGS: [number, number, string, number][] = [[-28, -38, '#f2a7b8', -14], [-4, -44, '#9ad0e6', 6], [22, -40, '#f4d06f', 16], [-14, -30, '#b9e0a8', -4], [10, -30, '#c9a8e6', 8]];
const BURSTS: [number, number, number, string][] = [[-190, 10, 1, '#ffd27a'], [40, -60, 1.3, '#ff8fa3'], [250, 30, 0.9, '#8fd3ff']];
</script>

<template>
    <g :transform="`translate(${at[0]} ${at[1]}) scale(${at[2]})`">
        <!-- a Christmas tree -->
        <g v-if="decoration.art === 'tree'">
            <rect x="-11" y="-30" width="22" height="34" fill="#6b4a3a" />
            <path d="M0,-372 L62,-250 H34 L84,-150 H46 L104,-28 H-104 L-46,-150 H-84 L-34,-250 H-62 Z" fill="#2f7a4a" />
            <path d="M0,-372 L20,-332 Q0,-322 -20,-332 Z M-58,-200 Q0,-176 58,-200 M-80,-96 Q0,-64 80,-96" fill="none" stroke="#f2c14e" stroke-width="5" stroke-linecap="round" opacity="0.9" />
            <g><circle cx="-26" cy="-232" r="8" fill="#e25555" /><circle cx="22" cy="-176" r="8" fill="#5fb6ff" /><circle cx="-40" cy="-130" r="8" fill="#f2c14e" /><circle cx="44" cy="-92" r="8" fill="#e25555" /><circle cx="-8" cy="-70" r="8" fill="#5fb6ff" /><circle cx="6" cy="-286" r="7" fill="#f2c14e" /><circle cx="-64" cy="-56" r="8" fill="#e25555" /><circle cx="70" cy="-48" r="8" fill="#f2c14e" /></g>
            <path d="M0,-410 l9,22 24,2 -18,15 6,23 -21,-13 -21,13 6,-23 -18,-15 24,-2 Z" fill="#ffd95a" />
        </g>
        <!-- flowers in a vase: roses by default, poppies as a variant; the colour is the decoration's -->
        <g v-else-if="decoration.art === 'flowers'">
            <path d="M-4,-40 Q-22,-74 -26,-104 M0,-40 Q2,-84 4,-122 M4,-40 Q24,-70 30,-98" fill="none" stroke="#4f9a62" stroke-width="4" stroke-linecap="round" />
            <path d="M-14,-66 q-14,-2 -18,-14 q14,0 18,14 Z M14,-72 q14,-4 16,-16 q-14,2 -16,16 Z" fill="#4f9a62" />
            <g v-for="([x, y]) in [[-26, -108], [4, -128], [30, -102]]" :key="x" :transform="`translate(${x} ${y})`">
                <template v-if="decoration.variant === 'poppy'"><circle cx="-7" cy="-4" r="10" :fill="tint" /><circle cx="7" cy="-4" r="10" :fill="tint" /><circle cx="-6" cy="6" r="10" :fill="tint" /><circle cx="6" cy="6" r="10" :fill="tint" /><circle r="5" fill="#2b2f36" /></template>
                <template v-else><circle r="15" :fill="tint" /><path d="M-8,-2 a8,8 0 0 1 16,0 a8,8 0 0 1 -8,8 a4,4 0 0 1 0,-8" fill="none" stroke="#000" stroke-opacity="0.3" stroke-width="3" stroke-linecap="round" /></template>
            </g>
            <path d="M-17,-44 H17 L22,-4 a5,5 0 0 1 -5,4 H-17 a5,5 0 0 1 -5,-4 Z" fill="#b9d6e6" /><path d="M-16,-30 H16 L20,-4 a4,4 0 0 1 -4,3 H-16 a4,4 0 0 1 -4,-3 Z" fill="#8fbdd6" opacity="0.8" />
        </g>
        <!-- pumpkins -->
        <g v-else-if="decoration.art === 'pumpkins'">
            <g transform="translate(-22 0)"><rect x="-4" y="-66" width="8" height="14" rx="3" fill="#5a7a3a" /><ellipse cy="-28" rx="34" ry="28" fill="#e9862c" /><ellipse cy="-28" rx="17" ry="28" fill="#f29a3e" /><path d="M0,-56 V0" stroke="#c96a1c" stroke-width="3" /></g>
            <g transform="translate(34 0)"><rect x="-3" y="-44" width="6" height="10" rx="2" fill="#5a7a3a" /><ellipse cy="-18" rx="23" ry="18" fill="#d9772a" /><ellipse cy="-18" rx="11" ry="18" fill="#e9862c" /></g>
        </g>
        <!-- marigolds and a candle -->
        <g v-else-if="decoration.art === 'marigolds'">
            <rect x="-8" y="-72" width="16" height="72" rx="3" fill="#f3ece0" /><path d="M0,-104 q12,16 0,30 q-12,-14 0,-30 Z" fill="#ffc24a" /><path d="M0,-74 V-80" stroke="#3a2a2a" stroke-width="3" />
            <g v-for="([x, y, r]) in [[-46, -20, 20], [-74, -12, 14], [42, -22, 21], [70, -12, 14], [-22, -10, 12], [22, -10, 12]]" :key="x" :transform="`translate(${x} ${y})`">
                <circle :r="r" fill="#f08a2c" /><circle :r="r * 0.62" fill="#f6a93a" /><circle :r="r * 0.28" fill="#d96a1c" />
            </g>
        </g>
        <!-- bunting / papel picado: pennants on a line -->
        <g v-else-if="decoration.art === 'bunting'">
            <path :d="swag" fill="none" stroke="#e9e4d8" stroke-width="3" opacity="0.9" />
            <path v-for="(p, i) in hung" :key="i" :d="`M${p.x - 15},${p.y + 2} h30 l-15,36 Z`" :fill="p.c" />
        </g>
        <!-- a string of lights on a green garland -->
        <g v-else-if="decoration.art === 'lights'">
            <path :d="swag" fill="none" stroke="#2f7a4a" stroke-width="13" stroke-linecap="round" />
            <g v-for="(p, i) in hung" :key="i"><circle :cx="p.x" :cy="p.y + 10" r="15" :fill="p.c" opacity="0.22" /><circle :cx="p.x" :cy="p.y + 10" r="6.5" :fill="p.c" /></g>
        </g>
        <!-- paper lanterns on a line: round, or tall with a pointed cap ('fanous') -->
        <g v-else-if="decoration.art === 'lanterns'">
            <path :d="swag" fill="none" stroke="#e9e4d8" stroke-width="3" opacity="0.9" />
            <g v-for="(p, i) in lanterns" :key="i" :transform="`translate(${p.x} ${p.y + 4})`">
                <path d="M0,0 V12" stroke="#e9e4d8" stroke-width="2.5" />
                <template v-if="decoration.variant === 'fanous'">
                    <path d="M0,10 L14,26 H-14 Z" fill="#c9a23a" /><rect x="-13" y="26" width="26" height="40" rx="3" :fill="p.c" /><path d="M-5,26 V66 M5,26 V66" stroke="#c9a23a" stroke-width="2.5" /><rect x="-15" y="64" width="30" height="7" rx="2" fill="#c9a23a" />
                    <rect x="-9" y="32" width="18" height="28" rx="2" fill="#ffe7a6" opacity="0.45" />
                </template>
                <template v-else>
                    <rect x="-9" y="10" width="18" height="6" rx="2" fill="#c9a23a" /><ellipse cy="38" rx="25" ry="23" :fill="p.c" /><path d="M-12,18 Q-20,38 -12,58 M0,15 V61 M12,18 Q20,38 12,58" fill="none" stroke="#000" stroke-opacity="0.16" stroke-width="2.5" />
                    <ellipse cy="38" rx="11" ry="14" fill="#ffe7a6" opacity="0.35" /><rect x="-9" y="59" width="18" height="6" rx="2" fill="#c9a23a" /><path d="M0,65 V80" stroke="#c9a23a" stroke-width="3" />
                </template>
            </g>
        </g>
        <!-- a row of small lights on the ledge: low holders and flames (how many is the decoration's) -->
        <g v-else-if="decoration.art === 'candles'">
            <g v-for="n in (decoration.count ?? 5)" :key="n" :transform="`translate(${(n - ((decoration.count ?? 5) + 1) / 2) * 30} 0)`">
                <circle cy="-30" r="20" fill="#ffc24a" opacity="0.16" />
                <path d="M-12,-12 H12 L9,0 H-9 Z" fill="#c98a5b" /><rect x="-13" y="-15" width="26" height="5" rx="2" fill="#a86a3e" />
                <path d="M0,-42 q9,12 0,24 q-9,-12 0,-24 Z" fill="#ffc24a" /><path d="M0,-32 q4,6 0,12 q-4,-6 0,-12 Z" fill="#fff1c9" />
            </g>
        </g>
        <!-- a bowl: of eggs, of fruit, of sprouts -->
        <g v-else-if="decoration.art === 'bowl'">
            <template v-if="decoration.variant === 'sprouts'">
                <g stroke="#5fa873" stroke-width="4" stroke-linecap="round"><path v-for="n in 13" :key="n" :d="`M${n * 7 - 49},-26 Q${n * 7 - 49 + (n % 3 - 1) * 5},-52 ${n * 7 - 49 + (n % 3 - 1) * 9},${-66 - (n % 4) * 5}`" fill="none" /></g>
                <path d="M-40,-30 q40,10 80,0" fill="none" stroke="#d94a4a" stroke-width="5" />
            </template>
            <template v-else-if="decoration.variant === 'fruit'">
                <circle cx="-22" cy="-38" r="17" fill="#d94a4a" /><circle cx="14" cy="-42" r="18" fill="#f08a2c" /><circle cx="36" cy="-32" r="13" fill="#8a5bd6" /><circle cx="-2" cy="-30" r="14" fill="#e8b230" />
                <path d="M-22,-55 q4,-10 12,-10" fill="none" stroke="#4f9a62" stroke-width="4" stroke-linecap="round" />
            </template>
            <template v-else>
                <ellipse v-for="([x, y, c, r]) in EGGS" :key="x" :cx="x" :cy="y" rx="12" ry="16" :fill="c" :transform="`rotate(${r} ${x} ${y})`" />
            </template>
            <path d="M-52,-30 H52 a52,34 0 0 1 -104,0 Z" fill="#e9e4d8" /><path d="M-52,-30 H52" stroke="#c9c2b2" stroke-width="5" /><rect x="-20" y="-2" width="40" height="5" rx="2" fill="#c9c2b2" />
        </g>
        <!-- something hung in the window on a thread: a star, a heart, a shamrock -->
        <g v-else-if="decoration.art === 'hanging'">
            <path d="M0,0 V58" stroke="#e9e4d8" stroke-width="2.5" opacity="0.9" />
            <g transform="translate(0 96)">
                <template v-if="decoration.variant === 'heart'"><path d="M0,34 C-46,2 -40,-34 -14,-34 C-4,-34 0,-26 0,-20 C0,-26 4,-34 14,-34 C40,-34 46,2 0,34 Z" fill="#e0496a" /><path d="M-24,-14 q4,-10 14,-10" fill="none" stroke="#fff" stroke-opacity="0.5" stroke-width="5" stroke-linecap="round" /></template>
                <template v-else-if="decoration.variant === 'shamrock'"><path d="M0,10 V44" stroke="#2f7a4a" stroke-width="6" stroke-linecap="round" /><circle cy="-20" r="20" fill="#3f9e5b" /><circle cx="-20" cy="6" r="20" fill="#3f9e5b" /><circle cx="20" cy="6" r="20" fill="#3f9e5b" /><circle r="10" fill="#3f9e5b" /></template>
                <template v-else><circle r="46" fill="#ffd95a" opacity="0.18" /><path d="M0,-40 l11,26 28,3 -21,18 7,28 -25,-15 -25,15 7,-28 -21,-18 28,-3 Z" fill="#ffd95a" /></template>
            </g>
        </g>
        <!-- it is raining: a wet umbrella on the stand by the door -->
        <g v-else-if="decoration.art === 'umbrella'">
            <ellipse cx="6" cy="2" rx="46" ry="7" fill="#7fb6e6" opacity="0.35" />
            <path d="M-22,0 H22 M0,0 V-392 M-20,-392 H20" stroke="#8d97b8" stroke-width="7" stroke-linecap="round" fill="none" />
            <path d="M0,-360 H26 M0,-330 H-26" stroke="#8d97b8" stroke-width="6" stroke-linecap="round" />
            <g transform="translate(26 -360)">
                <path d="M0,0 v-14 a9,9 0 0 0 -18,0" fill="none" stroke="#5a4030" stroke-width="6" stroke-linecap="round" />
                <path d="M-9,8 H9 L5,150 a5,7 0 0 1 -10,0 Z" fill="#3f8fd6" /><path d="M0,8 V152" stroke="#2f6fb0" stroke-width="3" /><path d="M-8,60 q8,6 16,0" fill="none" stroke="#2f6fb0" stroke-width="4" />
                <path d="M0,152 V172" stroke="#5a4030" stroke-width="4" stroke-linecap="round" />
                <g fill="#9fd0f5"><path d="M0,186 q6,9 0,13 q-6,-4 0,-13 Z" /><path d="M-10,240 q5,8 0,11 q-5,-3 0,-11 Z" /><path d="M8,292 q5,8 0,11 q-5,-3 0,-11 Z" /></g>
            </g>
        </g>
        <!-- it is morning: a cup of coffee on the ledge -->
        <g v-else-if="decoration.art === 'coffee'">
            <path d="M-8,-52 q-8,-10 0,-20 q8,-10 0,-20 M8,-50 q-8,-10 0,-20 q8,-10 0,-20" fill="none" stroke="#fff" stroke-opacity="0.55" stroke-width="4" stroke-linecap="round" class="steam" />
            <path d="M18,-34 h8 a11,11 0 0 1 0,22 h-10" fill="none" stroke="#f3ece0" stroke-width="6" />
            <path d="M-20,-42 H20 L16,-4 a5,5 0 0 1 -5,4 H-11 a5,5 0 0 1 -5,-4 Z" fill="#f3ece0" /><ellipse cy="-42" rx="20" ry="5" fill="#6b4a3a" />
            <rect x="-26" y="-1" width="52" height="4" rx="2" fill="#c9c2b2" />
        </g>
        <!-- something to see in the sky tonight: a telescope at the window -->
        <g v-else-if="decoration.art === 'telescope'">
            <path d="M0,-58 L-26,0 M0,-58 L26,0 M0,-58 L4,0" stroke="#8d97b8" stroke-width="6" stroke-linecap="round" />
            <g transform="translate(0 -62) rotate(-34)"><rect x="-58" y="-12" width="92" height="24" rx="6" fill="#e9e4d8" /><rect x="30" y="-16" width="26" height="32" rx="5" fill="#c9a23a" /><rect x="-74" y="-7" width="20" height="14" rx="3" fill="#8d97b8" /><rect x="-14" y="-12" width="10" height="24" fill="#c9a23a" /></g>
            <circle cy="-60" r="8" fill="#5d6884" />
        </g>
        <!-- fireworks (a dark sky only) -->
        <g v-else-if="decoration.art === 'fireworks'" class="fw">
            <g v-for="([x, y, s, c], i) in BURSTS" :key="i" :transform="`translate(${x} ${y}) scale(${s})`" :style="{ animationDelay: `${i * 1.3}s` }" class="burst">
                <g :stroke="c" stroke-width="4" stroke-linecap="round"><path v-for="n in 12" :key="n" d="M0,-18 V-58" :transform="`rotate(${n * 30})`" /></g>
                <g :fill="c"><circle v-for="n in 12" :key="n" cy="-70" r="4" :transform="`rotate(${n * 30 + 15})`" /></g>
            </g>
        </g>
    </g>
</template>

<style scoped>
.steam { animation: steam 4s ease-in-out infinite; }
@keyframes steam { 0%, 100% { opacity: 0.35; transform: translateY(0); } 50% { opacity: 0.8; transform: translateY(-4px); } }
.burst { animation: burst 4s ease-out infinite; transform-box: fill-box; transform-origin: center; }
@keyframes burst { 0% { opacity: 0; } 12% { opacity: 1; } 60% { opacity: 0.85; } 100% { opacity: 0; } }
@media (prefers-reduced-motion: reduce) { .steam { animation: none; } .burst { animation: none; opacity: 0.85; } }
</style>
