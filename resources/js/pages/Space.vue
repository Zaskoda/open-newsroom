<script setup lang="ts">
import { usePoll } from '@inertiajs/vue3';
import { defineAsyncComponent } from 'vue';
import { useNewsroom } from '@/composables/useNewsroom';
import AppLayout from '@/components/ww/AppLayout.vue';
import BandConditions from '@/components/ww/BandConditions.vue';
import Card from '@/components/ww/Card.vue';
// three.js is big: load the globe only on pages that show it
const Globe = defineAsyncComponent(() => import('@/components/ww/Globe.vue'));
import HazardList from '@/components/ww/HazardList.vue';
import KpChart from '@/components/ww/KpChart.vue';
import LaunchList from '@/components/ww/LaunchList.vue';
import SummaryCard from '@/components/ww/SummaryCard.vue';
import BandChart from '@/components/ww/BandChart.vue';
import { relative } from '@/lib/format';
import type { GlobeData, Launch, Space, Summaries } from '@/types/ww';

defineProps<{ space: Space; launches: Launch[]; globe: GlobeData; summaries: Summaries }>();
usePoll(60_000, { only: ['globe'] });
usePoll(300_000, { only: ['space', 'launches', 'summaries'] });
const last = (c?: { points: [number, number][] }) => c?.points.at(-1)?.[1];
const bandState = (z: number | null, spots: number) => (spots === 0 ? 'closed' : z === null ? 'open' : z <= -1.5 ? 'weaker than usual' : z >= 1.5 ? 'better than usual' : 'normal');
const fcMax = (fc?: { kp: number }[]) => Math.max(0, ...(fc ?? []).map((x) => x.kp));
const { home: homeNames } = useNewsroom();
</script>

