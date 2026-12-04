<script setup lang="ts">
/** The early-warning strip at the top of Today: heads-up and urgent watches only; nothing at all when all is quiet. */
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import WatchCard from '@/components/ww/WatchCard.vue';
import type { Watches } from '@/types/ww';

const props = defineProps<{ watches: Watches | null | undefined }>();
const open = computed(() => props.watches?.open ?? []);
const shown = computed(() => open.value.slice(0, 4));
</script>

<template>
    <section v-if="open.length" class="mb-4 rounded-xl border border-line bg-panel p-3" aria-label="Early warning">
        <div class="mb-2 flex items-baseline gap-3">
            <h2 class="text-xs font-semibold tracking-wider text-ink-2 uppercase">Early warning</h2>
            <span class="text-xs text-ink-3">{{ open.length }} open · data meeting your places</span>
            <Link href="/watches" class="ml-auto text-xs text-series-1">all watches →</Link>
        </div>
        <div class="grid gap-2 md:grid-cols-2">
            <WatchCard v-for="w in shown" :key="w.id" :w="w" compact />
        </div>
    </section>
</template>
