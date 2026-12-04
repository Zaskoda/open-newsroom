<script setup lang="ts">
import { Link, usePoll } from '@inertiajs/vue3';
import AppLayout from '@/components/ww/AppLayout.vue';
import BandChart from '@/components/ww/BandChart.vue';
import Card from '@/components/ww/Card.vue';
import MapView from '@/components/ww/MapView.vue';
import { relative } from '@/lib/format';
import { LAYERS } from '@/lib/layers';
import type { MapFeature, SeriesChart } from '@/types/ww';

interface Count { all: number; active: number }
defineProps<{ mesh: {
    places: { id: number; place: string; km: number; meshtastic: Count; meshcore: Count; trend: SeriesChart }[];
    nearest: { name: string; kind: string; km: number; dir: string; role: string | null; seen: number | null }[];
    layers: Record<string, MapFeature[]>; here: { name: string; lat: number; lon: number } | null;
} }>();
usePoll(600_000);
// on this page the mesh layers start switched on
LAYERS.mesh_meshtastic.on = true;
LAYERS.mesh_meshcore.on = true;
</script>

<template>
    <AppLayout title="Mesh">
        <div class="grid gap-4 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
            <Card title="Public mesh radio nodes" note="Meshtastic (green) and MeshCore (cyan) · positions as their owners publish them">
                <MapView :layers="mesh.layers" :center="mesh.here ? [mesh.here.lon, mesh.here.lat] : [-89.6, 21]" :zoom="7" height="30rem" />
            </Card>
            <Card :title="`Nearest to ${mesh.here?.name ?? 'Here'}`" note="within 150 km">
                <ul v-if="mesh.nearest.length" class="space-y-1 text-sm">
                    <li v-for="n in mesh.nearest" :key="n.name + n.km" class="flex items-baseline gap-2">
                        <span class="inline-block h-2 w-2 shrink-0 rounded-full" :style="{ background: n.kind === 'MeshCore' ? LAYERS.mesh_meshcore.color : LAYERS.mesh_meshtastic.color }" />
                        <span class="min-w-0 flex-1 truncate">{{ n.name }} <span class="text-xs text-ink-3">{{ n.role }}</span></span>
                        <span class="shrink-0 text-xs text-ink-3 tabular">{{ n.km }} km {{ n.dir }} · {{ n.seen ? relative(n.seen) : 'never' }}</span>
                    </li>
                </ul>
                <p v-else class="text-sm text-ink-3">No public nodes within 150 km yet. Yours would be the first.</p>
            </Card>
            <Card title="Around your places" note="heard in the last day / all known · Meshtastic trend, 7 days" class="xl:col-span-2">
                <div class="grid gap-2 md:grid-cols-2">
                    <div v-for="p in mesh.places" :key="p.id" class="flex items-center gap-3 rounded-lg border border-line px-3 py-2">
                        <Link :href="`/locations/${p.id}`" class="w-32 shrink-0 font-medium hover:text-series-1">{{ p.place }}</Link>
                        <span class="w-40 shrink-0 text-sm tabular"><span :style="{ color: LAYERS.mesh_meshtastic.color }">{{ p.meshtastic.active }}/{{ p.meshtastic.all }}</span>
                            · <span :style="{ color: LAYERS.mesh_meshcore.color }">{{ p.meshcore.active }}/{{ p.meshcore.all }}</span> <span class="text-xs text-ink-3">≤{{ p.km }} km</span></span>
                        <BandChart :points="p.trend.points" :band="p.trend.band" :width="180" :height="32" color="#4ade80" />
                    </div>
                </div>
                <p class="mt-2 text-xs text-ink-3">Many nodes near a place going quiet together, with an internet outage reported there, raises a watch: a likely local power or network outage.</p>
            </Card>
        </div>
    </AppLayout>
</template>
