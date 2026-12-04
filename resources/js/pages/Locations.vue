<script setup lang="ts">
/**
 * Places, by layer: Here, Regulars (places you switch between), Favorites (places you care about),
 * Noticed (minor interest). Each place opens its own page with everything known about it.
 */
import { Link, usePoll } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import PlaceWeather from '@/components/ww/PlaceWeather.vue';
import SummaryCard from '@/components/ww/SummaryCard.vue';
import WebcamGrid from '@/components/ww/WebcamGrid.vue';
import WorldMap from '@/components/ww/WorldMap.vue';
import { router } from '@inertiajs/vue3';
import { useNow } from '@/composables/useNow';
import { clock, weatherLabel } from '@/lib/format';
import { KIND_ICON, KIND_LABEL, byClock, nextChange, relativeTo, soonestChange } from '@/lib/places';
import type { Forecast, Place, Summaries } from '@/types/ww';

const props = defineProps<{ locations: Place[]; summaries: Summaries; hereForecast: Forecast | null }>();
usePoll(300_000, { only: ['locations', 'summaries'] });
const now = useNow(30_000);
const kind = ref<'all' | Place['kind']>('all');
const here = computed(() => props.locations.find((p) => p.is_home));
// within each layer, places are listed by their clocks: west to east (earliest local time first)
const by = (layer: Place['layer']) => byClock(props.locations.filter((p) => p.layer === layer && (kind.value === 'all' || p.kind === kind.value)));
const cams = computed(() => props.locations.filter((p) => p.layer === 'here' || p.layer === 'regular')
    .flatMap((p) => p.webcams.slice(0, 2).map((c) => ({ ...c, place: p.name }))));
const change = computed(() => soonestChange(props.locations.filter((p) => p.layer === 'here' || p.layer === 'regular')));
const kinds = computed(() => [...new Set(props.locations.map((p) => p.kind))]);
// the map: every place, coloured by layer; typing highlights matches, Enter or a click opens one
const LAYER_COLOR: Record<string, string> = { here: '#f0b429', regular: '#e8edf5', favorite: '#5b8def', noticed: '#8a94a6' };
const find = ref('');
const matches = computed(() => (find.value.trim().length < 2 ? [] : props.locations.filter((p) => `${p.name} ${p.region ?? ''} ${p.country ?? ''}`.toLowerCase().includes(find.value.trim().toLowerCase()))));
const points = computed(() => props.locations.map((p) => ({ id: p.id, lat: p.lat, lon: p.lon, label: p.name, here: p.is_home, color: LAYER_COLOR[p.layer],
    lit: matches.value.some((m) => m.id === p.id) })));
const open = (id: number) => router.visit(`/locations/${id}`);
const hereDays = computed(() => props.hereForecast?.daily?.slice(0, 6) ?? []);
</script>

