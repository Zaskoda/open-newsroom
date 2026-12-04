<script setup lang="ts">
import { Link, usePoll } from '@inertiajs/vue3';
import AppLayout from '@/components/ww/AppLayout.vue';
import BandChart from '@/components/ww/BandChart.vue';
import Card from '@/components/ww/Card.vue';
import type { Around } from '@/types/ww';

interface Chart { points: [number, number][]; band: [number, number] | null }
defineProps<{ air: { id: number; place: string; layer: string; air: NonNullable<Around['air']>; aqi: Chart; dust: Chart }[] }>();
usePoll(300_000);
const color = (v: number) => (v <= 50 ? 'text-good' : v <= 100 ? 'text-warning' : 'text-critical');
</script>

<template>
    <AppLayout title="Air">
        <Card title="Air at your places" note="US AQI with its cause · last 3 days · shaded = normal range · Open-Meteo (CAMS)">
            <div class="grid gap-2">
                <div v-for="x in air" :key="x.id" class="grid items-center gap-3 rounded-lg border border-line px-3 py-2 md:grid-cols-[11rem_9rem_1fr_auto]">
                    <Link :href="`/locations/${x.id}`" class="font-medium hover:text-series-1">{{ x.place }}<span v-if="x.layer === 'here'" class="ml-1 text-xs text-warning">HERE</span></Link>
                    <div><span class="text-lg font-semibold tabular" :class="color(x.air.aqi.v)">AQI {{ Math.round(x.air.aqi.v) }}</span>
                        <div class="text-xs text-ink-3">{{ x.air.cause }}</div></div>
                    <BandChart :points="x.aqi.points" :band="x.aqi.band" :width="320" :height="40" color="#f59e0b" />
                    <div class="text-xs text-ink-3 tabular">dust {{ Math.round(x.air.dust) }} · PM2.5 {{ x.air.pm2_5?.toFixed(0) ?? '–' }} · haze {{ x.air.aod?.toFixed(2) ?? '–' }}</div>
                </div>
            </div>
            <p class="mt-2 text-xs text-ink-3">Causes: Saharan dust when dust is high; smoke when fine particles rise with a fire within 300 km (NASA EONET); otherwise local pollution or haze.</p>
        </Card>
    </AppLayout>
</template>
