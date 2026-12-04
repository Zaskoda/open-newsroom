<script setup lang="ts">
import { usePoll } from '@inertiajs/vue3';
import AppLayout from '@/components/ww/AppLayout.vue';
import BandChart from '@/components/ww/BandChart.vue';
import Card from '@/components/ww/Card.vue';
import Sparkline from '@/components/ww/Sparkline.vue';
import { relative } from '@/lib/format';

interface Ice { mkm2: number; date: string; normal: number; anomaly: number; series: [number, number][]; normal_series: [number, number][] }
defineProps<{ planet: {
    vitals: { co2?: { ppm: number; date: string; change: number | null; series: [number, number][] }; ice_north?: Ice; ice_south?: Ice;
        enso?: { oni: number; season: string; state: string; series: number[]; effects: string };
        coral?: { date: string; sst: number; anomaly: number; dhw: number; alert: string; level: number; series: number[]; reef?: string }; at?: number } | null;
    note: { content: string; model: string; at: number } | null;
} }>();
usePoll(900_000);
</script>

<template>
    <AppLayout title="Planet vitals">
        <Card v-if="planet.note" title="Earth and systems" :note="`connecting what moved · ${relative(planet.note.at)} · ${planet.note.model}`" class="mb-4">
            <p class="text-[17px] leading-relaxed">{{ planet.note.content }}</p>
        </Card>
        <div v-if="planet.vitals" class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <Card v-if="planet.vitals.enso" title="El Niño / La Niña" :note="`ONI · ${planet.vitals.enso.season} · NOAA CPC`">
                <div class="text-2xl font-semibold" :class="Math.abs(planet.vitals.enso.oni) >= 1.5 ? 'text-warning' : ''">{{ planet.vitals.enso.oni > 0 ? '+' : '' }}{{ planet.vitals.enso.oni.toFixed(2) }} °C · {{ planet.vitals.enso.state }}</div>
                <Sparkline :values="planet.vitals.enso.series" :width="300" :height="40" color="#f97316" />
                <p class="mt-1 text-sm text-ink-2">{{ planet.vitals.enso.effects }}</p>
            </Card>
            <Card v-if="planet.vitals.coral" title="Coral heat stress" :note="`${(planet.vitals.coral.reef ?? 'the reef').replace(/^the /, '')} · ${planet.vitals.coral.date} · NOAA Coral Reef Watch`">
                <div class="text-2xl font-semibold" :class="planet.vitals.coral.level >= 2 ? 'text-critical' : planet.vitals.coral.level >= 1 ? 'text-warning' : 'text-good'">{{ planet.vitals.coral.alert }}</div>
                <div class="text-sm text-ink-2 tabular">{{ planet.vitals.coral.dhw }} degree heating weeks · water {{ planet.vitals.coral.sst }}°C, {{ planet.vitals.coral.anomaly > 0 ? '+' : '' }}{{ planet.vitals.coral.anomaly }}° vs normal</div>
                <Sparkline :values="planet.vitals.coral.series" :width="300" :height="40" color="#fb7185" />
                <p class="mt-1 text-xs text-ink-3">4+ degree heating weeks: bleaching likely · 8+: severe bleaching and deaths.</p>
            </Card>
            <Card v-if="planet.vitals.co2" title="CO₂ at Mauna Loa" :note="planet.vitals.co2.date">
                <div class="text-2xl font-semibold tabular">{{ planet.vitals.co2.ppm.toFixed(2) }} ppm</div>
                <div class="text-sm text-ink-2">{{ planet.vitals.co2.change !== null ? `+${planet.vitals.co2.change} ppm in a year` : '' }}</div>
                <BandChart :points="planet.vitals.co2.series" :width="300" :height="44" color="#a78bfa" />
            </Card>
            <Card v-for="[k, n] in [['ice_north', 'Arctic sea ice'], ['ice_south', 'Antarctic sea ice']] as const" :key="k" :title="n" :note="`million km² · dashed = 1991–2020 normal for the date · NSIDC`">
                <template v-if="planet.vitals[k]">
                    <div class="text-2xl font-semibold tabular">{{ planet.vitals[k]!.mkm2.toFixed(2) }} <span class="text-base font-normal" :class="planet.vitals[k]!.anomaly < 0 ? 'text-warning' : 'text-good'">{{ planet.vitals[k]!.anomaly > 0 ? '+' : '' }}{{ planet.vitals[k]!.anomaly.toFixed(2) }} vs normal</span></div>
                    <BandChart :points="planet.vitals[k]!.series" :reference="planet.vitals[k]!.normal_series" :width="300" :height="44" color="#38bdf8" />
                </template>
            </Card>
        </div>
        <p v-else class="text-ink-3">Collecting the first readings…</p>
    </AppLayout>
</template>
