<script setup lang="ts">
/**
 * One story: what we know (the analyst's summary of the coverage), every outlet's report in
 * time order, the fact cards read from individual articles, and Wikipedia's context.
 */
import StoryImage from '@/components/ww/StoryImage.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import KindBadge from '@/components/ww/KindBadge.vue';
import StoryStatus from '@/components/ww/StoryStatus.vue';
import WorldMap from '@/components/ww/WorldMap.vue';
import { eventLabel, relative, writtenBy } from '@/lib/format';
import type { Claim, StoryCard, StoryFull } from '@/types/ww';

const props = defineProps<{ story: StoryFull; places: { id: number; name: string; lat: number; lon: number }[]; claims: Claim[]; related: StoryCard[];
    /** the editions that told it (ShowsController::airings) */
    editions?: { id: number; show: string; edition: string | null; at: string | null; text: string | null }[];
    /** the admin may edit the scope (no login: the home network, or ADMIN_ALLOW) */
    canEdit?: boolean; flash?: string | null }>();
const s = computed(() => props.story);
const known = (p: string) => props.places.find((x) => x.name.toLowerCase() === p.toLowerCase() || p.toLowerCase().startsWith(x.name.toLowerCase() + ','));
const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('en-US', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }) : '');
const wikiLink = (t: string) => `https://en.wikipedia.org/wiki/${encodeURIComponent(t.replace(/ /g, '_'))}`;
const countryCounts = computed(() => Object.fromEntries((s.value.countries ?? []).map((c, i) => [c, i === 0 ? 3 : 1])));
const placePoints = computed(() => s.value.places.map((p) => known(p)).filter((x) => !!x).map((x) => ({ lat: x!.lat, lon: x!.lon, label: x!.name })));
const short = (c: string) => ({ 'United States of America': 'United States' } as Record<string, string>)[c] ?? c;
const links = computed(() => [...new Set(s.value.wiki.flatMap((w) => w.links))].slice(0, 16));
/** The scope edited by hand (Scopes::edit): only the fields changed are sent, and each is locked from then on. */
const editing = ref(false);
const blank = () => {
    const sc = s.value.scope;
    return { event: sc?.event ?? '', who: (sc?.who ?? []).join(', '), where: (sc?.where ?? []).join(', '), from_date: sc?.from ?? '', until_date: sc?.until ?? '',
        includes: (sc?.includes ?? []).join(', '), excludes: (sc?.excludes ?? []).join(', ') };
};
const form = ref(blank());
const editScope = () => { form.value = blank(); editing.value = true; };
function saveScope() {
    const was = blank() as Record<string, string>;
    const changed = Object.fromEntries(Object.entries(form.value).filter(([k, v]) => v.trim() !== was[k].trim()));
    if (!Object.keys(changed).length) { editing.value = false; return; }
    router.post(`/stories/${s.value.id}/scope`, changed, { preserveScroll: true, onSuccess: () => (editing.value = false) });
}
/** Who set the scope and when it last widened: the reader should know whose boundary this is. */
const scopeNote = computed(() => {
    const sc = s.value.scope;
    if (!sc) return '';
    const by = sc.by === 'code' ? 'set by code from the evidence' : sc.by === 'hand' ? 'set by hand' : `written by ${writtenBy(sc.by)}`;
    return [by, sc.widened ? `${sc.widened.how} ${sc.widened.at ? relative(sc.widened.at) : ''}`.trim() : null, sc.locked.length ? `locked: ${sc.locked.join(', ')}` : null]
        .filter(Boolean).join(' · ');
});
</script>

