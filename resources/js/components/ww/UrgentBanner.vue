<script setup lang="ts">
/** On the kiosks: an urgent watch interrupts everything, across the top, until it ends. */
import { computed } from 'vue';
import { WATCH_KIND_ICON } from '@/lib/layers';
import type { Watches } from '@/types/ww';

const props = defineProps<{ watches: Watches | null | undefined }>();
const urgent = computed(() => (props.watches?.open ?? []).filter((w) => w.level === 'urgent'));
defineExpose({ urgent });
</script>

<template>
    <div v-if="urgent.length" class="fixed inset-x-0 top-0 z-30 border-b-4 border-critical bg-[#2a0808]/95 px-[3vh] py-[1.6vh] shadow-2xl" role="alert">
        <div v-for="w in urgent.slice(0, 2)" :key="w.id" class="flex items-baseline gap-[2vh]">
            <span class="animate-pulse text-[4vh] text-critical">{{ WATCH_KIND_ICON[w.kind] ?? '⚠' }}</span>
            <div class="min-w-0">
                <div class="text-[4.2vh] leading-tight font-semibold">{{ w.title }}</div>
                <div class="text-[2.4vh] text-ink-2">{{ w.official ? 'Official' : 'Measured' }}<span v-if="w.why"> · {{ w.why }}</span></div>
            </div>
        </div>
    </div>
</template>
