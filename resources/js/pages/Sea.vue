<script setup lang="ts">
import { Link, usePoll } from '@inertiajs/vue3';
import AppLayout from '@/components/ww/AppLayout.vue';
import BandChart from '@/components/ww/BandChart.vue';
import Card from '@/components/ww/Card.vue';
import Sparkline from '@/components/ww/Sparkline.vue';
import { relative } from '@/lib/format';

interface Chart { points: [number, number][]; band: [number, number] | null; mean: number | null }
defineProps<{ sea: {
    buoys: { name: string; summary: string | null; url: string | null; seen: number | null; pres: Chart; waves: Chart; wind: Chart }[];
    coasts: { id: number; place: string; sea: string; for: string; now: { wave_height?: number; wave_period?: number; sea_surface_temperature?: number } | null; next: (number | null)[]; waves: Chart }[];
} }>();
usePoll(300_000);
const last = (c: Chart) => c.points.at(-1)?.[1];
</script>

<template>
    <AppLayout title="Sea">
        <div class="grid gap-4 xl:grid-cols-2">
            <Card title="Your coasts" note="waves now · next 36 h · water temperature">
                <div class="grid gap-2">
                    <div v-for="c in sea.coasts" :key="c.id" class="flex items-center gap-3 rounded-lg border border-line px-3 py-2">
                        <div class="w-44 shrink-0"><Link :href="`/locations/${c.id}`" class="font-medium hover:text-series-1">{{ c.sea }}</Link>
                            <div v-if="c.for" class="text-xs text-ink-3">for {{ c.for }}</div></div>
                        <div class="w-36 shrink-0 tabular"><span class="text-lg font-semibold" :class="(c.now?.wave_height ?? 0) >= 2.5 ? 'text-warning' : ''">{{ c.now?.wave_height?.toFixed(1) ?? '–' }} m</span>
                            <span class="text-sm text-ink-2"> · {{ c.now?.wave_period?.toFixed(0) ?? '–' }} s</span></div>
                        <Sparkline :values="c.next.map((x) => x ?? 0)" :width="140" :height="26" color="#38bdf8" />
                        <span class="ml-auto text-sm text-ink-2 tabular">{{ c.now?.sea_surface_temperature?.toFixed(1) ?? '–' }}°C</span>
                    </div>
                </div>
            </Card>
            <Card title="Buoys" note="last 48 h · shaded = normal range · NOAA NDBC">
                <div class="grid gap-3">
                    <div v-for="b in sea.buoys" :key="b.name" class="rounded-lg border border-line px-3 py-2">
                        <div class="flex items-baseline justify-between gap-2">
                            <a :href="b.url ?? undefined" target="_blank" rel="noreferrer" class="font-medium hover:text-series-1">⚓ {{ b.name }}</a>
                            <span class="text-xs text-ink-3">{{ b.seen ? relative(b.seen) : '' }}</span></div>
                        <div class="mt-1 grid grid-cols-3 gap-3 text-xs text-ink-3">
                            <div>pressure <b class="text-ink tabular">{{ last(b.pres) ?? '–' }}</b> hPa<BandChart :points="b.pres.points" :band="b.pres.band" :width="150" :height="40" color="#a78bfa" /></div>
                            <div>waves <b class="text-ink tabular">{{ last(b.waves) ?? '–' }}</b> m<BandChart :points="b.waves.points" :band="b.waves.band" :width="150" :height="40" /></div>
                            <div>wind <b class="text-ink tabular">{{ last(b.wind) ?? '–' }}</b> kt<BandChart :points="b.wind.points" :band="b.wind.band" :width="150" :height="40" color="#4ade80" /></div>
                        </div>
                    </div>
                </div>
                <p class="mt-2 text-xs text-ink-3">A fast pressure drop at sea (4+ hPa in 3 hours) raises a watch: it often comes before a storm.</p>
            </Card>
        </div>
    </AppLayout>
</template>
