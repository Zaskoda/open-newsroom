<script setup lang="ts">
/**
 * Read one edition of a show without playing it: every segment, who speaks, every line, a label for each of its
 * pictures (click one to see it drawn as on air), the stories it told, and what it follows or is followed by.
 * "Watch from here" opens the player at that segment (/shows/{id}/watch?from={segment key}).
 */
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import BroadcastStage from '@/components/ww/BroadcastStage.vue';
import BroadcastPicture from '@/components/ww/BroadcastVisual.vue';
import Card from '@/components/ww/Card.vue';
import { dayLabel, editionName, mmss, STATUS, timeIn, writer } from '@/lib/shows';
import type { ShowInfo, ShowRow } from '@/lib/shows';
import type { BroadcastEdition, BroadcastVisual } from '@/types/ww';

const props = defineProps<{
    broadcast: BroadcastEdition & { status: string; error: string | null }; show: ShowInfo; summary: ShowRow; parent: ShowRow | null; children: ShowRow[];
    prev: number | null; next: number | null; stories: { id: number; title: string; kind: string | null }[]; tz: string;
}>();

const b = computed(() => props.broadcast);
const segSeconds = (s: { lines: { seconds: number }[] }) => s.lines.reduce((n, l) => n + (l.seconds || 0), 0);
// where each segment starts, for the timeline in the margin
const starts = computed(() => { let t = 0; return b.value.segments.map((s) => { const at = t; t += segSeconds(s); return at; }); });
const cast = computed(() => [...new Map(b.value.segments.flatMap((s) => s.lines).map((l) => [l.name, { name: l.name, role: l.role, speaker: l.speaker }])).values()]);

/** A picture, said in a few words (the chip under its line). */
function label(v: BroadcastVisual): string {
    const t = v.type;
    if (t === 'headline' || t === 'title' || t === 'story') return v.title ?? t;
    if (t === 'image') return v.caption ?? v.image?.alt ?? 'photo';
    if (t === 'map') return [...(v.places ?? []), ...(v.countries ?? [])].slice(0, 3).join(', ') || 'map';
    if (t === 'weather') return `weather · ${v.place ?? ''}`;
    if (t === 'list') return v.heading ?? 'list';
    if (t === 'markets') return `markets · ${(v.quotes ?? []).length}`;
    if (t === 'route') return `route · ${v.leg ?? ''} · ${(v.places ?? []).filter((p: { done?: boolean }) => p.done).length} of ${(v.places ?? []).length}`;
    if (t === 'leg') return `leg · ${v.title ?? v.leg ?? ''}`;
    if (t === 'hour') return `${v.hour}:00 · ${v.count} changed`;
    if (t === 'hour-item') return `${v.n} of ${v.of} · ${v.title ?? ''}`;
    if (t === 'finding') return v.title ?? v.stream ?? 'finding';
    if (t === 'rundown') return `running order · ${(v.items ?? []).length} · now ${Number(v.at ?? 0) + 1}`;
    if (t === 'tiles') return v.heading ?? 'readings';
    if (t === 'opening') return v.prepared_label ?? 'opening';
    return t;
}
const thumb = (v: BroadcastVisual) => (v.image?.url && ['image', 'headline', 'hour-item'].includes(v.type) ? (v.image.url as string) : null);

// one picture drawn as on air, in a box over the page
const open = ref<{ v: BroadcastVisual; seg: string } | null>(null);
const fakeNext = computed(() => ({ name: 'next', at: b.value.produced }));
const speakerColor: Record<string, string> = { anchor: '#3987e5', world: '#e66767', americas: '#2dd4bf', business: '#e8c547', science: '#a78bfa', tech: '#818cf8', cyber: '#38bdf8', politics_world: '#f59e0b', politics_us: '#ef4444',
    space: '#c084fc', trends: '#f472b6', weather: '#34d399' };
const colorOf = (s: string) => speakerColor[s] ?? (s.startsWith('field:') ? '#e8a33d' : s.startsWith('host:') ? '#34d399' : s.startsWith('data:') ? '#38bdf8' : '#9aa4b8');
</script>

