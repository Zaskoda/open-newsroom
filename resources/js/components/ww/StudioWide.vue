<script setup lang="ts">
import { useNewsroom } from '@/composables/useNewsroom';

const { name: newsroomName, mark } = useNewsroom();
/**
 * The studio around the set, for the opening's wide shot (the owner: without it the opening was "a random woman in a
 * random room"; he starts the programme and crosses the room to sit down, so the wide shot has to say NEWS).
 * Two layers, both drawn past the picture's edges so the pulled-back camera never sees an end to them:
 *
 *   back   behind the set: the dark studio, the lighting rig over the set (its lamps come up with the lights), the
 *          set's own side flats and their braces, an ON AIR sign, the studio floor
 *   front  before the anchor: the news desk with the station's name, the glossy floor, a floor monitor, and two
 *          studio cameras in the foreground with their tally lights. It dissolves as the camera arrives and the
 *          programme's graphics come in.
 *
 * Coordinates are the set's own (1600 × 900); the SVG overflows its box on purpose.
 */
defineProps<{ layer: 'back' | 'front' }>();
const LAMPS = [120, 430, 800, 1170, 1480];
const TRUSS = Array.from({ length: 31 }, (_, i) => -440 + i * 80);
</script>

<template>
    <svg class="studio-wide" :class="layer" viewBox="0 0 1600 900" preserveAspectRatio="none" aria-hidden="true">
        <defs>
            <linearGradient id="sw-floor" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#10162c" /><stop offset="1" stop-color="#04060d" /></linearGradient>
            <linearGradient id="sw-beam" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff3d6" stop-opacity="0.34" /><stop offset="1" stop-color="#fff3d6" stop-opacity="0" /></linearGradient>
            <linearGradient id="sw-desk" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1d2748" /><stop offset="1" stop-color="#0a0e1d" /></linearGradient>
            <linearGradient id="sw-top" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3b4874" /><stop offset="1" stop-color="#252f52" /></linearGradient>
            <radialGradient id="sw-tally"><stop offset="0" stop-color="#ff5a5a" /><stop offset="0.45" stop-color="#ff2f2f" stop-opacity="0.8" /><stop offset="1" stop-color="#ff2f2f" stop-opacity="0" /></radialGradient>
        </defs>

        <g v-if="layer === 'back'">
            <!-- the studio: a dark box far bigger than the picture -->
            <rect x="-700" y="-500" width="3000" height="1900" fill="#070a14" />
            <rect x="-700" y="900" width="3000" height="500" fill="url(#sw-floor)" />
            <!-- the set is a built thing: its side flats, and the braces that hold them up -->
            <g stroke="#232c4c" stroke-width="9" fill="none"><path d="M-18,0 L-190,900 M-18,300 L-120,900 M1618,0 L1790,900 M1618,300 L1720,900" /></g>
            <rect x="-22" y="-6" width="22" height="912" fill="#1a2140" /><rect x="1600" y="-6" width="22" height="912" fill="#1a2140" />
            <rect x="-22" y="-22" width="1644" height="22" fill="#1a2140" />
            <!-- the lighting rig: a truss across the studio, lamps hung over the set -->
            <g stroke="#2c375c" stroke-width="7" fill="none">
                <path d="M-460,-150 H2060 M-460,-108 H2060" />
                <path v-for="x in TRUSS" :key="x" :d="`M${x},-150 L${x + 40},-108 L${x + 80},-150`" stroke-width="4" />
            </g>
            <g v-for="x in LAMPS" :key="'l' + x">
                <rect :x="x - 5" y="-108" width="10" height="34" fill="#2c375c" />
                <path :d="`M${x - 30},-76 H${x + 30} L${x + 38},-28 H${x - 38} Z`" fill="#1b2340" stroke="#39466f" stroke-width="3" />
                <ellipse class="glass" :cx="x" cy="-28" rx="34" ry="7" fill="#fff3d6" />
                <path class="beam" :d="`M${x - 36},-26 L${x - 250},560 H${x + 250} L${x + 36},-26 Z`" fill="url(#sw-beam)" />
            </g>
            <!-- ON AIR -->
            <g class="onair" transform="translate(1668 44)">
                <rect width="196" height="62" rx="10" fill="#1a0a10" stroke="#5a1a24" stroke-width="4" />
                <rect class="lit" x="6" y="6" width="184" height="50" rx="7" fill="#e5484d" />
                <text x="98" y="42" text-anchor="middle" font-size="30" font-weight="800" letter-spacing="4" fill="#fff" font-family="system-ui, sans-serif">ON AIR</text>
            </g>
        </g>

        <g v-else>
            <!-- the glossy floor in front of the desk -->
            <rect x="-700" y="770" width="3000" height="640" fill="url(#sw-floor)" />
            <!-- the news desk: a long curve, its top catching the light, the station's name on its front -->
            <path d="M-130,612 Q380,516 1300,572 L1352,618 Q380,566 -190,664 Z" fill="url(#sw-top)" />
            <path d="M-190,664 Q380,566 1352,618 L1326,930 H-170 Z" fill="url(#sw-desk)" />
            <path d="M-190,664 Q380,566 1352,618" fill="none" stroke="var(--accent, #f2994a)" stroke-width="6" stroke-linecap="round" />
            <path d="M-186,690 Q380,592 1348,644" fill="none" stroke="#3987e5" stroke-width="2.5" opacity="0.7" />
            <text x="470" y="770" text-anchor="middle" font-size="92" font-weight="700" letter-spacing="-3" fill="#f3f6ff" font-family="system-ui, sans-serif">{{ mark[0] }}<tspan fill="#3987e5">{{ mark[1] }}</tspan></text>
            <!-- its reflection in the floor -->
            <text x="470" y="-1010" text-anchor="middle" font-size="92" font-weight="700" letter-spacing="-3" fill="#f3f6ff" opacity="0.07" transform="scale(1 -1)" font-family="system-ui, sans-serif">{{ newsroomName }}</text>
            <!-- a floor monitor beside the desk -->
            <g transform="translate(1440 700)"><path d="M0,120 L26,0 H206 L232,120 Z" fill="#0d1226" stroke="#2c375c" stroke-width="5" /><path d="M36,16 H196 L212,104 H20 Z" fill="#16224a" /><rect x="60" y="40" width="112" height="7" rx="3" fill="#3987e5" opacity="0.8" /><rect x="60" y="58" width="80" height="7" rx="3" fill="#8d97b8" opacity="0.6" /></g>
            <!-- two studio cameras in the foreground, dark against the light: their tally lights are on -->
            <g transform="translate(-250 520)">
                <path d="M60,540 L100,250 H150 L190,540 Z" fill="#05070f" /><rect x="40" y="150" width="190" height="112" rx="14" fill="#090c18" stroke="#1b2340" stroke-width="4" />
                <path d="M230,170 H316 L336,150 V262 L316,242 H230 Z" fill="#090c18" stroke="#1b2340" stroke-width="4" /><rect x="76" y="112" width="92" height="40" rx="8" fill="#090c18" stroke="#1b2340" stroke-width="4" />
                <circle class="tally" cx="206" cy="166" r="26" fill="url(#sw-tally)" /><circle cx="206" cy="166" r="7" fill="#ff5a5a" />
            </g>
            <g transform="translate(1850 540) scale(-1 1)">
                <path d="M60,520 L100,250 H150 L190,520 Z" fill="#05070f" /><rect x="40" y="150" width="190" height="112" rx="14" fill="#090c18" stroke="#1b2340" stroke-width="4" />
                <path d="M230,170 H316 L336,150 V262 L316,242 H230 Z" fill="#090c18" stroke="#1b2340" stroke-width="4" /><rect x="76" y="112" width="92" height="40" rx="8" fill="#090c18" stroke="#1b2340" stroke-width="4" />
                <circle cx="206" cy="166" r="7" fill="#3a1218" />
            </g>
        </g>
    </svg>
</template>

<style scoped>
.studio-wide { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; pointer-events: none; }
.studio-wide.back { z-index: -1; }
.studio-wide.front { z-index: 25; }
.tally { animation: sw-tally 2.2s ease-in-out infinite; }
@keyframes sw-tally { 50% { opacity: 0.45; } }
@media (prefers-reduced-motion: reduce) { .tally { animation: none; } }
</style>
