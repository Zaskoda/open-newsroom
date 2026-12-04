<script setup lang="ts">
import { Link, usePoll } from '@inertiajs/vue3';
import AppLayout from '@/components/ww/AppLayout.vue';
import BandChart from '@/components/ww/BandChart.vue';
import Card from '@/components/ww/Card.vue';
import type { Quote, SeriesChart } from '@/types/ww';

interface Fuel { median: number; min: number; max: number; stations: number }
defineProps<{ supply: {
    chokepoints: { id: string; name: string; summary: string | null; chart: SeriesChart }[];
    fuel: { place: string; id: number; types: Record<string, Fuel>; trend: SeriesChart }[];
    food: Record<string, SeriesChart>; commodities: Quote[];
} }>();
usePoll(600_000);
const last = (c: SeriesChart) => c.points.at(-1)?.[1];
const change = (c: SeriesChart, n: number) => { const p = c.points; if (p.length <= n) return null; const a = p[p.length - 1 - n][1], b = p.at(-1)![1]; return a ? Math.round((b / a - 1) * 1000) / 10 : null; };
const LABEL: Record<string, string> = { food: 'Food (all)', cereals: 'Cereals', oils: 'Vegetable oils', dairy: 'Dairy', meat: 'Meat', sugar: 'Sugar' };
</script>

<template>
    <AppLayout title="Supply chain">
        <div class="grid gap-4 xl:grid-cols-3">
            <Card title="Ships through the chokepoints" note="daily transits, 45 days · shaded = normal · IMF PortWatch" class="xl:col-span-2">
                <div class="grid gap-2 md:grid-cols-2">
                    <div v-for="c in supply.chokepoints" :key="c.id" class="flex items-center gap-3 rounded-lg border border-line px-3 py-2">
                        <div class="w-40 shrink-0"><div class="font-medium">⛴ {{ c.name }}</div><div class="text-xs text-ink-3 tabular">{{ last(c.chart) ?? '–' }} ships · last day</div></div>
                        <BandChart :points="c.chart.points" :band="c.chart.band" :width="170" :height="36" color="#facc15" />
                    </div>
                </div>
                <p class="mt-2 text-xs text-ink-3">A week 30% below the month before raises a watch: oil, fuel and goods prices tend to follow within weeks.</p>
            </Card>
            <div class="grid content-start gap-4">
                <Card title="At the pump" note="median of stations within 25 km · pesos per litre · CRE">
                    <div v-for="f in supply.fuel" :key="f.id" class="mb-2 rounded-lg border border-line px-3 py-2">
                        <div class="flex items-baseline justify-between"><Link :href="`/locations/${f.id}`" class="font-medium hover:text-series-1">{{ f.place }}</Link>
                            <span class="text-xs text-ink-3">{{ f.types.regular?.stations ?? 0 }} stations</span></div>
                        <div class="text-sm tabular"><span v-for="t in ['regular', 'premium', 'diesel']" :key="t" class="mr-3"><span class="text-ink-3">{{ t }}</span> <b>${{ f.types[t]?.median?.toFixed(2) ?? '–' }}</b></span></div>
                        <BandChart :points="f.trend.points" :band="f.trend.band" :width="260" :height="30" color="#fb7185" />
                    </div>
                    <p v-if="!supply.fuel.length" class="text-sm text-ink-3">Waiting for the first prices.</p>
                </Card>
                <Card title="Oil, gold, the peso">
                    <ul class="space-y-1 text-sm"><li v-for="q in supply.commodities" :key="q.symbol" class="flex justify-between"><span>{{ q.name }}</span>
                        <span class="tabular">{{ q.price.toFixed(2) }} <span :class="(q.change_pct ?? 0) > 0 ? 'text-good' : 'text-critical'">{{ (q.change_pct ?? 0) > 0 ? '▲' : '▼' }} {{ Math.abs(q.change_pct ?? 0).toFixed(1) }}%</span></span></li></ul>
                </Card>
            </div>
            <Card title="World food prices" note="FAO index, 2014–2016 = 100 · monthly, two years" class="xl:col-span-3">
                <div class="grid gap-3 md:grid-cols-3 xl:grid-cols-6">
                    <div v-for="(c, k) in supply.food" :key="k"><div class="text-xs text-ink-3">{{ LABEL[k] }}</div>
                        <div class="font-semibold tabular">{{ last(c)?.toFixed(1) ?? '–' }} <span v-if="change(c, 12) !== null" class="text-xs font-normal" :class="change(c, 12)! > 0 ? 'text-warning' : 'text-good'">{{ change(c, 12)! > 0 ? '+' : '' }}{{ change(c, 12) }}% in a year</span></div>
                        <BandChart :points="c.points" :width="180" :height="34" color="#4ade80" /></div>
                </div>
            </Card>
        </div>
    </AppLayout>
</template>
