<script setup lang="ts">
import { usePoll } from '@inertiajs/vue3';
import AppLayout from '@/components/ww/AppLayout.vue';
import BandChart from '@/components/ww/BandChart.vue';
import Card from '@/components/ww/Card.vue';
import { relative } from '@/lib/format';
import type { SeriesChart } from '@/types/ww';

defineProps<{ travel: {
    faa: { updated?: string; delays: { airport: string; type: string; reason: string; avg: string; max: string; end: string; mine: boolean }[] };
    mine: string[]; overhead: { place: string; at: number; planes: { callsign: string; country: string; alt_m: number | null; kt: number | null; ground: boolean }[] } | null;
    overhead_trend: SeriesChart | null; advisories: { country: string; from: number; to: number; label: string; url: string; at: string }[];
} }>();
usePoll(300_000);
</script>

<template>
    <AppLayout title="Travel">
        <div class="grid gap-4 xl:grid-cols-3">
            <Card title="US airport delays" :note="`FAA · your airports first (${travel.mine.join(', ')})`" class="xl:col-span-2">
                <ul v-if="travel.faa.delays.length" class="space-y-1 text-sm">
                    <li v-for="(d, i) in travel.faa.delays" :key="i" class="flex gap-3" :class="d.mine ? 'font-medium text-warning' : ''">
                        <span class="w-12 shrink-0 tabular">✈ {{ d.airport }}</span><span class="w-56 shrink-0 text-ink-2">{{ d.type }}</span>
                        <span class="min-w-0 flex-1 truncate text-ink-3">{{ d.reason }}<span v-if="d.avg"> · avg {{ d.avg }}</span><span v-if="d.max"> · max {{ d.max }}</span></span></li>
                </ul>
                <p v-else class="text-sm text-good">No delays reported at US airports.</p>
            </Card>
            <Card :title="`Over ${travel.overhead?.place ?? 'Here'} right now`" :note="travel.overhead ? `OpenSky · ${relative(travel.overhead.at)}` : ''">
                <BandChart v-if="travel.overhead_trend" :points="travel.overhead_trend.points" :band="travel.overhead_trend.band" :width="300" :height="40" color="#cbd5e1" />
                <ul class="mt-2 space-y-1 text-sm"><li v-for="p in travel.overhead?.planes ?? []" :key="p.callsign" class="flex justify-between gap-2">
                    <span>✈ {{ p.callsign || '(no callsign)' }} <span class="text-xs text-ink-3">{{ p.country }}</span></span>
                    <span class="text-xs text-ink-3 tabular">{{ p.ground ? 'on the ground' : `${Math.round((p.alt_m ?? 0) * 3.281).toLocaleString()} ft · ${p.kt ?? '?'} kt` }}</span></li></ul>
                <p v-if="!(travel.overhead?.planes ?? []).length" class="text-sm text-ink-3">Clear sky.</p>
            </Card>
            <Card title="Travel advisories that changed" note="US State Department · last 30 days" class="xl:col-span-3">
                <ul v-if="travel.advisories.length" class="space-y-1 text-sm"><li v-for="a in travel.advisories" :key="a.country + a.at">
                    <a :href="a.url" target="_blank" rel="noreferrer" class="hover:text-series-1">{{ a.country }}</a>: level {{ a.from }} → <b :class="a.to > a.from ? 'text-warning' : 'text-good'">{{ a.to }}</b> <span class="text-ink-3">· {{ a.label }} · {{ relative(a.at) }}</span></li></ul>
                <p v-else class="text-sm text-ink-3">No changes in the last 30 days.</p>
            </Card>
        </div>
    </AppLayout>
</template>
