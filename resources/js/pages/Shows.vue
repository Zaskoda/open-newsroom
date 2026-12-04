<script setup lang="ts">
/**
 * Shows: the list before the player (docs/PLAN-NAVIGATION.md Phase 1, principle 2). A tab per show in
 * config/shows.php, plus The Grand Tour (a recording made of two shows): the tabs are the section's (AppLayout). Rows newest first, grouped by day: when it
 * went out, how long, what it said first, who presented, who wrote it, its status, what hangs off it (a news
 * edition's places report; a show's parent). Every row can be watched or read; "Watch the latest" is a shortcut on
 * top, never the only door.
 */
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import EditionGlyph from '@/components/ww/EditionGlyph.vue';
import { byDay, dayLabel, editionName, mmss, STATUS, timeIn, writer } from '@/lib/shows';
import type { ShowInfo, ShowRow, TourRow } from '@/lib/shows';

const props = defineProps<{
    shows: ShowInfo[]; recordings: { key: string; title: string; about: string; when: string; parts: string[] }[];
    tab: string; page: number; more: boolean; counts: Record<string, number>; latest: string | null;
    rows: ShowRow[]; tours: TourRow[]; tz: string;
}>();

const current = computed(() => props.shows.find((s) => s.key === props.tab) ?? props.recordings.find((r) => r.key === props.tab) ?? null);
const isTour = computed(() => props.recordings.some((r) => r.key === props.tab));
const days = computed(() => byDay(props.rows));
const tourDays = computed(() => byDay(props.tours));
const pageHref = (p: number) => `/shows?show=${encodeURIComponent(props.tab)}${p > 1 ? `&page=${p}` : ''}`;
// a news edition's glyph by its name; other shows have no edition names to draw
const glyph = (r: ShowRow) => ['morning', 'midday', 'evening', 'overnight'].includes(r.edition);
</script>

<template>
    <AppLayout title="Shows">
        <header v-if="current" class="mb-4 flex flex-wrap items-end gap-x-6 gap-y-2">
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold tracking-tight">{{ current.title }}</h1>
                <p class="text-sm text-ink-2">{{ current.about }} <span class="text-ink-3">· {{ current.when }}<template v-if="counts[tab]"> · {{ counts[tab] }} kept</template></span></p>
            </div>
            <a v-if="latest" :href="latest" class="ml-auto rounded-lg bg-series-1 px-4 py-1.5 font-semibold text-black hover:opacity-90">▶ Watch the latest</a>
            <a href="/screens/broadcast" target="_blank" class="text-sm text-ink-3 hover:text-ink" title="The unattended screen: the newest news edition, on a loop">Broadcast screen ↗</a>
        </header>

        <!-- The Grand Tour: a day's Rounds and Long Way Round, played as one -->
        <template v-if="isTour">
            <p v-if="!tours.length" class="text-sm text-ink-3">No Grand Tour yet: it needs a day with both The Rounds and The Long Way Round ready.</p>
            <section v-for="d in tourDays" :key="d.date" class="mb-5">
                <h2 class="mb-2 text-xs font-semibold tracking-widest text-ink-3 uppercase">{{ dayLabel(d.date) }}</h2>
                <div v-for="t in d.rows" :key="t.watch" class="flex flex-wrap items-center gap-x-5 gap-y-2 rounded-xl border border-line bg-panel px-4 py-3">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">{{ t.first.title }} <span class="text-ink-3">then</span> {{ t.second.title }}</div>
                        <div class="text-sm text-ink-3"><span class="tabular">{{ mmss(t.seconds) }}</span> · {{ t.first.places + t.second.places }} places ·
                            <Link :href="`/shows/${t.first.id}`" class="hover:text-ink">read the first</Link> · <Link :href="`/shows/${t.second.id}`" class="hover:text-ink">read the second</Link></div>
                    </div>
                    <a :href="t.watch" class="rounded-lg border border-series-1 px-3 py-1 text-sm text-series-1 hover:bg-series-1/10">▶ Watch</a>
                </div>
            </section>
        </template>

        <template v-else>
            <p v-if="!rows.length" class="text-sm text-ink-3">Nothing of this show yet.<template v-if="current?.when"> It runs: {{ current.when }}.</template></p>
            <section v-for="d in days" :key="d.date" class="mb-5">
                <h2 class="mb-2 text-xs font-semibold tracking-widest text-ink-3 uppercase">{{ dayLabel(d.date) }} <span class="font-normal tracking-normal normal-case">· {{ d.rows.length }}</span></h2>
                <div class="overflow-hidden rounded-xl border border-line bg-panel">
                    <article v-for="r in d.rows" :key="r.id" class="flex flex-wrap items-start gap-x-5 gap-y-2 border-t border-line/70 px-4 py-3 first:border-t-0">
                        <!-- when, and how long -->
                        <div class="w-36 shrink-0">
                            <div class="flex items-center gap-1.5 font-medium"><EditionGlyph v-if="glyph(r)" :edition="r.edition" class="h-4 w-4 text-series-1" />{{ editionName(r.edition) }}</div>
                            <div class="text-sm text-ink-3 tabular">{{ timeIn(r.created, tz) }} · {{ mmss(r.seconds) }}</div>
                            <span v-if="r.status !== 'ready'" class="mt-1 inline-block rounded px-1.5 text-xs" :class="STATUS[r.status] ?? 'bg-line text-ink-2'">{{ r.status }}</span>
                        </div>
                        <!-- what it said first -->
                        <div class="min-w-0 flex-1">
                            <ul class="space-y-0.5">
                                <li v-for="h in r.headlines.slice(0, 4)" :key="h.title" class="truncate">
                                    <Link v-if="h.story_id" :href="`/stories/${h.story_id}`" class="hover:text-series-1">{{ h.title }}</Link><template v-else>{{ h.title }}</template></li>
                            </ul>
                            <div class="mt-1 text-xs text-ink-3">
                                <template v-if="r.presenter">{{ r.presenter.name }} <span class="text-ink-3/80">({{ r.presenter.role }})</span></template>
                                <template v-if="r.voices > 1"> and {{ r.voices - 1 }} more</template>
                                · {{ writer(r) }}
                                <template v-if="r.places"> · {{ r.places }} places</template>
                                <template v-for="c in r.children" :key="c.id"> · <Link :href="`/shows/${c.id}`" class="text-series-1 hover:underline">⌖ {{ c.title }}</Link><span v-if="c.status !== 'ready'"> ({{ c.status }})</span></template>
                                <template v-if="r.parent"> · after <Link :href="`/shows/${r.parent.id}`" class="hover:text-ink">the {{ r.parent.edition }} {{ r.parent.show === 'news' ? 'edition' : r.parent.title }}</Link></template>
                            </div>
                        </div>
                        <div class="flex shrink-0 gap-1.5">
                            <a v-if="r.status === 'ready'" :href="`/shows/${r.id}/watch`" class="rounded-lg border border-series-1 px-3 py-1 text-sm text-series-1 hover:bg-series-1/10">▶ Watch</a>
                            <Link :href="`/shows/${r.id}`" class="rounded-lg border border-line px-3 py-1 text-sm text-ink-2 hover:border-ink-3">Read</Link>
                        </div>
                    </article>
                </div>
            </section>
        </template>

        <nav v-if="page > 1 || more" class="mt-4 flex gap-3 text-sm">
            <Link v-if="page > 1" :href="pageHref(page - 1)" class="text-series-1">← Newer</Link>
            <Link v-if="more" :href="pageHref(page + 1)" class="text-series-1">Older →</Link>
        </nav>
    </AppLayout>
</template>
