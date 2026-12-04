<script setup lang="ts">
/**
 * Stories: the world's events, each one built from many outlets' coverage (and Wikipedia's
 * Current events), ranked by how widely and how recently it is reported.
 */
import StoryImage from '@/components/ww/StoryImage.vue';
import { Link, usePoll } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import StoryStatus from '@/components/ww/StoryStatus.vue';
import WorldMap from '@/components/ww/WorldMap.vue';
import { eventLabel, happenedLabel, relative } from '@/lib/format';
import type { StoryCard } from '@/types/ww';

interface Thread { country: string; headlines: number; outside_stories: number; outlets: number; sample: { title: string; source: string; at: string | null; url: string | null }[] }
const props = defineProps<{ stories: StoryCard[]; threads: Thread[]; unconfirmed: StoryCard[] }>();
const openThread = ref<string | null>(null);
usePoll(300_000);
const kind = ref<string | null>(null);
const country = ref<string | null>(typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('country') : null);
const counts = computed(() => {
    const n: Record<string, number> = {};
    props.stories.filter((s) => !kind.value || s.kind === kind.value).forEach((s) => (s.countries ?? []).forEach((c) => (n[c] = (n[c] ?? 0) + 1)));
    return n;
});
const topCountries = computed(() => Object.entries(counts.value).sort((a, b) => b[1] - a[1]).slice(0, 14));
const short = (c: string) => ({ 'United States of America': 'United States' } as Record<string, string>)[c] ?? c;
const kinds = computed(() => {
    const n: Record<string, number> = {};
    props.stories.forEach((s) => s.kind && (n[s.kind] = (n[s.kind] ?? 0) + 1));
    return Object.entries(n).sort((a, b) => b[1] - a[1]);
});
// breaking news first, then fresh updates, then by importance (the server's order)
const pin = (s: StoryCard) => (s.status === 'breaking' ? 0 : s.update ? 1 : 2);
const shown = computed(() => [...props.stories].sort((a, b) => pin(a) - pin(b)).filter((s) => (!kind.value || s.kind === kind.value) && (!country.value || (s.countries ?? []).includes(country.value))));
const lead = computed(() => shown.value.slice(0, 3));
const rest = computed(() => shown.value.slice(3));
</script>

