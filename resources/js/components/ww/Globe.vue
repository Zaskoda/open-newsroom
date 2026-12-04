<script setup lang="ts">
/**
 * 3D globe (globe.gl / three.js). Rendering happens in the browser's GPU,
 * so it costs the server nothing. Layers:
 *   country outlines · events (colour = severity) · pulsing rings on serious events
 *   upcoming launch pads · ISS position + ground track · your locations · military aircraft (grey)
 */
import Globe from 'globe.gl';
import type { GlobeInstance } from 'globe.gl';
import { feature } from 'topojson-client';
import countries from 'world-atlas/countries-110m.json';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { GlobeData, Place, WWEvent } from '@/types/ww';

const props = withDefaults(defineProps<{
    data: GlobeData; places?: Place[]; autoRotate?: boolean; focus?: { lat: number; lon: number } | null;
}>(), { places: () => [], autoRotate: true, focus: null });

const el = ref<HTMLDivElement>();
let globe: GlobeInstance | null = null;
let resize: ResizeObserver | null = null;

// Rotation pauses while the pointer is over the globe (so points can be hovered),
// and for 30 s after a drag/zoom; it resumes 3 s after the pointer leaves.
let hovering = false;
let lastInteraction = 0;
let resumeTimer: ReturnType<typeof setTimeout> | undefined;
function setRotate(on: boolean) {
    if (!globe) return;
    globe.controls().autoRotate = on;
    el.value?.setAttribute('data-rotating', String(on));   // visible state, handy for debugging/tests
}
function holdRotation(resumeInMs?: number) {
    if (!globe) return;
    setRotate(false);
    clearTimeout(resumeTimer);
    if (resumeInMs !== undefined) {
        resumeTimer = setTimeout(() => {
            if (globe && !hovering) setRotate(props.autoRotate);
        }, resumeInMs);
    }
}
const onEnter = () => { hovering = true; holdRotation(); };
const onLeave = () => { hovering = false; holdRotation(Math.max(3000, lastInteraction + 30_000 - Date.now())); };

const SEV = ['#0ca30c', '#fab219', '#ec835a', '#d03b3b'];   // status palette
const esc = (s: string) => s.replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[c]!);
const tip = (title: string, sub = '') => `<div style="background:#1a1a19;border:1px solid #2c2c2a;padding:6px 8px;border-radius:6px;font:12px system-ui;color:#f0efec;max-width:260px">${esc(title)}${sub ? `<div style="color:#c3c2b7;margin-top:2px">${esc(sub)}</div>` : ''}</div>`;

type Pt = { lat: number; lng: number; color: string; r: number; alt: number; label: string; url?: string | null };

function points(): Pt[] {
    const ev: Pt[] = props.data.events.filter((e) => e.lat !== null && e.lon !== null).map((e: WWEvent) => ({
        lat: e.lat!, lng: e.lon!, color: SEV[e.severity] ?? SEV[0],
        r: e.kind === 'earthquake' ? Math.max(0.15, ((e.magnitude ?? 3) - 2) * 0.12) : 0.35 + e.severity * 0.1,
        alt: 0.01 + e.severity * 0.01, url: e.url,
        label: tip(e.title, `${e.type_name ?? e.kind} · ${new Date(e.at).toUTCString().slice(5, 22)} UTC`),
    }));
    const launches: Pt[] = props.data.launches.map((l) => ({
        lat: l.latitude!, lng: l.longitude!, color: '#3987e5', r: 0.3, alt: 0.02,
        label: tip(`🚀 ${l.name}`, `${l.location ?? ''} · ${new Date(l.net).toUTCString().slice(5, 22)} UTC`),
    }));
    const iss: Pt[] = props.data.iss ? [{ lat: props.data.iss.current.lat, lng: props.data.iss.current.lon, color: '#f0efec',
        r: 0.45, alt: 0.08, label: tip('ISS', `${props.data.iss.current.alt_km} km · ${props.data.iss.current.speed_kmh} km/h`) }] : [];
    const aircraft: Pt[] = (props.data.aircraft ?? []).map((a) => ({
        lat: a.lat, lng: a.lon, color: '#8a897f', r: 0.1, alt: 0.002,   // flat dots: there can be hundreds
        label: tip(`✈ ${a.flight ?? 'military aircraft'}`, [a.desc ?? a.type, a.alt_ft ? `${a.alt_ft.toLocaleString()} ft` : ''].filter(Boolean).join(' · ')),
    }));
    return [...aircraft, ...ev, ...launches, ...iss];
}

