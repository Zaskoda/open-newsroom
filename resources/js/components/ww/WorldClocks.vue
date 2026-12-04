<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useNow } from '@/composables/useNow';
import { clock, hourInZone, temp, weatherLabel, weekday } from '@/lib/format';
import { relativeShort, utcLabel } from '@/lib/places';
import type { Place } from '@/types/ww';
import { computed } from 'vue';

const props = withDefaults(defineProps<{ places: Place[]; big?: boolean; limit?: number }>(), { big: false, limit: 12 });
// Here and Regulars only (the rest live on the Places page), compared with Here
const shown = computed(() => props.places.filter((p) => p.layer === 'here' || p.layer === 'regular').slice(0, props.limit));
const here = computed(() => props.places.find((p) => p.is_home));
const now = useNow();

/** Daytime from today's sunrise/sunset if we have it, otherwise 06–18 local. */
function isDay(p: Place): boolean {
    const t = props.places && p.weather?.today;
    if (t) return now.value.getTime() / 1000 > t.sunrise && now.value.getTime() / 1000 < t.sunset;
    const h = hourInZone(now.value, p.timezone);
    return h >= 6 && h < 18;
}
const offset = (p: Place) => (p.is_home ? utcLabel(p.clock.offset) : relativeShort(p, here.value) || utcLabel(p.clock.offset));
</script>

<template>
    <div class="grid gap-2" :class="big ? 'grid-cols-2 lg:grid-cols-3 gap-4' : 'grid-cols-2 sm:grid-cols-3 xl:grid-cols-6'">
        <Link v-for="p in shown" :key="p.id" :href="`/locations/${p.id}`"
            class="rounded-lg border px-3 py-2 transition hover:border-ink-3"
            :class="p.is_home ? 'border-warning/50 bg-warning/5' : 'border-line'">
            <div class="flex items-center gap-1.5 truncate text-ink-2" :class="big ? 'text-2xl' : 'text-sm'">
                <span :title="isDay(p) ? 'daytime' : 'night'">{{ isDay(p) ? '☀' : '☾' }}</span>
                <span class="truncate">{{ p.name }}</span>
                <span v-if="p.is_home" class="text-xs tracking-wider text-warning uppercase">here</span>
            </div>
            <div class="font-semibold tabular" :class="big ? 'text-7xl my-2' : 'text-3xl'">{{ clock(now, p.timezone) }}</div>
            <div class="flex justify-between gap-2 text-ink-3" :class="big ? 'text-xl' : 'text-xs'">
                <span>{{ weekday(now, p.timezone) }} · {{ offset(p) }}</span>
                <span v-if="p.weather" class="text-ink-2" :title="weatherLabel(p.weather.current.code).label">
                    {{ weatherLabel(p.weather.current.code, p.weather.current.is_day).icon }} {{ Math.round(p.weather.current.temp) }}°C
                </span>
            </div>
            <div v-if="big && p.weather" class="mt-1 text-lg text-ink-3">{{ temp(p.weather.current.temp) }} · wind {{ Math.round(p.weather.current.wind) }} kt</div>
        </Link>
    </div>
</template>