<template>
    <AppLayout title="Stories">
        <div class="mb-4 flex flex-wrap items-baseline gap-2">
            <h1 class="mr-2 text-xl font-semibold">Stories</h1>
            <span class="text-sm text-ink-3">events reported by several outlets or listed by Wikipedia's editors, most widely covered first</span>
            <div class="ml-auto flex flex-wrap gap-1.5">
                <button class="rounded-lg border px-2.5 py-0.5 text-sm" :class="!kind ? 'border-series-1 bg-series-1/10' : 'border-line text-ink-2'" @click="kind = null">All {{ stories.length }}</button>
                <button v-for="[k, n] in kinds" :key="k" class="rounded-lg border px-2.5 py-0.5 text-sm capitalize"
                    :class="kind === k ? 'border-series-1 bg-series-1/10' : 'border-line text-ink-2'" @click="kind = k">{{ k }} {{ n }}</button>
            </div>
        </div>
        <p v-if="!stories.length" class="text-sm text-ink-3">No stories yet: they appear as soon as two outlets report the same event.</p>

        <!-- where the stories are: click a country to see only its stories -->
        <div class="mb-4 grid gap-4 rounded-xl border border-line bg-panel p-3 lg:grid-cols-[minmax(0,2.2fr)_minmax(0,1fr)]">
            <WorldMap :counts="counts" :selected="country" interactive @select="country = $event" />
            <div>
                <div class="mb-2 text-xs font-semibold tracking-widest text-ink-2 uppercase">Most covered</div>
                <p v-if="country" class="mb-2 text-sm">Showing stories in <b>{{ short(country) }}</b> · <button class="text-series-1" @click="country = null">show all</button></p>
                <ul class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                    <li v-for="[c, n] in topCountries" :key="c"><button class="flex w-full justify-between gap-2 rounded px-1 hover:bg-surface" :class="country === c ? 'text-series-1' : 'text-ink-2'"
                        @click="country = country === c ? null : c"><span class="truncate">{{ short(c) }}</span><span class="tabular text-ink-3">{{ n }}</span></button></li>
                </ul>
            </div>
        </div>

        <!-- only talked about: aggregators mention it, no outlet we follow has reported it yet -->
        <section v-if="unconfirmed.length" class="mb-4 rounded-xl border border-dashed border-line bg-panel/60 p-4">
            <div class="mb-2 flex items-baseline gap-3"><h2 class="text-xs font-semibold tracking-widest text-ink-2 uppercase">Talked about, not yet confirmed</h2>
                <span class="text-xs text-ink-3">seen several times on news aggregators, but no outlet we follow has reported it: treat as unverified</span></div>
            <ul class="grid gap-x-6 gap-y-1 text-sm md:grid-cols-2">
                <li v-for="u in unconfirmed" :key="u.id"><Link :href="`/stories/${u.id}`" class="italic hover:text-series-1">{{ u.title }}</Link>
                    <span class="text-xs text-ink-3"> · echoed {{ u.echo }}× · {{ u.last ? relative(u.last) : '' }}</span></li>
            </ul>
        </section>

        <!-- ongoing situations: one country, many separate angles (a war, a crisis) -->
        <section v-if="threads.length" class="mb-4 rounded-xl border border-line bg-panel p-4">
            <div class="mb-2 flex items-baseline gap-3"><h2 class="text-xs font-semibold tracking-widest text-ink-2 uppercase">Ongoing situations</h2>
                <span class="text-xs text-ink-3">heavy coverage today that comes in many separate angles rather than one story</span></div>
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                <div v-for="t in threads" :key="t.country" class="rounded-lg border border-line p-3">
                    <button class="flex w-full items-baseline gap-2 text-left" @click="openThread = openThread === t.country ? null : t.country">
                        <span class="text-lg font-semibold">{{ short(t.country) }}</span>
                        <span class="text-xs text-ink-3">{{ t.headlines }} headlines · {{ t.outlets }} outlets</span>
                        <span class="ml-auto text-xs text-series-1">{{ openThread === t.country ? 'less' : 'all angles' }}</span></button>
                    <ul class="mt-1.5 space-y-1 text-sm">
                        <li v-for="x in t.sample.slice(0, openThread === t.country ? 14 : 3)" :key="x.title">
                            <a :href="x.url ?? '#'" target="_blank" class="hover:text-series-1">{{ x.title }}</a> <span class="text-xs text-ink-3">{{ x.source }}</span></li>
                    </ul>
                    <button class="mt-1.5 text-xs text-series-1" @click="country = t.country">stories in {{ short(t.country) }} →</button>
                </div>
            </div>
        </section>

        <!-- the three biggest, with what we know -->
        <div class="mb-4 grid gap-4 lg:grid-cols-3">
            <Link v-for="s in lead" :key="s.id" :href="`/stories/${s.id}`" class="rounded-xl border border-line bg-panel p-4 transition hover:border-ink-3">
                <div class="mb-1 flex items-center gap-2 text-xs text-ink-3"><StoryStatus :status="s.status" :update="s.update" /><span class="capitalize">{{ s.kind ?? '' }}</span>
                    <span class="ml-auto">{{ s.happened && happenedLabel(s.happened) !== 'today' ? `${eventLabel(s.happened, s.last)} · ` : '' }}{{ s.sources }} reporting{{ s.echo ? ` · echoed ${s.echo}×` : '' }} · latest {{ s.last ? relative(s.last) : '' }}</span></div>
                <StoryImage :image="s.image" :credit="false" img-class="mb-2 h-40 w-full" />
                <h2 class="mb-2 text-lg leading-snug font-semibold">{{ s.title }}</h2>
                <ul v-if="s.known.length" class="list-disc space-y-1 pl-5 text-sm text-ink-2"><li v-for="k in s.known.slice(0, 3)" :key="k">{{ k }}</li></ul>
                <div v-if="s.places.length || s.thread" class="mt-2 text-xs text-ink-3">{{ [s.places.slice(0, 3).join(', '), s.thread].filter(Boolean).join(' · ') }}</div>
            </Link>
        </div>

        <!-- everything else, compact -->
        <div class="grid gap-x-6 gap-y-1 rounded-xl border border-line bg-panel p-4 lg:grid-cols-2">
            <Link v-for="s in rest" :key="s.id" :href="`/stories/${s.id}`" class="group flex items-baseline gap-3 rounded-md px-2 py-1.5 hover:bg-surface">
                <span class="w-44 shrink-0"><StoryStatus :status="s.status" :update="s.update" /></span>
                <StoryImage :image="s.image" :credit="false" img-class="h-12 w-16 shrink-0" class="shrink-0 self-center" />
                <span class="min-w-0 flex-1">
                    <span class="group-hover:text-series-1">{{ s.title }}</span>
                    <span v-if="s.lead" class="block truncate text-sm text-ink-3">{{ s.lead }}</span>
                </span>
                <span class="shrink-0 text-xs text-ink-3 tabular">{{ s.sources }} · {{ s.last ? relative(s.last) : '' }}</span>
            </Link>
        </div>
    </AppLayout>
</template>
