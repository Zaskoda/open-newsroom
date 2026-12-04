<script setup lang="ts">
/**
 * Review (piece 5): the pieces that run advisory first. Their modes (advise / act / off), what they advise (accept does
 * it now through the same code act mode uses; reject is remembered and never advised again), the automatic merges with
 * undo, the writing checks that failed, the broadcast check's findings, and the scopes to look at. No login (home network).
 */
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import { relative } from '@/lib/format';

interface Part { t: string; href?: string; ext?: string | null; note?: string | null; quote?: boolean; muted?: boolean }
interface Row { id: number; action: string; status: string; parts: Part[]; more: string[]; at: string | null; first: string | null;
    reviewed: { by: string; at: string } | null; edit: string | null }
interface Group { action: string; label: string; counts: Record<string, number>; accept: boolean; reject: boolean; rows: Row[] }
interface Mode { key: string; label: string; about: string; modes: string[]; mode: string; from: 'page' | 'env'; default: string; switched: { mode: string; at: string; by: string } | null }
interface ScopeShort { event: string | null; who: string[]; where: string[]; locked: string[] }

const props = defineProps<{
    filter: { status: string; limit: number; hours: number };
    flash: string | null;
    modes: Mode[];
    switches: { piece: string; from: string; to: string; at: string; by: string }[];
    numbers: any;
    advice: { piece: string; label: string; mode: string; groups: Group[] }[];
    merges: { id: number; title: string; into: { id: number; title: string | null }; at: string | null; by: string; apart: boolean;
        undo: { items: number; cards: number; facts: number; events: number } | null }[];
    checks: { id: number; story_id: number; outcome: string; at: string | null; model: string | null; first: string[]; hard: string[]; second: string[] | null;
        rejected: { title: string | null; known: string[] } | null; now: { title: string; known: string[] } | null }[];
    broadcast: { broadcast: number | null; edition: string | null; at: string | null; mode: string | null; lines: number | null; problems: number | null; repaired: number | null;
        findings: { id: number; kind: string; story_id: number; story: string | null; line: string; number: string | null; repaired: string | null }[] }[];
    scopes: { suspect: { advice: number; story_id: number; title: string | null; headlines: number | null; at: string | null; scope: ScopeShort | null }[];
        changes: { story_id: number; title: string | null; change: string; by: string | null; at: string | null; detail: string; scope: ScopeShort | null }[] };
}>();

const busy = ref(false);
function post(url: string, data: Record<string, string | number> = {}, ask = '') {
    if (ask && !window.confirm(ask)) return;
    busy.value = true;
    router.post(url, data, { preserveScroll: true, onFinish: () => (busy.value = false) });
}
const show = (status: string, limit = props.filter.limit) => router.get('/review', { status, limit, hours: props.filter.hours }, { preserveScroll: true, preserveState: true });
const pieceLabel = (k: string) => props.modes.find((m) => m.key === k)?.label ?? k;
const MODE_WORDS: Record<string, string> = { advise: 'records what it would do, changes nothing', act: 'does it, and records it as done', off: 'does nothing' };
const OUTCOME: Record<string, string> = { fixed: 'fixed by the retry', kept_old: 'earlier text kept', flagged: 'saved, flagged' };
function switchMode(m: Mode, mode: string) {
    if (mode === m.mode) return;
    post('/review/mode', { piece: m.key, mode }, mode === 'act' ? `Switch ${m.label} to ACT? From its next run it changes stories by itself.` : '');
}
const n = (x: number | undefined) => x ?? 0;
const total = (g: Group) => Object.values(g.counts).reduce((a, b) => a + b, 0);
</script>

