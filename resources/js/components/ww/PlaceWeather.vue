<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { aqiLevel, compass, temp, uvLevel, weatherLabel } from '@/lib/format';
import type { Place } from '@/types/ww';

defineProps<{ place: Place }>();
</script>

<template>
    <Link :href="`/locations/${place.id}`" class="block rounded-lg border border-line p-3 transition hover:border-ink-3">
        <div class="flex items-baseline justify-between">
            <span class="font-medium">{{ place.name }} <span v-if="place.is_home" class="text-xs tracking-wider text-warning uppercase">home</span></span>
            <span class="text-xs text-ink-3">{{ place.region }}</span>
        </div>
        <template v-if="place.weather">
            <div class="mt-1 flex items-center gap-2">
                <span class="text-3xl" :title="weatherLabel(place.weather.current.code).label">{{ weatherLabel(place.weather.current.code, place.weather.current.is_day).icon }}</span>
                <span class="text-xl font-semibold tabular">{{ temp(place.weather.current.temp) }}</span>
            </div>
            <div class="text-xs text-ink-2">{{ weatherLabel(place.weather.current.code).label }} · feels {{ Math.round(place.weather.current.feels) }}°C · {{ place.weather.current.humidity }}% RH</div>
            <div class="text-xs text-ink-3">
                Wind {{ Math.round(place.weather.current.wind) }} kt (gust {{ Math.round(place.weather.current.gust) }}) from {{ compass(place.weather.current.dir) }}
                <span v-if="place.weather.today"> · {{ Math.round(place.weather.today.min) }}–{{ Math.round(place.weather.today.max) }}°C today</span>
            </div>
            <div v-if="place.air?.aqi != null" class="text-xs text-ink-3">
                Air: <span class="font-medium" :style="{ color: aqiLevel(place.air.aqi).color }">AQI {{ place.air.aqi }} {{ aqiLevel(place.air.aqi).label }}</span>
                <template v-if="place.air.uv != null"> · <span class="font-medium" :style="{ color: uvLevel(place.air.uv).color }">UV {{ place.air.uv.toFixed(0) }} {{ uvLevel(place.air.uv).label }}</span></template>
                <span v-if="place.webcams.length"> · 📷 {{ place.webcams.length }} cams</span>
            </div>
        </template>
        <div v-else class="text-xs text-ink-3">no data yet</div>
    </Link>
</template>
