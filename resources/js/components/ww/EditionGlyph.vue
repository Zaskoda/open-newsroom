<script setup lang="ts">
/** The edition's mark: a sun on the horizon (morning), a full sun (midday), a moon and a star (evening), a thin moon and stars (overnight). */
defineProps<{ edition?: string }>();
</script>

<template>
    <svg viewBox="0 0 48 48" class="glyph" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round">
        <template v-if="edition === 'morning'">
            <path d="M5,35 H43 M13,42 H35" />
            <path d="M13,35 a11,11 0 0 1 22,0" fill="currentColor" stroke="none" />
            <path d="M24,9 V15 M9.5,17.5 L13.6,21.6 M38.5,17.5 L34.4,21.6" />
        </template>
        <template v-else-if="edition === 'overnight'">
            <path d="M26,10 a14,14 0 1 0 12,22 a11.5,11.5 0 0 1 -12,-22 Z" fill="currentColor" stroke="none" />
            <path d="M38,8 l1.1,2.6 l2.6,1.1 l-2.6,1.1 l-1.1,2.6 l-1.1,-2.6 l-2.6,-1.1 l2.6,-1.1 Z M9,9 l0.8,1.9 l1.9,0.8 l-1.9,0.8 l-0.8,1.9 l-0.8,-1.9 l-1.9,-0.8 l1.9,-0.8 Z M41,24 l0.7,1.6 l1.6,0.7 l-1.6,0.7 l-0.7,1.6 l-0.7,-1.6 l-1.6,-0.7 l1.6,-0.7 Z" fill="currentColor" stroke="none" />
        </template>
        <template v-else-if="edition === 'evening'">
            <path d="M30,8 a16.5,16.5 0 1 0 10.5,26 a13.5,13.5 0 0 1 -10.5,-26 Z" fill="currentColor" stroke="none" />
            <path d="M37,9.5 l1.5,3.6 l3.6,1.5 l-3.6,1.5 l-1.5,3.6 l-1.5,-3.6 l-3.6,-1.5 l3.6,-1.5 Z" fill="currentColor" stroke="none" />
        </template>
        <template v-else>
            <circle cx="24" cy="24" r="9.5" fill="currentColor" stroke="none" />
            <path v-for="a in 8" :key="a" d="M24,5 V9.5" :transform="`rotate(${a * 45} 24 24)`" />
        </template>
    </svg>
</template>

<style scoped>
.glyph { display: inline-block; width: 1em; height: 1em; vertical-align: -0.14em; flex: none; }
</style>