<template>
    <AppLayout title="Review">
        <div class="mb-3 flex flex-wrap items-baseline gap-3">
            <Link href="/admin" class="text-sm text-ink-3 hover:text-ink">← Admin</Link>
            <span class="text-sm text-ink-3">What the advisory pieces would do, before they may do it. Accept does it now, exactly as act mode would; reject is remembered.</span>
        </div>
        <div v-if="flash" class="mb-4 rounded-lg border border-series-1/60 bg-series-1/10 px-4 py-2 text-sm">{{ flash }}</div>

        <div class="grid gap-4 lg:grid-cols-3">
            <!-- ================= NUMBERS ================= -->
            <Card title="Numbers" :note="`last ${numbers.hours} h · the same as php artisan stories:quality`" class="lg:col-span-3">
                <template #actions>
                    <span class="ml-auto flex gap-1 text-xs">
                        <button v-for="h in [24, 72, 168]" :key="h" class="rounded border px-2 py-0.5" :class="filter.hours === h ? 'border-series-1 text-series-1' : 'border-line text-ink-3'"
                            @click="router.get('/review', { ...filter, hours: h }, { preserveScroll: true })">{{ h === 168 ? '7 d' : `${h} h` }}</button>
                    </span>
                </template>
                <div class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 xl:grid-cols-5">
                    <div><div class="text-xs tracking-wider text-ink-3 uppercase">Stories</div>
                        <div><span class="text-xl font-semibold tabular">{{ numbers.stories.written }}</span> written ({{ numbers.stories.by_hand }} by hand)</div>
                        <div class="text-ink-2">{{ numbers.stories.live }} live · {{ numbers.stories.waiting }} of the top 20 unwritten</div></div>
                    <div><div class="text-xs tracking-wider text-ink-3 uppercase">Writing checks</div>
                        <div><span class="text-xl font-semibold tabular">{{ numbers.checks.failed }}</span> failed first time</div>
                        <div class="text-ink-2">{{ numbers.checks.fixed }} fixed · {{ numbers.checks.kept_old }} old kept · {{ numbers.checks.flagged }} flagged</div></div>
                    <div><div class="text-xs tracking-wider text-ink-3 uppercase">Merge check</div>
                        <div><span class="text-xl font-semibold tabular">{{ numbers.merges.judged }}</span> pairs judged</div>
                        <div class="text-ink-2">{{ numbers.merges.same }} same · {{ numbers.merges.related }} related · {{ numbers.merges.unrelated }} unrelated</div></div>
                    <div><div class="text-xs tracking-wider text-ink-3 uppercase">Data as facts · {{ numbers.data.mode }}</div>
                        <div><span class="text-xl font-semibold tabular">{{ numbers.data.significant }}</span> significant events (48 h)</div>
                        <div class="text-ink-2">{{ numbers.data.attached }} attached · {{ numbers.data.started }} started · {{ numbers.data.pending }} advice pending</div></div>
                    <div><div class="text-xs tracking-wider text-ink-3 uppercase">Scopes · {{ numbers.scopes.mode }}</div>
                        <div><span class="text-xl font-semibold tabular">{{ numbers.scopes.with_scope }}</span> of {{ numbers.scopes.live }} live stories scoped</div>
                        <div class="text-ink-2">would attach {{ numbers.scopes.attach.all }} · release {{ numbers.scopes.release.all }} · {{ numbers.scopes.scope_suspect.all }} suspect</div></div>
                </div>
                <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 border-t border-line/60 pt-2 text-xs text-ink-3">
                    <span>Broadcast check ({{ numbers.broadcast.mode }}): {{ numbers.broadcast.editions }} editions, {{ numbers.broadcast.lines }} story lines, {{ numbers.broadcast.problems }} problems, {{ numbers.broadcast.repaired }} repaired</span>
                    <span v-if="Object.keys(numbers.checks.reasons).length">Why checks failed: <template v-for="(c, r) in numbers.checks.reasons" :key="r">{{ c }} × {{ r }}; </template></span>
                    <span>Connections asked: {{ numbers.scopes.bears.asked }} ({{ numbers.scopes.bears.accepted }} accepted)</span>
                    <span v-for="d in numbers.dates" :key="d.source" class="text-warning">{{ d.source }} dates {{ d.ahead }} of {{ d.n }} items ahead</span>
                </div>
            </Card>

            <!-- ================= MODES ================= -->
            <Card title="Modes" note="switched here, kept as a setting; without one, the env value applies" class="lg:col-span-2">
                <ul class="divide-y divide-line/60">
                    <li v-for="m in modes" :key="m.key" class="flex flex-wrap items-center gap-3 py-2.5">
                        <div class="min-w-0 flex-1">
                            <div class="font-medium">{{ m.label }}</div>
                            <div class="text-xs text-ink-3">{{ m.about }}</div>
                            <div class="text-xs text-ink-3">{{ MODE_WORDS[m.mode] }} ·
                                <template v-if="m.switched">set here {{ relative(m.switched.at) }} by {{ m.switched.by }} (env default: {{ m.default }})</template>
                                <template v-else>from the env default</template></div>
                        </div>
                        <div class="flex overflow-hidden rounded-lg border border-line text-sm">
                            <button v-for="x in m.modes" :key="x" class="px-3 py-1 disabled:opacity-50" :disabled="busy"
                                :class="x === m.mode ? (x === 'act' ? 'bg-good font-semibold text-black' : x === 'off' ? 'bg-line font-semibold' : 'bg-series-1 font-semibold text-black') : 'text-ink-2 hover:bg-line/60'"
                                @click="switchMode(m, x)">{{ x }}</button>
                        </div>
                    </li>
                </ul>
            </Card>
            <Card title="Switches" note="who and when">
                <p v-if="!switches.length" class="text-sm text-ink-3">No switch made here yet.</p>
                <ul class="space-y-1 text-sm">
                    <li v-for="(s, i) in switches" :key="i"><span class="font-medium">{{ pieceLabel(s.piece) }}</span> {{ s.from }} → {{ s.to }}
                        <span class="text-xs text-ink-3">· {{ relative(s.at) }} · {{ s.by }}</span></li>
                </ul>
            </Card>

            <!-- ================= ADVICE ================= -->
            <Card v-for="p in advice" :key="p.piece" :title="`Advice: ${p.label}`" :note="`mode ${p.mode} · newest first`" class="lg:col-span-3">
                <template #actions>
                    <span class="ml-auto flex gap-1 text-xs">
                        <button v-for="s in ['advised', 'done', 'rejected', 'all']" :key="s" class="rounded border px-2 py-0.5"
                            :class="filter.status === s ? 'border-series-1 text-series-1' : 'border-line text-ink-3'" @click="show(s)">{{ s }}</button>
                    </span>
                </template>
                <p v-if="!p.groups.length" class="text-sm text-ink-3">No advice recorded yet.</p>
                <section v-for="g in p.groups" :key="g.action" class="mb-4 last:mb-0">
                    <div class="mb-1 flex flex-wrap items-baseline gap-2 border-b border-line/60 pb-1">
                        <h3 class="font-medium">{{ g.label }}</h3>
                        <span class="text-xs text-ink-3">{{ n(g.counts.advised) }} advised · {{ n(g.counts.done) }} done · {{ n(g.counts.rejected) }} rejected</span>
                        <span v-if="n(g.counts.advised) && (g.accept || g.reject)" class="ml-auto flex gap-2 text-xs">
                            <button v-if="g.accept" class="rounded border border-good/60 px-2 py-0.5 text-good disabled:opacity-50" :disabled="busy"
                                @click="post('/review/advice/bulk', { piece: p.piece, action: g.action, do: 'accept' }, `Accept all ${n(g.counts.advised)} (up to 200) “${g.label}” now?`)">accept all {{ n(g.counts.advised) }}</button>
                            <button v-if="g.reject" class="rounded border border-line px-2 py-0.5 text-ink-2 disabled:opacity-50" :disabled="busy"
                                @click="post('/review/advice/bulk', { piece: p.piece, action: g.action, do: 'reject' }, `Reject all ${n(g.counts.advised)} (up to 200) “${g.label}”? They will not be advised again.`)">reject all</button>
                        </span>
                    </div>
                    <p v-if="!g.rows.length" class="py-1 text-sm text-ink-3">None {{ filter.status === 'all' ? '' : filter.status }}.</p>
                    <ul class="divide-y divide-line/40">
                        <li v-for="r in g.rows" :key="r.id" class="flex flex-wrap items-start gap-x-3 gap-y-1 py-1.5 text-sm">
                            <div class="min-w-0 flex-1">
                                <template v-for="(x, i) in r.parts" :key="i">
                                    <Link v-if="x.href" :href="x.href" class="text-series-1 hover:underline">{{ x.t }}</Link><span v-if="x.href && x.note" class="text-xs text-ink-3"> ({{ x.note }})</span>
                                    <a v-else-if="x.ext" :href="x.ext" target="_blank" class="text-series-1 hover:underline">{{ x.t }} ↗</a>
                                    <span v-else-if="!x.href" :class="{ 'text-ink-3 text-xs': x.muted, 'italic': x.quote }">{{ x.t }}</span>
                                </template>
                                <details v-if="r.more.length" class="text-xs text-ink-2"><summary class="cursor-pointer text-ink-3">{{ r.more.length }} facts</summary>
                                    <ul class="list-disc pl-5"><li v-for="(m, i) in r.more" :key="i">{{ m }}</li></ul></details>
                                <div class="text-xs text-ink-3">{{ r.at ? relative(r.at) : '' }}<template v-if="r.first && r.first !== r.at"> · first {{ relative(r.first) }}</template>
                                    <template v-if="r.status !== 'advised'"> · <span :class="r.status === 'done' ? 'text-good' : ''">{{ r.status }}</span></template>
                                    <template v-if="r.reviewed"> by {{ r.reviewed.by }} {{ relative(r.reviewed.at) }}</template></div>
                            </div>
                            <div v-if="r.status === 'advised'" class="flex shrink-0 gap-2 text-xs">
                                <Link v-if="r.edit" :href="r.edit" class="rounded border border-line px-2 py-0.5 hover:border-ink-3">edit scope</Link>
                                <button v-if="g.accept" class="rounded border border-good/60 px-2 py-0.5 text-good disabled:opacity-50" :disabled="busy" @click="post(`/review/advice/${r.id}/accept`)">accept</button>
                                <button v-if="g.reject" class="rounded border border-line px-2 py-0.5 text-ink-2 disabled:opacity-50" :disabled="busy" @click="post(`/review/advice/${r.id}/reject`)">{{ g.accept ? 'reject' : 'dismiss' }}</button>
                            </div>
                        </li>
                    </ul>
                    <button v-if="g.rows.length >= filter.limit && total(g) > g.rows.length" class="mt-1 text-xs text-series-1" @click="show(filter.status, Math.min(200, filter.limit * 4))">show more</button>
                </section>
            </Card>

            <!-- ================= MERGES ================= -->
            <Card title="Merges" note="the latest stories folded into another · undo gives back what moved and keeps the pair apart for good" class="lg:col-span-3">
                <p v-if="!merges.length" class="text-sm text-ink-3">No merges yet.</p>
                <ul class="divide-y divide-line/40">
                    <li v-for="m in merges" :key="m.id" class="flex flex-wrap items-start gap-x-3 gap-y-1 py-1.5 text-sm">
                        <div class="min-w-0 flex-1">
                            <Link :href="`/stories/${m.id}`" class="text-series-1 hover:underline">{{ m.title }}</Link>
                            <span class="text-ink-3"> → </span>
                            <Link :href="`/stories/${m.into.id}`" class="text-series-1 hover:underline">{{ m.into.title ?? `story ${m.into.id}` }}</Link>
                            <div class="text-xs text-ink-3">{{ m.at ? relative(m.at) : '' }} · by {{ m.by }}
                                <template v-if="m.undo"> · moved {{ m.undo.items }} items, {{ m.undo.cards }} fact cards, {{ m.undo.facts }} facts, {{ m.undo.events }} measured events</template>
                                <template v-else> · made before merges were recorded: it cannot be undone, only kept from happening again</template></div>
                        </div>
                        <div class="flex shrink-0 gap-2 text-xs">
                            <button v-if="m.undo" class="rounded border border-warning/70 px-2 py-0.5 text-warning disabled:opacity-50" :disabled="busy"
                                @click="post(`/review/merges/${m.id}/undo`, {}, `Undo this merge? “${m.title}” becomes a story again, with what it brought, and the two are never merged again.`)">undo</button>
                            <button v-else-if="!m.apart" class="rounded border border-line px-2 py-0.5 text-ink-2 disabled:opacity-50" :disabled="busy"
                                @click="post(`/review/merges/${m.id}/apart`, {}, 'Record that these two are not one story? The merge itself stays.')">never again</button>
                            <span v-else class="text-ink-3">kept apart</span>
                        </div>
                    </li>
                </ul>
            </Card>

            <!-- ================= FAILED CHECKS ================= -->
            <Card title="Writing checks that failed" note="the analyst's story text against what it was shown · newest first" class="lg:col-span-2">
                <p v-if="!checks.length" class="text-sm text-ink-3">None yet.</p>
                <details v-for="c in checks" :key="c.id" class="border-b border-line/60 py-2 last:border-0">
                    <summary class="cursor-pointer text-sm">
                        <span class="mr-1.5 rounded px-1.5 py-0.5 text-[10px] tracking-wide uppercase" :class="c.outcome === 'fixed' ? 'bg-good/15 text-good' : c.outcome === 'flagged' ? 'bg-critical/15 text-critical' : 'bg-warning/15 text-warning'">{{ OUTCOME[c.outcome] ?? c.outcome }}</span>
                        <Link :href="`/stories/${c.story_id}`" class="hover:text-series-1">{{ c.now?.title ?? `story ${c.story_id}` }}</Link>
                        <span class="ml-1.5 text-xs text-ink-3">{{ c.at ? relative(c.at) : '' }}<template v-if="c.model"> · {{ c.model }}</template></span>
                    </summary>
                    <div class="mt-2 grid gap-3 text-sm md:grid-cols-2">
                        <div>
                            <div class="text-xs text-ink-3 uppercase">Problems, first answer</div>
                            <ul class="list-disc pl-5 text-ink-2"><li v-for="(x, i) in c.first" :key="i" :class="{ 'text-critical': c.hard.includes(x) }">{{ x }}</li></ul>
                            <template v-if="c.second?.length"><div class="mt-1 text-xs text-ink-3 uppercase">Left after the retry</div>
                                <ul class="list-disc pl-5 text-ink-2"><li v-for="(x, i) in c.second" :key="i">{{ x }}</li></ul></template>
                            <template v-if="c.rejected"><div class="mt-1 text-xs text-ink-3 uppercase">The answer not used</div>
                                <p class="font-medium">{{ c.rejected.title }}</p><ul class="list-disc pl-5 text-ink-2"><li v-for="(k, i) in c.rejected.known" :key="i">{{ k }}</li></ul></template>
                        </div>
                        <div v-if="c.now">
                            <div class="text-xs text-ink-3 uppercase">The story now</div>
                            <p class="font-medium">{{ c.now.title }}</p>
                            <ul class="list-disc pl-5 text-ink-2"><li v-for="(k, i) in c.now.known" :key="i">{{ k }}</li></ul>
                        </div>
                    </div>
                </details>
            </Card>

            <!-- ================= BROADCAST CHECK ================= -->
            <Card title="Broadcast script check" note="per edition: story lines with a number none of the story's evidence holds">
                <p v-if="!broadcast.length" class="text-sm text-ink-3">No edition has been checked yet.</p>
                <div v-for="b in broadcast" :key="b.broadcast ?? 0" class="mb-3 text-sm last:mb-0">
                    <div class="flex flex-wrap items-baseline gap-2">
                        <Link v-if="b.broadcast" :href="`/shows/${b.broadcast}`" class="font-medium text-series-1 hover:underline">{{ b.edition ?? 'edition' }} edition</Link>
                        <span class="text-xs text-ink-3">{{ b.at ? relative(b.at) : '' }}<template v-if="b.lines !== null"> · {{ b.lines }} lines, {{ b.problems }} problems, {{ b.repaired }} repaired ({{ b.mode }})</template></span>
                    </div>
                    <ul class="mt-1 space-y-1.5">
                        <li v-for="f in b.findings" :key="f.id" class="rounded border border-line/60 p-2">
                            <div class="text-xs text-ink-3"><Link :href="`/stories/${f.story_id}`" class="hover:text-series-1">{{ f.story ?? `story ${f.story_id}` }}</Link> ·
                                <span class="text-warning">{{ f.kind === 'number' ? `the number ${f.number} is in none of its evidence` : 'Upstract named' }}</span></div>
                            <p class="text-ink-2">“{{ f.line }}”</p>
                            <p v-if="f.repaired" class="text-good">→ “{{ f.repaired }}”</p>
                        </li>
                    </ul>
                </div>
                <p class="mt-2 text-xs text-ink-3">Findings are for reading: an edition already recorded is not changed. In act mode the line is repaired before recording.</p>
            </Card>

            <!-- ================= SCOPES ================= -->
            <Card title="Scopes to look at" note="edit a scope on its story page: edited fields are locked" class="lg:col-span-3">
                <div class="grid gap-6 md:grid-cols-2">
                    <div>
                        <div class="mb-1 text-xs tracking-wider text-ink-3 uppercase">Suspect: most of the story's headlines fall outside</div>
                        <p v-if="!scopes.suspect.length" class="text-sm text-ink-3">None.</p>
                        <ul class="space-y-2 text-sm">
                            <li v-for="x in scopes.suspect" :key="x.advice">
                                <Link :href="`/stories/${x.story_id}#scope`" class="text-series-1 hover:underline">{{ x.title ?? `story ${x.story_id}` }}</Link>
                                <span class="text-xs text-ink-3"> · {{ x.headlines }} headlines · {{ x.at ? relative(x.at) : '' }}</span>
                                <p v-if="x.scope" class="text-xs text-ink-2">{{ x.scope.event }} <span class="text-ink-3">· {{ [...x.scope.who, ...x.scope.where].join(' · ') }}</span></p>
                            </li>
                        </ul>
                    </div>
                    <div>
                        <div class="mb-1 text-xs tracking-wider text-ink-3 uppercase">Recently widened or edited</div>
                        <p v-if="!scopes.changes.length" class="text-sm text-ink-3">None.</p>
                        <ul class="space-y-2 text-sm">
                            <li v-for="(x, i) in scopes.changes" :key="i">
                                <Link :href="`/stories/${x.story_id}#scope`" class="text-series-1 hover:underline">{{ x.title ?? `story ${x.story_id}` }}</Link>
                                <span class="text-xs text-ink-3"> · {{ x.change }} · {{ x.at ? relative(x.at) : '' }}</span>
                                <p v-if="x.detail" class="text-xs text-ink-2">{{ x.detail }}</p>
                            </li>
                        </ul>
                    </div>
                </div>
            </Card>
        </div>
    </AppLayout>
</template>