<template>
    <AppLayout :title="`${show.title} · ${editionName(b.edition)}`">
        <div class="mb-3 flex flex-wrap items-center gap-3 text-sm">
            <Link :href="`/shows?show=${b.show ?? 'news'}`" class="text-ink-3 hover:text-ink">← {{ show.title }}</Link>
            <span class="ml-auto flex gap-3">
                <Link v-if="next" :href="`/shows/${next}`" class="text-ink-3 hover:text-ink">← Newer</Link>
                <Link v-if="prev" :href="`/shows/${prev}`" class="text-ink-3 hover:text-ink">Older →</Link>
            </span>
        </div>

        <header class="mb-4 flex flex-wrap items-end gap-x-6 gap-y-2">
            <div class="min-w-0">
                <div class="text-xs font-semibold tracking-widest text-ink-3 uppercase">{{ show.title }}</div>
                <h1 class="text-2xl font-semibold tracking-tight">{{ editionName(b.edition) }} · {{ dayLabel(b.date) }}</h1>
                <p class="text-sm text-ink-2"><span class="tabular">{{ timeIn(summary.created, tz) }} · {{ mmss(b.seconds) }}</span> · {{ b.segments.length }} segments ·
                    {{ writer(summary) }}<span v-if="b.status !== 'ready'" class="ml-2 rounded px-1.5 text-xs" :class="STATUS[b.status] ?? 'bg-line'">{{ b.status }}</span></p>
                <p v-if="b.error" class="text-sm text-critical">{{ b.error }}</p>
            </div>
            <a v-if="b.status === 'ready'" :href="`/shows/${b.id}/watch`" class="ml-auto rounded-lg bg-series-1 px-4 py-1.5 font-semibold text-black hover:opacity-90">▶ Watch</a>
        </header>

        <div class="grid gap-4 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
            <Card title="The rundown" :note="b.segments.length ? 'every line, as it was said' : 'no segments: nothing was produced'">
                <section v-for="(s, si) in b.segments" :key="`${s.key}-${si}`" class="mb-6 scroll-mt-20" :id="`seg-${s.key}`">
                    <h3 class="mb-2 flex flex-wrap items-baseline gap-x-3 text-lg font-semibold">
                        <span class="text-sm font-normal text-ink-3 tabular">{{ mmss(starts[si]) }}</span>{{ s.title }}
                        <span class="text-xs font-normal text-ink-3">{{ mmss(segSeconds(s)) }}</span>
                        <a v-if="b.status === 'ready'" :href="`/shows/${b.id}/watch?from=${encodeURIComponent(s.key)}`" class="ml-auto text-sm font-normal text-series-1 hover:underline">▶ Watch from here</a>
                    </h3>
                    <div v-for="(l, li) in s.lines" :key="li" class="mb-3 border-l-2 pl-3" :style="{ borderColor: colorOf(l.speaker) }">
                        <div class="text-xs font-semibold" :style="{ color: colorOf(l.speaker) }">{{ l.name }} <span class="font-normal text-ink-3">· {{ l.role }}</span>
                            <Link v-if="l.story_id" :href="`/stories/${l.story_id}`" class="ml-1 font-normal text-ink-2 hover:text-series-1">· {{ l.chyron ?? 'the story' }} →</Link>
                            <span v-else-if="l.kicker" class="ml-1 font-normal text-ink-3">· {{ l.kicker }}</span></div>
                        <p class="text-[16px] leading-relaxed">{{ l.text }}</p>
                        <div v-if="l.visuals?.length" class="mt-1 flex flex-wrap gap-1.5">
                            <button v-for="(v, vi) in l.visuals" :key="vi" class="flex max-w-xs items-center gap-1.5 rounded-md border border-line bg-surface px-1.5 py-0.5 text-xs text-ink-2 hover:border-ink-3"
                                :title="`Show this picture as it was on air (${v.type})`" @click="open = { v, seg: s.title }">
                                <img v-if="thumb(v)" :src="thumb(v)!" alt="" referrerpolicy="no-referrer" class="h-6 w-9 rounded object-cover" loading="lazy" />
                                <span class="text-ink-3">{{ v.type }}</span><span class="truncate">{{ label(v) }}</span>
                            </button>
                        </div>
                    </div>
                </section>
            </Card>

            <div class="flex flex-col gap-4 self-start xl:sticky xl:top-28">
                <Card v-if="parent" title="It follows">
                    <Link :href="`/shows/${parent.id}`" class="hover:text-series-1">{{ parent.title }} · {{ editionName(parent.edition) }}, {{ dayLabel(parent.date) }}</Link>
                    <span class="text-sm text-ink-3"> · {{ mmss(parent.seconds) }}</span>
                </Card>
                <Card v-if="children.length" title="After it">
                    <div v-for="c in children" :key="c.id" class="flex items-center gap-3">
                        <Link :href="`/shows/${c.id}`" class="hover:text-series-1">⌖ {{ c.title }}</Link>
                        <span class="text-sm text-ink-3">{{ mmss(c.seconds) }} · {{ c.places }} places<template v-if="c.status !== 'ready'"> · {{ c.status }}</template></span>
                        <a v-if="c.status === 'ready'" :href="`/shows/${c.id}/watch`" class="ml-auto text-sm text-series-1">▶ Watch</a>
                    </div>
                    <p v-if="b.show === 'news'" class="mt-2 text-xs text-ink-3">The player adds it before the close when Places is on.</p>
                </Card>
                <Card title="In this edition" :note="`${b.segments.length} segments`">
                    <ol class="space-y-1">
                        <li v-for="(s, si) in b.segments" :key="`${s.key}-${si}`" class="flex gap-2"><span class="w-12 shrink-0 text-sm text-ink-3 tabular">{{ mmss(starts[si]) }}</span>
                            <a :href="`#seg-${s.key}`" class="hover:text-series-1">{{ s.title }}</a></li>
                    </ol>
                </Card>
                <Card v-if="stories.length" title="Stories it told">
                    <ul class="space-y-1"><li v-for="st in stories" :key="st.id"><Link :href="`/stories/${st.id}`" class="hover:text-series-1">{{ st.title }}</Link></li></ul>
                </Card>
                <Card title="Who was on">
                    <ul class="space-y-0.5 text-sm"><li v-for="p in cast" :key="p.name"><span :style="{ color: colorOf(p.speaker) }">{{ p.name }}</span> <span class="text-ink-3">· {{ p.role }}</span></li></ul>
                    <Link href="/cast" class="mt-2 inline-block text-xs text-ink-3 hover:text-ink">The cast →</Link>
                </Card>
            </div>
        </div>

        <!-- one picture, as on air -->
        <div v-if="open" class="fixed inset-0 z-50 grid place-items-center bg-black/80 p-6" @click.self="open = null">
            <div class="w-full max-w-5xl">
                <div class="mb-2 flex items-center text-sm text-ink-2">{{ open.seg }} · {{ open.v.type }}<button class="ml-auto text-ink-3 hover:text-ink" @click="open = null">Close ✕</button></div>
                <div class="aspect-video w-full overflow-hidden rounded-xl border border-line bg-[#0b1020]">
                    <BroadcastStage><BroadcastPicture :visual="open.v" :edition="b.edition" :seg-title="open.seg" :next="fakeNext" :tz="tz" /></BroadcastStage>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