<template>
    <AppLayout :title="s.title">
        <Link href="/stories" class="text-sm text-ink-3 hover:text-ink">← All stories</Link>
        <header class="mt-2 mb-4 grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]"><div>
            <div class="mb-1 flex flex-wrap items-center gap-3 text-sm text-ink-3">
                <StoryStatus :status="s.status" :update="s.update" /><span v-if="s.kind" class="capitalize">{{ s.kind }}</span>
                <span v-if="s.happened" class="text-ink-2">{{ eventLabel(s.happened, s.last) }}</span>
                <span :title="'outlets doing their own reporting (firsthand, reporting or curated sources)'">{{ s.sources }} reporting</span>
                <span v-if="s.echo" :title="'entries on news aggregators (Upstract, Google News…): how much it is spreading, not extra reporting'">echoed {{ s.echo }}×<span v-if="s.echo_recent"> ({{ s.echo_recent }} in 3 h)</span></span><span v-if="s.first">first reported {{ relative(s.first) }}</span><span v-if="s.last">latest {{ relative(s.last) }}</span>
                <span v-if="s.thread">part of <a :href="wikiLink(s.thread)" target="_blank" class="text-series-1">{{ s.thread }}</a></span>
            </div>
            <h1 class="text-2xl leading-tight font-semibold">{{ s.title }}</h1>
            <div v-if="s.places.length" class="mt-2 flex flex-wrap gap-1.5">
                <template v-for="p in s.places" :key="p">
                    <Link v-if="known(p)" :href="`/locations/${known(p)!.id}`" class="rounded-md border border-series-1/50 px-2 py-0.5 text-sm text-series-1">📍 {{ p }}</Link>
                    <Link v-else :href="`/search?q=${encodeURIComponent(p)}`" class="rounded-md border border-line px-2 py-0.5 text-sm text-ink-2 hover:border-ink-3">{{ p }}</Link>
                </template>
            </div>
            <div v-if="s.countries.length" class="mt-2 flex flex-wrap items-baseline gap-1.5 text-sm text-ink-3">More stories in:
                <Link v-for="c in s.countries" :key="c" :href="`/stories?country=${encodeURIComponent(c)}`" class="text-series-1">{{ short(c) }}</Link></div>
            </div>
            <div class="grid gap-3">
                <StoryImage :image="s.image" img-class="h-52 w-full" />
                <WorldMap v-if="s.countries.length" :counts="countryCounts" :points="placePoints" class="rounded-lg border border-line" />
            </div>
        </header>

        <div class="grid gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]">
            <div class="grid content-start gap-4">
                <Card title="What we know" :note="s.written ? `written by ${writtenBy(s.model)} ${relative(s.written)}, from the coverage below` : 'not summarised yet: the analyst writes the top stories every 20 minutes'">
                    <ul v-if="s.known.length" class="list-disc space-y-2 pl-5 text-[16px] leading-relaxed"><li v-for="k in s.known" :key="k">{{ k }}</li></ul>
                    <p v-else class="text-sm text-ink-3">The headlines below are all there is so far.</p>
                </Card>
                <Card v-if="s.facts?.length" title="Facts" :note="`${s.facts.length} separate things established so far, each from a named source; not a summary`">
                    <ul class="space-y-1.5 text-sm">
                        <li v-for="(f, n) in s.facts" :key="n" class="flex items-baseline gap-2">
                            <span class="mt-0.5 shrink-0 rounded px-1.5 py-0.5 text-[10px] uppercase tracking-wide" :class="f.tier === 'article' ? 'bg-series-1/15 text-series-1' : 'bg-line text-ink-3'"
                                :title="f.tier === 'article' ? 'read in the article' : f.tier === 'data' ? 'measured' : 'from the outlet\'s own summary'">{{ f.tier }}</span>
                            <span class="min-w-0 flex-1">
                                <span v-if="f.claimed_by" class="text-ink-3">{{ f.claimed_by }} says: </span>{{ f.text }}
                                <a v-if="f.source" :href="f.url ?? '#'" target="_blank" class="ml-1.5 text-xs text-ink-3 hover:text-series-1">{{ f.source }}</a>
                            </span>
                        </li>
                    </ul>
                </Card>
                <Card v-if="s.articles?.length" title="Articles we hold" :note="`${s.articles.length} kept for 14 days; open one to read it here`">
                    <details v-for="a in s.articles" :key="a.id" class="border-b border-line/60 py-2 last:border-0">
                        <summary class="cursor-pointer text-sm"><span class="font-medium">{{ a.title }}</span>
                            <span class="ml-1.5 text-xs text-ink-3">{{ a.source }} · {{ a.words }} words · {{ a.from === 'feed' ? 'sent in the feed' : 'read from the page' }}</span></summary>
                        <p v-for="(para, n) in a.text.split('\n')" :key="n" class="mt-2 text-sm leading-relaxed text-ink-2">{{ para }}</p>
                        <a v-if="a.url" :href="a.url" target="_blank" class="mt-2 inline-block text-xs text-series-1">at the outlet ↗</a>
                    </details>
                </Card>
                <Card title="Coverage" :note="`${s.items.length} reports, newest first`">
                    <ul class="divide-y divide-line/60">
                        <li v-for="i in s.items" :key="i.id" class="flex items-baseline gap-3 py-1.5">
                            <span class="w-24 shrink-0 text-xs text-ink-3 tabular">{{ when(i.at) }}</span>
                            <span class="min-w-0 flex-1">
                                <KindBadge v-if="i.wiki" kind="Wikipedia" class="mr-1.5" />
                                <a :href="i.url ?? '#'" target="_blank" class="hover:text-series-1">{{ i.title }}</a>
                                <span class="ml-1.5 text-xs text-ink-3">{{ i.source }}</span>
                            </span>
                        </li>
                    </ul>
                </Card>
            </div>
            <div class="grid content-start gap-4">
                <Card v-if="s.terms && Object.keys(s.terms).length" title="Its words" note="frequent in this story, rare elsewhere">
                    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <Link v-for="(w, t) in s.terms" :key="t" :href="`/search?q=${t}`" class="hover:text-series-1" :style="{ fontSize: `${12 + w * 12}px`, opacity: 0.55 + w * 0.45 }">{{ t }}</Link>
                    </div>
                </Card>
                <Card title="Fact cards" note="the analyst read these articles one at a time">
                    <p v-if="!s.cards.length" class="text-sm text-ink-3">No articles read yet.</p>
                    <div class="space-y-3">
                        <article v-for="(c, n) in s.cards" :key="n" class="rounded-lg border border-line p-3 text-sm">
                            <div class="mb-1 flex flex-wrap items-baseline gap-2 text-xs text-ink-3">
                                <a :href="c.url ?? '#'" target="_blank" class="font-medium text-ink-2 hover:text-series-1">{{ c.source }}</a>
                                <span v-if="c.when">· {{ c.when }}</span>
                                <span v-if="c.confidence && c.confidence !== 'reported'" class="text-warning">· {{ c.confidence }}</span>
                                <span class="ml-auto">{{ c.model === 'wikipedia' ? 'as written' : writtenBy(c.model) }}</span>
                            </div>
                            <p class="text-[15px] leading-relaxed">{{ c.summary }}</p>
                            <dl class="mt-2 grid grid-cols-[5rem_1fr] gap-x-2 gap-y-0.5 text-xs">
                                <template v-if="c.where.length"><dt class="text-ink-3">Where</dt><dd>{{ c.where.join(' · ') }}</dd></template>
                                <template v-if="c.who.length"><dt class="text-ink-3">Who</dt><dd>{{ c.who.join(' · ') }}</dd></template>
                                <template v-if="c.numbers.length"><dt class="text-ink-3">Numbers</dt><dd>{{ c.numbers.join(' · ') }}</dd></template>
                                <template v-if="c.says.length"><dt class="text-ink-3">Who says</dt><dd><div v-for="x in c.says" :key="x">“{{ x }}”</div></dd></template>
                            </dl>
                        </article>
                    </div>
                </Card>
                <Card v-if="s.scope || canEdit" id="scope" title="What this story covers" :note="s.scope ? scopeNote : 'no scope yet'" class="scroll-mt-28">
                    <template v-if="canEdit && !editing" #actions>
                        <button class="ml-auto text-xs text-series-1" title="edit by hand: what you change is locked, code and the model leave it alone" @click="editScope">edit</button>
                    </template>
                    <p v-if="flash" class="mb-2 text-xs text-good">{{ flash }}</p>
                    <form v-if="editing" class="grid gap-2 text-sm" @submit.prevent="saveScope">
                        <label class="grid gap-0.5"><span class="text-xs text-ink-3">Event: one sentence, what this story is about</span>
                            <textarea v-model="form.event" rows="2" class="rounded border border-line bg-surface px-2 py-1" /></label>
                        <label class="grid gap-0.5"><span class="text-xs text-ink-3">Who (comma separated)</span><input v-model="form.who" class="rounded border border-line bg-surface px-2 py-1" /></label>
                        <label class="grid gap-0.5"><span class="text-xs text-ink-3">Where (comma separated)</span><input v-model="form.where" class="rounded border border-line bg-surface px-2 py-1" /></label>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="grid gap-0.5"><span class="text-xs text-ink-3">From</span><input v-model="form.from_date" type="date" class="rounded border border-line bg-surface px-2 py-1" /></label>
                            <label class="grid gap-0.5"><span class="text-xs text-ink-3">Until (empty = open)</span><input v-model="form.until_date" type="date" class="rounded border border-line bg-surface px-2 py-1" /></label>
                        </div>
                        <label class="grid gap-0.5"><span class="text-xs text-ink-3">Inside: short phrases (comma separated)</span><input v-model="form.includes" class="rounded border border-line bg-surface px-2 py-1" /></label>
                        <label class="grid gap-0.5"><span class="text-xs text-ink-3">Outside: short phrases (comma separated)</span><input v-model="form.excludes" class="rounded border border-line bg-surface px-2 py-1" /></label>
                        <div class="flex items-center gap-3">
                            <button type="submit" class="rounded-lg bg-series-1 px-4 py-1.5 font-semibold text-black">Save and lock</button>
                            <button type="button" class="text-ink-3 hover:text-ink" @click="editing = false">cancel</button>
                            <span class="text-xs text-ink-3">only the fields you change are saved and locked</span>
                        </div>
                    </form>
                    <p v-else-if="!s.scope" class="text-sm text-ink-3">Not set yet: code builds one for confirmed stories every 10 minutes.</p>
                    <template v-if="s.scope && !editing">
                    <p v-if="s.scope.event" class="text-[15px] leading-relaxed">{{ s.scope.event }}</p>
                    <dl class="mt-2 grid grid-cols-[5rem_1fr] gap-x-2 gap-y-0.5 text-xs">
                        <template v-if="s.scope.who.length"><dt class="text-ink-3">Who</dt><dd>{{ s.scope.who.join(' · ') }}</dd></template>
                        <template v-if="s.scope.where.length"><dt class="text-ink-3">Where</dt><dd>{{ s.scope.where.join(' · ') }}</dd></template>
                        <dt class="text-ink-3">When</dt><dd>{{ s.scope.from ?? 'open' }} to {{ s.scope.until ?? 'now (still open)' }}</dd>
                        <template v-if="s.scope.includes.length"><dt class="text-ink-3">Inside</dt><dd>{{ s.scope.includes.join(' · ') }}</dd></template>
                        <template v-if="s.scope.excludes.length"><dt class="text-ink-3">Outside</dt><dd>{{ s.scope.excludes.join(' · ') }}</dd></template>
                    </dl>
                    </template>
                </Card>
                <Card v-if="s.cluster || s.links?.length" title="Connected stories" :note="s.cluster ? `part of a cluster held together by ${s.cluster.label}` : 'linked directly'">
                    <ul v-if="s.links?.length" class="mb-2 space-y-1.5 text-sm">
                        <li v-for="l in s.links" :key="l.id"><StoryStatus :status="l.status" class="mr-1.5" />
                            <Link :href="`/stories/${l.id}`" class="hover:text-series-1">{{ l.title }}</Link>
                            <p v-if="l.note" class="text-xs text-ink-2">{{ l.note }}<span v-if="!l.reported" class="ml-1.5 rounded bg-line px-1.5 py-0.5 text-[10px] uppercase tracking-wide text-ink-3"
                                title="found by connecting the two stories' facts; no outlet has reported this connection">our reading, not reported</span></p></li>
                    </ul>
                    <template v-if="s.cluster">
                        <div class="text-xs text-ink-3">{{ s.cluster.label }} · {{ s.cluster.stories.length + 1 }} stories</div>
                        <ul class="mt-1 space-y-1 text-sm">
                            <li v-for="c in s.cluster.stories.filter((x) => !s.links?.some((l) => l.id === x.id)).slice(0, 8)" :key="c.id" class="flex items-baseline gap-2">
                                <StoryStatus :status="c.status" /><Link :href="`/stories/${c.id}`" class="hover:text-series-1">{{ c.title }}</Link></li>
                        </ul>
                    </template>
                </Card>
                <Card v-if="claims.length" title="Claims about this" note="unverified statements the analyst is tracking" href="/claims">
                    <ul class="space-y-2 text-sm">
                        <li v-for="c in claims" :key="c.id"><KindBadge kind="claim" class="mr-1.5" />{{ c.text }}
                            <span class="text-xs text-ink-3">· seen in {{ c.news }} news, {{ c.social }} social · last {{ relative(c.last_seen) }}</span></li>
                    </ul>
                </Card>
                <Card v-if="editions?.length" title="On air" :note="`told in ${editions.length} ${editions.length === 1 ? 'edition' : 'editions'}`">
                    <ul class="space-y-2 text-sm">
                        <li v-for="e in editions" :key="e.id"><Link :href="`/shows/${e.id}`" class="text-series-1 hover:underline">{{ e.show }}<template v-if="e.edition">, {{ e.edition }}</template></Link>
                            <span v-if="e.at" class="text-xs text-ink-3"> · {{ relative(e.at) }}</span>
                            <p v-if="e.text" class="line-clamp-2 text-ink-2">{{ e.text }}</p></li>
                    </ul>
                </Card>
                <Card v-if="related.length" title="Related stories" note="same places or thread">
                    <ul class="space-y-1.5 text-sm">
                        <li v-for="r in related" :key="r.id" class="flex items-baseline gap-2"><StoryStatus :status="r.status" :update="r.update" />
                            <Link :href="`/stories/${r.id}`" class="hover:text-series-1">{{ r.title }}</Link></li>
                    </ul>
                </Card>
                <Card v-if="s.wiki.length" title="Wikipedia context">
                    <div v-for="(w, n) in s.wiki" :key="n" class="mb-3 text-sm">
                        <div class="text-xs text-ink-3">{{ w.date }} · {{ [w.category, ...w.topics].filter(Boolean).join(' › ') }}</div>
                        <p>{{ w.text }}</p>
                        <div class="text-xs text-ink-3">sources: <a v-for="x in w.sources" :key="x.url" :href="x.url" target="_blank" class="mr-2 text-series-1">{{ x.name }}</a></div>
                    </div>
                    <div v-if="links.length" class="flex flex-wrap gap-1.5 border-t border-line/60 pt-2">
                        <a v-for="l in links" :key="l" :href="wikiLink(l)" target="_blank" class="rounded border border-line px-1.5 text-xs text-ink-2 hover:border-ink-3">{{ l }} ↗</a>
                    </div>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
