<script setup lang="ts">
/**
 * A place's dossier: what is around it, nearest and most unusual first. Quiet sections shrink to one line or
 * disappear. compact: one row of tiles for Today ("around you now"). Numbers come with their cause or their normal.
 */
import { computed } from 'vue';
import MapView from '@/components/ww/MapView.vue';
import Sparkline from '@/components/ww/Sparkline.vue';
import WatchCard from '@/components/ww/WatchCard.vue';
import { relative } from '@/lib/format';
import { layerMeta } from '@/lib/layers';
import type { Around, Reading } from '@/types/ww';

const props = defineProps<{ around: Around; name: string; lat?: number; lon?: number; compact?: boolean }>();
const a = computed(() => props.around);
const aqiColor = (v: number) => (v <= 50 ? 'text-good' : v <= 100 ? 'text-warning' : 'text-critical');
const unusual = (r: Reading | null | undefined) => r?.z !== null && r?.z !== undefined && Math.abs(r.z) >= 2;
const normal = (r: Reading | null | undefined, unit = '') => (r?.band ? `normal ${r.band[0]}–${r.band[1]}${unit}` : 'learning what is normal');
const kindIcon = (k: string) => ({ earthquake: layerMeta('quakes').icon, volcano: '🌋', fire: '🔥', eonet: '◆' } as Record<string, string>)[k] ?? '•';
const nearestQuake = computed(() => a.value.ground.find((e) => e.kind === 'earthquake') ?? null);
const waveSeries = computed(() => (a.value.sea?.next ?? []).map((h) => h.waves ?? 0));
const seaPeak = computed(() => Math.max(0, ...waveSeries.value));
</script>