<template>
    <AppLayout title="Places">
        <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
            <span class="text-ink-3">Kind:</span>
            <button v-for="k in ['all', ...kinds]" :key="k" class="rounded-full border px-3 py-0.5"
                :class="kind === k ? 'border-series-1 bg-series-1/15' : 'border-line text-ink-2'" @click="kind = k as any">
                {{ k === 'all' ? 'All' : `${KIND_ICON[k as Place['kind']]} ${KIND_LABEL[k as Place['kind']]}` }}</button>
            <Link href="/here" class="ml-auto rounded-lg border border-line px-3 py-1 hover:border-ink-3">📍 I'm somewhere else…</Link>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <template v-if="here">
                <div class="mb-1 text-xs tracking-wider text-warning uppercase">Here</div>
                <PlaceWeather :place="here" />
                <div v-if="hereDays.length" class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-6">
                    <div v-for="d in hereDays" :key="d.t" class="rounded-lg border border-line p-2 text-center">
                        <div class="text-xs text-ink-3">{{ new Intl.DateTimeFormat('en-US', { timeZone: here.timezone, weekday: 'short' }).format(new Date(d.t * 1000)) }}</div>
                        <div class="text-2xl">{{ weatherLabel(d.code).icon }}</div>
                        <div class="text-sm tabular">{{ Math.round(d.min) }}–{{ Math.round(d.max) }}°</div>
                        <div class="text-xs text-ink-3">rain {{ d.rain ?? 0 }}%</div>
                    </div>
                </div>
                <p v-if="change" class="mt-2 text-sm text-ink-3">⏰ Next clock change among your places:
                    <b class="text-ink-2">{{ new Date(change.at).toLocaleDateString('en-US', { month: 'short', day: 'numeric' }) }}</b> · {{ change.names.join(', ') }}</p>
                </template>

                <!-- the places you visit, right here to click into -->
                <h2 class="mt-5 mb-2 text-xs tracking-wider text-ink-3 uppercase">Regulars · places you switch between ({{ by('regular').length }})</h2>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <Link v-for="p in by('regular')" :key="p.id" :href="`/locations/${p.id}`" class="rounded-lg border border-line p-3 hover:border-ink-3">
                        <div class="flex items-baseline gap-2"><span class="font-semibold">{{ p.name }}</span>
                            <span class="text-xs text-ink-3">{{ KIND_ICON[p.kind] }} {{ p.region ?? p.country }}</span></div>
                        <div class="flex items-baseline gap-3">
                            <span class="text-3xl font-semibold tabular">{{ clock(now, p.timezone) }}</span>
                            <span class="text-sm text-ink-2">{{ relativeTo(p, here) }}</span>
                            <span v-if="p.weather" class="ml-auto text-lg">{{ weatherLabel(p.weather.current.code, p.weather.current.is_day).icon }} {{ Math.round(p.weather.current.temp) }}°</span>
                        </div>
                        <div v-if="p.clock.next" class="mt-1 text-xs text-ink-3">{{ nextChange(p, here) }}</div>
                    </Link>
                </div>
                <template v-if="by('favorite').length">
                    <h2 class="mt-5 mb-2 text-xs tracking-wider text-ink-3 uppercase">Favorites ({{ by('favorite').length }})</h2>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                        <Link v-for="p in by('favorite')" :key="p.id" :href="`/locations/${p.id}`" class="rounded-lg border border-line px-3 py-2 hover:border-ink-3">
                            <div class="font-semibold">{{ KIND_ICON[p.kind] }} {{ p.name }}</div>
                            <div class="text-sm text-ink-2 tabular">{{ clock(now, p.timezone) }} · {{ relativeTo(p, here) }}
                                <span v-if="p.weather"> · {{ Math.round(p.weather.current.temp) }}°</span></div>
                        </Link>
                    </div>
                </template>
            </div>
            <div class="grid content-start gap-4">
                <Card title="Map" :note="`${locations.length} places · click one to open it`">
                    <input v-model="find" type="search" placeholder="Find a place…" class="mb-2 w-full rounded-lg border border-line bg-surface px-3 py-1 text-sm"
                        @keydown.enter="matches[0] && open(matches[0].id)" />
                    <WorldMap :points="points" class="rounded-lg border border-line" @point="open" />
                    <div class="mt-2 flex flex-wrap gap-3 text-xs text-ink-3">
                        <span v-for="(c, l) in LAYER_COLOR" :key="l" class="inline-flex items-center gap-1"><span class="inline-block size-2 rounded-full" :style="{ background: c }" />{{ l === 'here' ? 'Here' : l === 'regular' ? 'Regulars' : l === 'favorite' ? 'Favorites' : 'Noticed' }}</span>
                        <span v-if="matches.length" class="ml-auto">{{ matches.length }} match{{ matches.length > 1 ? 'es' : '' }}<span v-if="matches.length <= 4">: {{ matches.map((m) => m.name).join(', ') }}</span> · Enter opens the first</span>
                    </div>
                </Card>
                <Card title="Weather brief" note="Here and Regulars" class="self-start"><SummaryCard :summary="summaries.locations_brief" /></Card>
            </div>
        </div>



        <h2 class="mt-6 mb-2 text-xs tracking-wider text-ink-3 uppercase">Noticed · minor interest ({{ by('noticed').length }})</h2>
        <div class="grid gap-x-6 gap-y-1 sm:grid-cols-2 lg:grid-cols-3">
            <Link v-for="p in by('noticed')" :key="p.id" :href="`/locations/${p.id}`" class="flex items-baseline gap-2 border-b border-line py-1.5 text-sm hover:text-series-1">
                <span>{{ KIND_ICON[p.kind] }}</span><span class="flex-1 truncate">{{ p.name }} <span class="text-ink-3">{{ p.country }}</span></span>
                <span class="tabular text-ink-2">{{ clock(now, p.timezone) }}</span>
                <span class="w-20 text-right text-xs text-ink-3">{{ relativeTo(p, here) }}</span>
                <span v-if="p.weather" class="w-10 text-right tabular">{{ Math.round(p.weather.current.temp) }}°</span>
            </Link>
        </div>

        <Card title="Live cameras" note="Here and Regulars · public road cameras, refresh every minute" class="mt-6">
            <WebcamGrid :cams="cams" cols="sm:grid-cols-2 lg:grid-cols-4" />
        </Card>
    </AppLayout>
</template>