function update() {
    if (!globe) return;
    globe.pointsData(points());
    globe.ringsData(props.data.events.filter((e) => e.severity >= 2 && e.lat !== null)
        .map((e) => ({ lat: e.lat, lng: e.lon, color: SEV[e.severity] })));
    const track = props.data.iss?.track ?? [];
    globe.pathsData(track.length > 1 ? [track.map(([lat, lon]) => [lat, lon])] : []);
    // the globe's built-in label font has no accented letters: Bogotá → Bogota
    globe.labelsData(props.places.map((p) => ({ lat: p.lat, lng: p.lon, home: p.is_home,
        text: p.name.normalize('NFD').replace(/\p{M}/gu, '') })));
}

onMounted(() => {
    const g = new Globe(el.value!, { rendererConfig: { antialias: true, alpha: true } });
    globe = g;
    g.backgroundColor('rgba(0,0,0,0)')
        .showAtmosphere(true).atmosphereColor('#3987e5').atmosphereAltitude(0.15)
        .polygonsData((feature(countries as any, (countries as any).objects.countries) as any).features)
        .polygonCapColor(() => '#1f2a37').polygonSideColor(() => 'rgba(0,0,0,0)')
        .polygonStrokeColor(() => '#3a4a5c').polygonAltitude(0.004)
        .pointLat('lat').pointLng('lng').pointColor('color').pointRadius('r').pointAltitude('alt')
        .pointLabel('label').pointsMerge(false)
        .onPointClick((p: any) => p.url && window.open(p.url, '_blank'))
        .ringColor((r: any) => (t: number) => `${r.color}${Math.round((1 - t) * 200).toString(16).padStart(2, '0')}`)
        .ringMaxRadius(4).ringPropagationSpeed(1.5).ringRepeatPeriod(1400)
        .pathPoints((p: any) => p).pathPointLat((p: any) => p[0]).pathPointLng((p: any) => p[1])
        .pathColor(() => ['rgba(240,239,236,0.05)', 'rgba(240,239,236,0.7)']).pathStroke(1.5)
        .pathDashLength(0.02).pathDashGap(0.01).pathDashAnimateTime(0)
        .labelLat('lat').labelLng('lng').labelText('text').labelSize(0.9).labelDotRadius(0.35)
        .labelColor((l: any) => (l.home ? '#fab219' : '#c3c2b7')).labelResolution(2).labelAltitude(0.01);
    (g.globeMaterial() as any).color.set('#0b1622');
    const c = g.controls();
    setRotate(props.autoRotate);
    c.autoRotateSpeed = 0.35;
    c.enableZoom = true;
    c.addEventListener('start', () => { lastInteraction = Date.now(); holdRotation(); });
    el.value!.addEventListener('pointerenter', onEnter);
    el.value!.addEventListener('pointerleave', onLeave);
    const home = props.places.find((p) => p.is_home);
    g.pointOfView({ lat: home?.lat ?? 20, lng: home?.lon ?? -90, altitude: 1.55 }, 0);
    resize = new ResizeObserver(([e]) => g.width(e.contentRect.width).height(e.contentRect.height));
    resize.observe(el.value!);
    update();
});

watch(() => [props.data, props.places], update, { deep: false });
watch(() => props.focus, (f) => f && globe?.pointOfView({ lat: f.lat, lng: f.lon, altitude: 1.6 }, 2500));
watch(() => props.autoRotate, (v) => globe && !hovering && setRotate(v));

onBeforeUnmount(() => {
    clearTimeout(resumeTimer);
    el.value?.removeEventListener('pointerenter', onEnter);
    el.value?.removeEventListener('pointerleave', onLeave);
    resize?.disconnect();
    globe?._destructor();
    globe = null;
});
</script>

<template>
    <div ref="el" class="h-full w-full overflow-hidden" />
</template>
