<script setup lang="ts">
/** The Broadcast as text: every edition's script, by segment and speaker, with each line playable. */
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import { relative, writtenBy } from '@/lib/format';
import type { BroadcastEdition } from '@/types/ww';

const props = defineProps<{ edition: BroadcastEdition | null; editions: { id: number; edition: string; date: string; seconds: number; status: string }[]; next: { name: string; at: string } }>();
const player = typeof Audio !== 'undefined' ? new Audio() : null;
const playing = ref<string | null>(null);
const all = computed(() => (props.edition?.segments ?? []).flatMap((s) => s.lines.map((l, i) => ({ key: `${s.key}-${i}`, url: l.url }))));
function playFrom(key: string) {
    if (!player) return;
    if (playing.value === key) { player.pause(); playing.value = null; return; }
    const i = all.value.findIndex((x) => x.key === key);
    const go = (n: number) => {
        const x = all.value[n];
        if (!x) { playing.value = null; return; }
        if (!x.url) return go(n + 1);
        playing.value = x.key;
        player.src = x.url;
        player.onended = () => go(n + 1);
        void player.play();
    };
    go(i);
}
const label = (e: { edition: string; date: string }) => `${new Date(e.date + 'T12:00:00').toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' })} · ${e.edition}`;
const mins = (s: number) => `${Math.round(s / 60)} min`;
const color: Record<string, string> = { anchor: '#3987e5', world: '#e66767', americas: '#2dd4bf', business: '#e8c547', science: '#a78bfa', tech: '#818cf8', cyber: '#38bdf8', politics_world: '#f59e0b', politics_us: '#ef4444', space: '#c084fc', trends: '#f472b6', weather: '#34d399' };
</script>

<template>
    <AppLayout title="Briefing">
        <nav class="mb-4 flex flex-wrap items-center gap-1.5" aria-label="Editions">
            <Link v-for="e in editions" :key="e.id" :href="`/briefing?id=${e.id}`" class="rounded-lg border px-3 py-1 text-sm capitalize"
                :class="edition?.id === e.id ? 'border-series-1 bg-series-1/10' : 'border-line text-ink-2 hover:border-ink-3'">{{ label(e) }}<span v-if="e.status !== 'ready'" class="text-ink-3"> ({{ e.status }})</span></Link>
            <span class="ml-auto text-sm text-ink-3">next: the {{ next.name }} edition, {{ relative(next.at) }} · <a v-if="edition" :href="`/kiosk/broadcast?id=${edition.id}`" target="_blank" class="text-series-1">▶ watch this edition ↗</a> ·
                <a href="/kiosk/broadcast" target="_blank" class="text-series-1">live kiosk ↗</a></span>
        </nav>
        <p v-if="!edition" class="text-sm text-ink-3">No edition yet. Editions are produced for 06:30, 13:00 and 19:30, or use "Produce a Broadcast edition now" on the admin page.</p>
        <div v-else class="grid gap-4 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
            <Card :title="`The ${edition.edition} edition`" :note="`${mins(edition.seconds)} · written by ${writtenBy(edition.model)} · produced ${relative(edition.produced)}`">
                <section v-for="s in edition.segments" :key="s.key" class="mb-5">
                    <h3 class="mb-2 text-lg font-semibold">
                        <Link v-if="s.visual.type === 'story'" :href="`/stories/${s.visual.id}`" class="hover:text-series-1">{{ s.title }}</Link><template v-else>{{ s.title }}</template>
                    </h3>
                    <div v-for="(l, i) in s.lines" :key="i" class="mb-2 flex gap-3">
                        <button class="mt-0.5 h-7 w-7 shrink-0 rounded-full border border-line text-sm hover:border-ink-3 disabled:opacity-40" :disabled="!l.url"
                            :aria-label="`Play from ${l.name}`" @click="playFrom(`${s.key}-${i}`)">{{ playing === `${s.key}-${i}` ? '■' : '▶' }}</button>
                        <div class="min-w-0">
                            <div class="text-xs font-semibold" :style="{ color: color[l.speaker] ?? '#8a94a6' }">{{ l.name }} <span class="font-normal text-ink-3">· {{ l.role }}</span>
                                <Link v-if="l.story_id && l.chyron" :href="`/stories/${l.story_id}`" class="ml-1 font-normal text-ink-2 hover:text-series-1">· {{ l.chyron }}</Link></div>
                            <p class="text-[16px] leading-relaxed">{{ l.text }}</p>
                        </div>
                    </div>
                </section>
            </Card>
            <Card title="In this edition">
                <ol class="list-decimal space-y-1.5 pl-5">
                    <li v-for="s in edition.segments" :key="s.key"><button class="text-left hover:text-series-1" @click="playFrom(`${s.key}-0`)">{{ s.title }}</button>
                        <span class="ml-1 text-xs text-ink-3">{{ Math.round(s.lines.reduce((a, l) => a + l.seconds, 0)) }} s</span></li>
                </ol>
                <p class="mt-4 text-xs text-ink-3">Stories are written one at a time from each story's own coverage and fact cards. Weather, markets and trends come straight from the data. <Link href="/cast" class="text-series-1">Change the cast's voices →</Link></p>
            </Card>
        </div>
    </AppLayout>
</template>
