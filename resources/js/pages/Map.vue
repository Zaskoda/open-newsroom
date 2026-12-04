<script setup lang="ts">
import { usePoll } from '@inertiajs/vue3';
import AppLayout from '@/components/ww/AppLayout.vue';
import MapView from '@/components/ww/MapView.vue';
import type { MapFeature } from '@/types/ww';

defineProps<{ layers: Record<string, MapFeature[]> }>();
usePoll(120_000, { only: ['layers'] });
</script>

<template>
    <AppLayout title="Map">
        <p class="mb-2 text-sm text-ink-3">Everything with a position: your places, open watches, and what the Earth is doing. Click the legend to switch layers; click a dot for details.</p>
        <MapView :layers="layers" :center="[-95, 25]" :zoom="2.6" height="78vh" />
    </AppLayout>
</template>