<template>
    <AppLayout title="Space">
        <div class="grid gap-4 xl:grid-cols-3">
            <Card title="Solar wind, live" note="from L1, 30–60 min ahead of Earth · last 24 h · shaded = normal" class="xl:col-span-2">
                <div v-if="space.wind" class="grid gap-4 md:grid-cols-3">
                    <div><div class="text-xs text-ink-3">Speed</div><div class="text-xl font-semibold tabular">{{ last(space.wind.speed)?.toFixed(0) ?? '–' }} <span class="text-sm font-normal text-ink-3">km/s</span></div>
                        <BandChart :points="space.wind.speed.points" :band="space.wind.speed.band" :width="220" :height="48" color="#f59e0b" /></div>
                    <div><div class="text-xs text-ink-3">Density</div><div class="text-xl font-semibold tabular">{{ last(space.wind.density)?.toFixed(1) ?? '–' }} <span class="text-sm font-normal text-ink-3">p/cm³</span></div>
                        <BandChart :points="space.wind.density.points" :band="space.wind.density.band" :width="220" :height="48" color="#a78bfa" /></div>
                    <div><div class="text-xs text-ink-3">Bz (south = storms)</div><div class="text-xl font-semibold tabular" :class="(last(space.wind.bz) ?? 0) <= -10 ? 'text-critical' : (last(space.wind.bz) ?? 0) <= -5 ? 'text-warning' : ''">{{ last(space.wind.bz)?.toFixed(1) ?? '–' }} <span class="text-sm font-normal text-ink-3">nT</span></div>
                        <BandChart :points="space.wind.bz.points" :band="space.wind.bz.band" :width="220" :height="48" color="#38bdf8" /></div>
                </div>
                <p v-if="space.kp_forecast?.length" class="mt-2 text-sm text-ink-2">Next 3 days: Kp up to <b>{{ fcMax(space.kp_forecast).toFixed(1) }}</b>{{ fcMax(space.kp_forecast) >= 5 ? ' (a geomagnetic storm)' : ' (no storm expected)' }}.</p>
            </Card>
            <Card :title="`Bands open from ${homeNames.region || homeNames.local}, right now`" note="WSPR spots to/from grid EL · last hour vs usual">
                <ul v-if="space.wspr?.length" class="space-y-1 text-sm">
                    <li v-for="b in space.wspr" :key="b.band" class="flex justify-between gap-2"><span class="w-12">{{ b.band }}</span>
                        <span class="flex-1 tabular text-ink-2">{{ b.spots }} spots · {{ b.stations }} stations<span v-if="b.far_km"> · to {{ b.far_km.toLocaleString() }} km</span></span>
                        <span :class="b.spots === 0 ? 'text-ink-3' : (b.z ?? 0) <= -1.5 ? 'text-warning' : 'text-good'">{{ bandState(b.z, b.spots) }}</span></li>
                </ul>
                <p class="mt-2 text-xs text-ink-3">What beacons actually heard, next to the forecast below.</p>
            </Card>
            <Card title="Coronal mass ejections" note="NASA DONKI · last 7 days">
                <ul v-if="space.cmes?.arrivals?.length" class="mb-2 space-y-1 text-sm">
                    <li v-for="a in space.cmes.arrivals" :key="a.arrival" class="text-warning">☄ {{ a.glancing ? 'Glancing blow' : 'Arrival' }} {{ relative(a.arrival) }}<span v-if="a.kp[1] ?? a.kp[0]"> · Kp up to {{ a.kp[1] ?? a.kp[0] }}</span></li>
                </ul>
                <p v-else class="mb-2 text-sm text-good">None predicted to reach Earth.</p>
                <ul class="space-y-1 text-xs text-ink-3"><li v-for="c in space.cmes?.cmes ?? []" :key="c.id">
                    <a :href="c.url ?? undefined" target="_blank" rel="noreferrer" class="hover:text-ink-2">{{ c.at ? relative(Date.parse(c.at) / 1000) : '' }} · {{ c.speed ?? '?' }} km/s</a></li></ul>
            </Card>
            <Card title="Aurora chances" note="NOAA OVATION · highest chance within view">
                <ul v-if="space.aurora?.length" class="space-y-1 text-sm"><li v-for="a in space.aurora" :key="a.place" class="flex justify-between"><span>{{ a.place }}</span>
                    <span class="tabular" :class="a.chance >= 30 ? 'text-good' : 'text-ink-3'">{{ a.chance }}%</span></li></ul>
                <p v-else class="text-sm text-ink-3">No aurora within view of your places.</p>
            </Card>
            <Card title="Asteroids and fireballs" note="NASA JPL · next 30 days within 0.05 AU">
                <ul class="space-y-1 text-sm"><li v-for="a in (space.small?.close ?? []).slice(0, 6)" :key="a.name" class="flex justify-between gap-2">
                    <span>☄ {{ a.name }} <span class="text-ink-3">~{{ a.size_m }} m</span></span><span class="text-xs text-ink-3 tabular" :class="a.ld < 1 ? 'text-warning' : ''">{{ a.ld }} × Moon · {{ relative(a.at) }}</span></li></ul>
                <p v-if="space.small?.fireballs?.length" class="mt-2 text-xs text-ink-3">Last fireball: {{ relative(space.small.fireballs[0].at) }}, {{ space.small.fireballs[0].energy_kt }} kt</p>
            </Card>
            <Card title="Planetary K-index · 72h" class="xl:col-span-2"><KpChart :data="space.kp" :height="220" /></Card>
            <Card title="Ham radio brief"><SummaryCard :summary="summaries.space_brief" /></Card>
            <Card title="HF band conditions"><BandConditions :bands="space.bands" /></Card>
            <Card title="ISS & launch sites" :note="globe.iss ? `ISS ${globe.iss.current.alt_km} km · ${globe.iss.current.visibility}` : ''">
                <div class="h-[380px]"><Globe :data="{ events: [], launches: globe.launches, iss: globe.iss }" /></div>
            </Card>
            <Card title="NOAA alerts & warnings"><HazardList :items="space.alerts" /></Card>
            <Card title="Upcoming launches" class="xl:col-span-3"><LaunchList :items="launches" detailed /></Card>
        </div>
    </AppLayout>
</template>
