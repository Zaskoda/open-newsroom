<script setup lang="ts">
/**
 * TEMPLATE for a new place. Copy to src/components/ww/backdrops/Place<Name>.vue, then:
 *   1. add it to PLACES in src/lib/backdrops.ts (topics, setting, window, land, local, desks, slots)
 *   2. add it to ART in src/components/ww/Backdrop.vue
 * Nothing else changes: sky, weather, night, the chooser, the gallery and the screenshots pick it up.
 *
 * In this comment, say what the place stands for, what is on the right, and what it deliberately leaves out.
 *
 * THE CANVAS is 1600 × 900, cut to cover the screen. What the Broadcast leaves visible:
 *   y   0 –  72   under the top bar: keep it plain
 *   y  72 – 600   the picture. The ground line / floor / bench top belongs around y 560–640
 *   y 600 – 900   fades into the dark desk behind the lower third and captions: fill it, but put nothing there
 *   x 1170 – 1600 the strip that shows beside the picture panel when a reporter speaks. Their head covers about
 *                 x 1230–1460, y 270–560. So the place's tall, recognisable things go HERE, rising above y 270
 *                 (a roof, a tower, a crane, a shelf) and at the far right edge (x 1460–1600).
 *   x 0 – 1170    seen whole only in a toss or a wide view: finish it, calmly.
 *
 * DRAW IT IN DAYLIGHT. Morning and evening are a shade laid over this drawing; do not draw a night version.
 * 'lights' is only what glows at night, drawn over the shade: windows, lamps, screens. Soft glows must use the
 * shared gradients url(#bd-warm) or url(#bd-cool): a plain ellipse with opacity shows as a hard-edged disc.
 * Other shared fills: url(#bd-room) (a room's top and bottom falloff), url(#bd-sea).
 *
 * Indoors with a window: draw the wall as one path with the window cut out (fill-rule="evenodd") so the sky and
 * weather show through, and give PLACES the same rectangle as `window`. Indoors without one: fill the canvas.
 * Outdoors: do not draw a sky; start at the horizon.
 *
 * Props every place receives: `ground` and `row` (the season's field colours, for places with land), `sunny`
 * (by day, and not under rain, snow, fog or a storm: bring something out for it if the place has such a thing).
 */
defineProps<{ layer: 'base' | 'lights'; ground?: string; row?: string; sunny?: boolean }>();
</script>

<template>
    <g v-if="layer === 'base'">
        <!-- far things first, near things last; mid-tone colours (a pale wall washes out the top bar) -->
        <rect y="600" width="1600" height="300" fill="#8a8f9a" />
        <!-- the tall thing on the right -->
        <rect x="1380" y="140" width="140" height="470" fill="#c9c2b4" />
        <!-- out when the sun is -->
        <g v-if="sunny" />
    </g>
    <g v-else>
        <rect x="1420" y="200" width="40" height="60" fill="#ffd27a" />
        <ellipse cx="1440" cy="230" rx="120" ry="120" fill="url(#bd-warm)" opacity="0.6" />
    </g>
</template>