<template>
    <!-- ===== compact: one row for Today ===== -->
    <div v-if="compact" class="grid grid-cols-2 gap-2 md:grid-cols-4">
        <div v-if="a.sea?.now" class="rounded-lg border border-line px-3 py-2">
            <div class="text-xs text-ink-3">Sea · {{ a.sea.name }}</div>
            <div class="font-semibold tabular">{{ a.sea.now.wave_height?.toFixed(1) }} m waves <span v-if="a.sea.now.sea_surface_temperature" class="font-normal text-ink-2">· {{ Math.round(a.sea.now.sea_surface_temperature) }}°C</span></div>
            <div class="text-xs text-ink-3">next 24 h up to {{ seaPeak.toFixed(1) }} m</div>
        </div>
        <div v-if="a.air" class="rounded-lg border border-line px-3 py-2">
            <div class="text-xs text-ink-3">Air</div>
            <div class="font-semibold tabular"><span :class="aqiColor(a.air.aqi.v)">AQI {{ Math.round(a.air.aqi.v) }}</span> <span class="font-normal text-ink-2">· {{ a.air.cause }}</span></div>
            <div class="text-xs text-ink-3">dust {{ Math.round(a.air.dust) }} µg/m³</div>
        </div>
        <div class="rounded-lg border border-line px-3 py-2">
            <div class="text-xs text-ink-3">Ground · within {{ a.profile.quake_km }} km</div>
            <div v-if="nearestQuake" class="truncate font-semibold">{{ kindIcon('earthquake') }} M{{ nearestQuake.mag?.toFixed(1) }} · {{ nearestQuake.km }} km {{ nearestQuake.dir }}</div>
            <div v-else class="font-semibold text-good">Quiet</div>
            <div class="text-xs text-ink-3">{{ nearestQuake ? relative(nearestQuake.at) : 'no quakes in 3 days' }}</div>
        </div>
        <div class="rounded-lg border border-line px-3 py-2">
            <div class="text-xs text-ink-3">Storm energy</div>
            <div class="font-semibold tabular" :class="(a.cape?.v ?? 0) >= 2500 ? 'text-warning' : ''">{{ a.cape ? ((a.cape.v >= 2500 ? 'Strong' : a.cape.v >= 1000 ? 'Moderate' : 'Low') + ' · ' + Math.round(a.cape.v)) : '–' }}</div>
            <div class="text-xs text-ink-3">CAPE, J/kg: thunderstorm fuel</div>
        </div>
    </div>

    <!-- ===== full dossier ===== -->
    <div v-else class="grid gap-4 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
        <MapView v-if="a.layers && lat !== undefined && lon !== undefined" :layers="a.layers" :center="[lon, lat]" :zoom="5" height="24rem" />
        <div class="grid content-start gap-3">
            <WatchCard v-for="w in a.watches" :key="w.id" :w="w" />
            <!-- sea -->
            <div v-if="a.sea?.now" class="rounded-xl border border-line p-3">
                <div class="mb-1 flex items-baseline justify-between"><b>⚓ Sea at {{ a.sea.name }}</b><span class="text-xs text-ink-3">{{ normal(a.sea.waves, ' m') }}</span></div>
                <div class="flex items-center justify-between gap-3">
                    <div class="tabular"><span class="text-xl font-semibold" :class="unusual(a.sea.waves) ? 'text-warning' : ''">{{ a.sea.now.wave_height?.toFixed(1) }} m</span> waves
                        <span class="text-ink-2">· {{ a.sea.now.wave_period?.toFixed(0) }} s<span v-if="a.sea.now.sea_surface_temperature"> · water {{ a.sea.now.sea_surface_temperature.toFixed(1) }}°C</span></span></div>
                    <Sparkline :values="waveSeries" :width="120" :height="28" color="#38bdf8" />
                </div>
                <div class="text-xs text-ink-3">next 24 h up to {{ seaPeak.toFixed(1) }} m<span v-if="a.sea.buoy"> · nearest buoy {{ a.sea.buoy.km }} km: <a v-if="a.sea.buoy.url" :href="a.sea.buoy.url" target="_blank" rel="noreferrer" class="hover:text-ink-2">{{ a.sea.buoy.summary }}</a></span></div>
            </div>
            <!-- air -->
            <div v-if="a.air" class="rounded-xl border border-line p-3">
                <div class="mb-1 flex items-baseline justify-between"><b>🌫 Air</b><span class="text-xs text-ink-3">{{ normal(a.air.aqi) }}</span></div>
                <div><span class="text-xl font-semibold tabular" :class="aqiColor(a.air.aqi.v)">AQI {{ Math.round(a.air.aqi.v) }}</span> <span class="text-ink-2">· {{ a.air.cause }}</span></div>
                <div class="text-xs text-ink-3 tabular">dust {{ Math.round(a.air.dust) }} µg/m³ · fine particles {{ a.air.pm2_5?.toFixed(0) ?? '–' }} µg/m³ · haze {{ a.air.aod?.toFixed(2) ?? '–' }}</div>
            </div>
            <!-- ground and nature -->
            <div class="rounded-xl border border-line p-3">
                <b>Ground and nature nearby</b>
                <ul v-if="a.ground.length || a.nature.length" class="mt-1 space-y-1 text-sm">
                    <li v-for="(e, i) in [...a.ground, ...a.nature]" :key="i" class="flex gap-2">
                        <span>{{ kindIcon(e.kind) }}</span>
                        <component :is="e.url ? 'a' : 'span'" :href="e.url ?? undefined" target="_blank" rel="noreferrer" class="min-w-0 flex-1 truncate hover:text-series-1">{{ e.title }}</component>
                        <span class="shrink-0 text-xs text-ink-3 tabular">{{ e.km }} km {{ e.dir }} · {{ relative(e.at) }}</span>
                    </li>
                </ul>
                <p v-else class="text-sm text-good">Quiet: no quakes within {{ a.profile.quake_km }} km in 3 days, no volcanoes, fires or tracked storms near.</p>
            </div>
            <div class="flex flex-wrap gap-x-4 text-xs text-ink-3">
                <span v-if="a.cape">⛈ storm energy {{ Math.round(a.cape.v) }} J/kg ({{ a.cape.v >= 2500 ? 'strong' : a.cape.v >= 1000 ? 'moderate' : 'low' }})</span>
                <span v-if="a.river">〰 rivers {{ a.river.v.toFixed(1) }} m³/s <span :class="unusual(a.river) ? 'text-warning' : ''">({{ normal(a.river, ' m³/s') }})</span></span>
                <span v-if="a.profile.airport">✈ {{ a.profile.airport }}</span>
            </div>
        </div>
    </div>
</template>
