<script setup lang="ts">
/**
 * The zoomable map (MapLibre + OpenFreeMap tiles: free, no key). Every layer is a circle layer in its fixed colour
 * (lib/layers.ts); bigger = more severe. Click a dot for what it is. Layers switch on and off from the legend.
 * Used full size on /map and small on place pages (centred on the place).
 */
import 'maplibre-gl/dist/maplibre-gl.css';
import { Map as MLMap, NavigationControl, Popup, setWorkerUrl, type GeoJSONSource, type MapLayerMouseEvent } from 'maplibre-gl';
import workerUrl from 'maplibre-gl/dist/maplibre-gl-worker.mjs?url';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { relative } from '@/lib/format';
import { layerMeta } from '@/lib/layers';
import type { MapFeature } from '@/types/ww';

const props = withDefaults(defineProps<{ layers: Record<string, MapFeature[]>; center?: [number, number]; zoom?: number; height?: string; legend?: boolean }>(),
    { center: () => [-89.6, 21.0], zoom: 2.2, height: '70vh', legend: true });

const el = ref<HTMLDivElement | null>(null);
let map: MLMap | null = null;
const keys = computed(() => Object.keys(props.layers).filter((k) => props.layers[k]?.length));
const on = ref<Record<string, boolean>>(Object.fromEntries(Object.keys(props.layers).map((k) => [k, layerMeta(k).on])));

function geojson(k: string): GeoJSON.FeatureCollection {
    return { type: 'FeatureCollection', features: (props.layers[k] ?? []).map((f) => ({ type: 'Feature', id: undefined,
        geometry: { type: 'Point', coordinates: [f.lon, f.lat] }, properties: { ...f } })) };
}

function esc(s: string): string {
    return s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);
}

function draw(): void {
    if (!map) return;
    for (const k of keys.value) {
        const src = map.getSource(`src-${k}`) as GeoJSONSource | undefined;
        if (src) { src.setData(geojson(k)); continue; }
        const color = layerMeta(k).color;
        map.addSource(`src-${k}`, { type: 'geojson', data: geojson(k) });
        map.addLayer({ id: `lyr-${k}`, type: 'circle', source: `src-${k}`, layout: { visibility: on.value[k] ? 'visible' : 'none' }, paint: {
            'circle-color': color, 'circle-opacity': 0.85, 'circle-stroke-color': '#0b0f17', 'circle-stroke-width': 1,
            'circle-radius': ['interpolate', ['linear'], ['zoom'], 2, ['+', 3, ['*', 2, ['get', 'size']]], 8, ['+', 6, ['*', 3, ['get', 'size']]]],
        } });
        if (k === 'places') {
            map.addLayer({ id: `lbl-${k}`, type: 'symbol', source: `src-${k}`, minzoom: 4, layout: { 'text-field': ['get', 'title'], 'text-size': 12,
                'text-offset': [0, 1.1], 'text-anchor': 'top', visibility: on.value[k] ? 'visible' : 'none' },
                paint: { 'text-color': '#dbe4f0', 'text-halo-color': '#0b0f17', 'text-halo-width': 1.5 } });
        }
        map.on('click', `lyr-${k}`, (e: MapLayerMouseEvent) => {
            const p = e.features?.[0]?.properties as unknown as MapFeature;
            if (!p) return;
            const when = p.at ? `<div style="opacity:.7">${esc(relative(Number(p.at)))}</div>` : '';
            const link = p.url ? `<a href="${esc(p.url)}" ${p.url.startsWith('/') ? '' : 'target="_blank" rel="noreferrer"'} style="color:#60a5fa">open →</a>` : '';
            new Popup({ closeButton: false, maxWidth: '280px' }).setLngLat(e.lngLat)
                .setHTML(`<div style="color:#0b0f17;font-size:13px"><div style="font-weight:600">${esc(layerMeta(k).icon)} ${esc(p.title)}</div>${p.detail && p.detail !== 'null' ? `<div>${esc(String(p.detail))}</div>` : ''}${when}${link}</div>`)
                .addTo(map!);
        });
        map.on('mouseenter', `lyr-${k}`, () => (map!.getCanvas().style.cursor = 'pointer'));
        map.on('mouseleave', `lyr-${k}`, () => (map!.getCanvas().style.cursor = ''));
    }
}

function toggle(k: string): void {
    on.value[k] = !on.value[k];
    for (const id of [`lyr-${k}`, `lbl-${k}`]) if (map?.getLayer(id)) map.setLayoutProperty(id, 'visibility', on.value[k] ? 'visible' : 'none');
}

setWorkerUrl(workerUrl);   // Vite doesn't find MapLibre's worker by itself: hand it the bundled file

onMounted(() => {
    map = new MLMap({ container: el.value!, style: 'https://tiles.openfreemap.org/styles/dark', center: props.center, zoom: props.zoom,
        attributionControl: { compact: true } });
    map.addControl(new NavigationControl({ showCompass: false }), 'top-right');
    map.on('load', draw);
});
watch(() => props.layers, draw, { deep: false });
onBeforeUnmount(() => map?.remove());
</script>

<template>
    <div class="relative overflow-hidden rounded-xl border border-line" :style="{ height }">
        <div ref="el" class="h-full w-full" />
        <div v-if="legend" class="absolute top-2 left-2 z-10 max-h-[90%] overflow-auto rounded-lg border border-line bg-black/75 p-2 text-xs backdrop-blur">
            <button v-for="k in keys" :key="k" class="flex w-full items-center gap-2 rounded px-1.5 py-0.5 text-left hover:bg-white/10" :class="on[k] ? '' : 'opacity-40'" @click="toggle(k)">
                <span class="inline-block h-2.5 w-2.5 rounded-full" :style="{ background: layerMeta(k).color }" />
                <span>{{ layerMeta(k).label }}</span><span class="ml-auto pl-2 text-ink-3 tabular">{{ layers[k].length }}</span>
            </button>
        </div>
    </div>
</template>
