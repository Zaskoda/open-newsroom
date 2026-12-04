<script setup lang="ts">
import { usePoll } from '@inertiajs/vue3';
import { computed, ref, defineAsyncComponent } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
// three.js is big: load the globe only on pages that show it
const Globe = defineAsyncComponent(() => import('@/components/ww/Globe.vue'));
import HazardList from '@/components/ww/HazardList.vue';
import WarningList from '@/components/ww/WarningList.vue';
import type { GlobeData, Warning, WWEvent } from '@/types/ww';

const props = defineProps<{ hazards: WWEvent[]; globe: GlobeData; warnings: Warning[] }>();
usePoll(60_000, { only: ['hazards', 'globe', 'warnings'] });

const kinds = { all: 'All', earthquake: 'Earthquakes', gdacs: 'GDACS alerts', storm: 'Tropical storms' } as const;
const kind = ref<keyof typeof kinds>('all');
const minSev = ref(0);
const shown = computed(() => props.hazards.filter((e) => (kind.value === 'all' || e.kind === kind.value) && e.severity >= minSev.value));
const focus = ref<{ lat: number; lon: number } | null>(null);
</script>

<template>
    <AppLayout title="Hazards">
        <div class="grid gap-4 xl:grid-cols-5">
            <Card title="Official warnings" class="xl:col-span-5"
                note="US Weather Service at our US cities + Extreme anywhere in the US · Mexico SMN · tsunami centres · our places first">
                <div class="max-h-[40vh] overflow-y-auto pr-1"><WarningList :items="warnings" /></div>
            </Card>
            <Card title="Globe" note="click a point to open its source" class="xl:col-span-3">
                <div class="h-[70vh]"><Globe :data="globe" :focus="focus" :auto-rotate="false" /></div>
            </Card>
            <Card title="Events · 72h" :note="`${shown.length} shown`" class="xl:col-span-2">
                <template #actions>
                    <div class="ml-auto flex gap-2">
                        <select v-model="kind" class="rounded border border-line bg-surface px-2 py-0.5 text-xs">
                            <option v-for="(label, k) in kinds" :key="k" :value="k">{{ label }}</option>
                        </select>
                        <select v-model.number="minSev" class="rounded border border-line bg-surface px-2 py-0.5 text-xs">
                            <option :value="0">all severities</option><option :value="1">minor+</option>
                            <option :value="2">moderate+</option><option :value="3">major</option>
                        </select>
                    </div>
                </template>
                <div class="max-h-[70vh] overflow-y-auto pr-1" @click.capture="() => {}">
                    <div v-for="e in shown" :key="e.id" @mouseenter="e.lat !== null && (focus = { lat: e.lat, lon: e.lon! })">
                        <HazardList :items="[e]" />
                    </div>
                    <div v-if="!shown.length" class="text-sm text-ink-3">Nothing matches.</div>
                </div>
            </Card>
        </div>
    </AppLayout>
</template>
