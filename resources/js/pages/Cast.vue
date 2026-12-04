<script setup lang="ts">
/**
 * The Broadcast's cast, laid out by Fable (docs/fable/mockups/CastPage.mock.vue, REPORTING.md §7):
 *   - groups down the left with counts; the page is one scroll, the rail jumps
 *   - desks as a grid, desk × shift (an empty shift is obvious)
 *   - field reporters as a table tied to the stories they follow; free ones are "on the bench"; a followed story with
 *     nobody on it is flagged at the top
 *   - analysts: a place for Fable's data analysts, not built yet
 *   - one detail panel on the right for whoever is selected: their story, voice, speed, intro, and the face builder
 *     (animals by family, with an animal someone already has dimmed and labelled)
 */
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import AvatarBuilder from '@/components/ww/AvatarBuilder.vue';
import PickList from '@/components/ww/PickList.vue';
import type { PickOption } from '@/components/ww/PickList.vue';
import ReporterFace from '@/components/reporter/reporter-face.vue';
import { bind, lookOf } from '@/lib/reporters';
import type { Look, Mood } from '@/lib/reporters';

interface Person { id: string; key: string; slot: string; name: string; role: string; covers: string; shift: string; why: string;
    voice: string; speaker: number | null; speed: number; intro: string; avatars: Look[]; temperament?: string; home?: string[] }
interface Role { key: string; role: string; covers: string; people: Person[] }
interface Voice { id: string; accent: string; name: string; quality: string; speakers: { id: number; name: string }[] }
interface Followed { id: number; title: string; kind: string | null; reporter: string | null; state: 'on air' | 'news waiting' | 'no news' | 'quiet';
    quiet: number; updates: number; day: number; last: string; lastEdition: string | null }
interface AnalystRow { id: string; label: string; streams: string[]; findings: { title: string; unusual: string | null; score: number; aired: string | null }[]; last_aired: string | null }
const props = defineProps<{ roles: Role[]; voices: Voice[]; stories: Followed[]; analysts: AnalystRow[] }>();

const everyone = computed(() => props.roles.flatMap((r) => r.people));
const roleOf = (k: string) => props.roles.find((r) => r.key === k);
const peopleOf = (k: string) => roleOf(k)?.people ?? [];
const DESKS = ['world', 'americas', 'business', 'science', 'weather'];
// desks with one person, on every edition (no shifts): technology, and the two political correspondents
const EVERY = ['tech', 'politics_world', 'politics_us'];
const SHIFTS = [['morning', 'Weekday mornings'], ['evening', 'Weekday evenings'], ['weekend', 'Weekends']] as const;

// --- edits (name, voice, speaker, speed), saved one person at a time
const edits = reactive(Object.fromEntries(everyone.value.map((p) => [p.id, { name: p.name, voice: p.voice, speaker: p.speaker, speed: p.speed }])));
const saved = ref<string | null>(null);
const groups = computed(() => {
    const g: Record<string, Voice[]> = {};
    for (const v of props.voices) (g[v.accent] ??= []).push(v);
    return g;
});
const voiceOf = (id: string) => props.voices.find((v) => v.id === id);
const voiceLabel = (p: Person) => {
    const e = edits[p.id];
    const v = voiceOf(e.voice);
    const sp = v?.speakers.find((s) => s.id === e.speaker)?.name;
    return `${v?.name ?? e.voice}${sp && (v?.speakers.length ?? 0) > 1 ? ` · ${sp}` : ''}`;
};
const changed = (p: Person) => JSON.stringify(edits[p.id]) !== JSON.stringify({ name: p.name, voice: p.voice, speaker: p.speaker, speed: p.speed });
// One voice per person. A voice is a speaker, whatever the quality (lessac-high and lessac-medium are one person).
const voiceKey = (voice: string, speaker: number | null | undefined) => `${voice.replace(/-(x_low|low|medium|high)$/, '')}:${speaker ?? ''}`;
const holderOf = (voice: string, speaker: number | null | undefined, except?: string) =>
    everyone.value.find((o) => o.id !== except && voiceKey(o.voice, o.speaker) === voiceKey(voice, speaker)) ?? null;
const usedBy = (p: Person) => everyone.value.filter((o) => o.id !== p.id && voiceKey(o.voice, o.speaker) === voiceKey(edits[p.id].voice, edits[p.id].speaker)).map((o) => edits[o.id].name);
const takenCount = (v: Voice) => v.speakers.filter((s) => holderOf(v.id, s.id)).length;
// the pickers' lists (computed once per change, not on every render): taken entries carry their holder's name
const holders = computed(() => new Map(everyone.value.map((o) => [voiceKey(o.voice, o.speaker), o])));
const holderName = (voice: string, speaker: number | null, except: string) => { const h = holders.value.get(voiceKey(voice, speaker)); return h && h.id !== except ? edits[h.id].name : null; };
const voiceOptions = computed<PickOption[]>(() => props.voices.map((v) => ({ value: v.id, label: v.name, group: v.accent,
    sub: v.speakers.length > 1 ? `${v.quality} · ${v.speakers.length} speakers, ${takenCount(v)} taken` : v.quality,
    taken: v.speakers.length ? (takenCount(v) === v.speakers.length ? 'all taken' : null) : holderName(v.id, null, sel.value?.id ?? '') })));
const speakerOptions = computed<PickOption[]>(() => (voiceOf(edits[sel.value?.id ?? '']?.voice ?? '')?.speakers ?? []).map((s) => ({ value: String(s.id), label: s.name,
    taken: holderName(edits[sel.value!.id].voice, s.id, sel.value!.id) })));
const voiceText = (id: string, speaker: number | null) => { const v = voiceOf(id); const sp = v?.speakers.find((x) => x.id === speaker)?.name; return `${v?.name ?? id}${sp ? ` · ${sp}` : ''}`; };
let audio: HTMLAudioElement | null = null;
const playing = ref<string | null>(null);
function hear(p: Person) {
    const e = edits[p.id];
    const q = new URLSearchParams({ voice: e.voice, text: p.intro.replace(p.name, e.name), speed: String(e.speed), ...(e.speaker != null ? { speaker: String(e.speaker) } : {}) });
    audio?.pause();
    audio = new Audio(`/admin/narration/preview?${q}`);
    playing.value = p.id;
    audio.onended = audio.onerror = () => (playing.value = null);
    void audio.play();
}
function save(p: Person) {
    router.post(`/admin/cast/${p.id}`, { ...edits[p.id] }, { preserveScroll: true, onSuccess: () => { saved.value = p.id; setTimeout(() => (saved.value = null), 3000); } });
}
// Picking a voice applies at once. If someone already has it, ask first: they get this person's voice in exchange.
const pickerKey = ref(0);   // bumped to put a select back when a swap is called off
function takeVoice(p: Person, voice: string, speaker: number | null) {
    const holder = holderOf(voice, speaker, p.id);
    if (holder && !window.confirm(`Are you sure you want to give ${edits[p.id].name} the voice ${voiceText(voice, speaker)}?\n\n`
        + `${edits[holder.id].name} has it now, and will get ${edits[p.id].name}'s voice (${voiceText(p.voice, p.speaker)}) in exchange.`)) {
        pickerKey.value++;
        return;
    }
    router.post(`/admin/cast/${p.id}/voice`, { voice, speaker }, { preserveScroll: true, onSuccess: () => {
        for (const o of everyone.value) { edits[o.id].voice = o.voice; edits[o.id].speaker = o.speaker; }
        saved.value = p.id; setTimeout(() => (saved.value = null), 3000);
    } });
}
function setVoice(p: Person, id: string) {
    const v = voiceOf(id);
    // a set of speakers: the first one nobody has (or, if all are taken, the first: a swap)
    const speaker = v?.speakers.length ? (v.speakers.find((s) => !holderOf(id, s.id, p.id))?.id ?? v.speakers[0].id) : null;
    takeVoice(p, id, speaker);
}

// --- the field: who follows what
const live = (s: Followed) => s.state !== 'quiet';
const storyOf = (id: string) => props.stories.find((s) => s.reporter === id && live(s)) ?? props.stories.find((s) => s.reporter === id) ?? null;
const ORDER = { 'news waiting': 0, 'on air': 1, 'no news': 2, quiet: 3 };
const followed = computed(() => props.stories.filter((s) => s.reporter).sort((a, b) => ORDER[a.state] - ORDER[b.state]));
const waiting = computed(() => props.stories.filter((s) => !s.reporter && live(s)));
const bench = computed(() => peopleOf('field').filter((p) => !props.stories.some((s) => s.reporter === p.id && live(s))));
const fieldPerson = (id: string | null) => everyone.value.find((p) => p.id === id);
function assign(story: number, reporter: string | null) {
    router.post(`/admin/stories/${story}/reporter`, { reporter }, { preserveScroll: true });
}
const STATE: Record<Followed['state'], string> = { 'news waiting': 'bg-warning/20 text-warning', 'on air': 'bg-series-1/15 text-series-1', 'no news': 'bg-line text-ink-2', quiet: 'bg-line text-ink-3' };
const stateMood = (s: Followed | null): Mood => (!s ? 'level' : s.state === 'news waiting' ? 'excited' : s.state === 'on air' ? 'concerned' : 'level');

// --- the rail and the search
const RAIL = computed(() => [
    { key: 'anchor', title: 'Anchors', n: peopleOf('anchor').length },
    { key: 'desks', title: 'Desks', n: DESKS.reduce((n, d) => n + peopleOf(d).length, 0) },
    { key: 'every', title: 'Every edition', n: EVERY.reduce((n, d) => n + peopleOf(d).length, 0) },
    { key: 'field', title: 'Field', n: peopleOf('field').length },
    { key: 'analysts', title: 'Analysts', n: peopleOf('data').length },
    { key: 'trends', title: 'Culture & trends', n: peopleOf('trends').length },
    { key: 'offair', title: 'Off air', n: peopleOf('analyst').length },
]);
const find = ref('');
const hit = (p: Person) => {
    const q = find.value.trim().toLowerCase();
    if (!q) return true;
    return [edits[p.id].name, p.role, p.temperament ?? '', voiceLabel(p), String(lookOf(p).animal ?? '')].some((x) => x.toLowerCase().includes(q));
};

// --- the selected person (the detail panel)
// ?person=id opens on that person (the Faces and Voices galleries link here)
const asked = typeof location !== 'undefined' ? new URLSearchParams(location.search).get('person') : null;
const selected = ref<string>((asked && everyone.value.some((p) => p.id === asked) ? asked : null) ?? peopleOf('anchor')[0]?.id ?? everyone.value[0]?.id ?? '');
const sel = computed(() => everyone.value.find((p) => p.id === selected.value) ?? everyone.value[0]);
const selStory = computed(() => (sel.value?.slot === 'field' ? storyOf(sel.value.id) : null));
const assignTo = ref<number | ''>('');
// animal → who has it, for the face builder
const taken = computed(() => Object.fromEntries(everyone.value.map((p) => [String(lookOf(p).animal), edits[p.id].name])));
</script>

<template>
    <AppLayout title="Broadcast cast">
        <div class="grid gap-5 xl:grid-cols-[170px_minmax(0,1fr)_380px]">
            <!-- the rail -->
            <aside class="self-start xl:sticky xl:top-4">
                <nav class="flex flex-wrap gap-1 xl:flex-col">
                    <a v-for="g in RAIL" :key="g.key" :href="`#${g.key}`" class="flex justify-between gap-3 rounded-lg px-2.5 py-1.5 text-sm text-ink-2 hover:bg-panel hover:text-ink">
                        <span>{{ g.title }}</span><b class="font-normal text-ink-3">{{ g.n }}</b></a>
                </nav>
                <p class="mt-3 text-xs leading-relaxed text-ink-3">{{ everyone.length }} people · {{ followed.filter(live).length }} stories followed ·
                    {{ bench.length }} on the bench</p>
                <input v-model="find" placeholder="Find a name, animal or voice" class="mt-2 w-full rounded-lg border border-line bg-surface px-2 py-1.5 text-sm" />
                <p v-if="!voices.length" class="mt-3 text-xs text-critical">The Voice studio is unreachable, so voices can't be listed right now.</p>
            </aside>

            <main class="min-w-0">
                <!-- anchors -->
                <section id="anchor" class="mb-8 scroll-mt-4">
                    <h2 class="mb-3 text-base font-semibold text-warning">Anchors <small class="ml-2 font-normal text-ink-3">{{ roleOf('anchor')?.covers }}</small></h2>
                    <div class="grid gap-2.5 md:grid-cols-3">
                        <button v-for="p in peopleOf('anchor')" v-show="hit(p)" :key="p.id" class="person" :class="{ on: selected === p.id }" @click="selected = p.id">
                            <span class="face h-13 w-13"><ReporterFace v-bind="bind(lookOf(p))" mood="warm" :size="52" framing="face" :label="p.name" /></span>
                            <span class="who"><b>{{ edits[p.id].name }}</b><i>{{ p.shift === 'main' ? 'The anchor' : 'Stands in' }}</i><em>{{ voiceLabel(p) }}</em></span>
                        </button>
                    </div>
                </section>

                <!-- desks: desk × shift -->
                <section id="desks" class="mb-8 scroll-mt-4">
                    <h2 class="mb-3 text-base font-semibold text-warning">Desks <small class="ml-2 font-normal text-ink-3">The day's news by subject. Each shift's reporter gets that edition most of the time.</small></h2>
                    <div class="grid grid-cols-[150px_repeat(3,minmax(0,1fr))] items-center gap-x-2.5 gap-y-2">
                        <div /><div v-for="[, label] in SHIFTS" :key="label" class="px-1 text-xs font-semibold tracking-wider text-ink-3 uppercase">{{ label }}</div>
                        <template v-for="d in DESKS" :key="d">
                            <div class="flex flex-col pr-2 leading-tight"><b class="text-sm">{{ roleOf(d)?.role }}</b><i class="text-xs text-ink-3 not-italic">{{ roleOf(d)?.covers }}</i></div>
                            <template v-for="[shift] in SHIFTS" :key="shift">
                                <button v-for="p in peopleOf(d).filter((x) => x.shift === shift).slice(0, 1)" :key="p.id" class="person" :class="{ on: selected === p.id, dim: !hit(p) }" @click="selected = p.id">
                                    <span class="face h-11 w-11"><ReporterFace v-bind="bind(lookOf(p))" mood="warm" :size="44" framing="face" :label="p.name" /></span>
                                    <span class="who"><b>{{ edits[p.id].name }}</b><em>{{ voiceLabel(p) }}</em></span>
                                </button>
                                <div v-if="!peopleOf(d).some((x) => x.shift === shift)" class="rounded-lg border border-dashed border-warning/60 p-3 text-xs text-warning">Nobody on this shift</div>
                            </template>
                        </template>
                    </div>
                </section>

                <!-- one person to a desk, on every edition -->
                <section id="every" class="mb-8 scroll-mt-4">
                    <h2 class="mb-3 text-base font-semibold text-warning">Every edition <small class="ml-2 font-normal text-ink-3">One reporter to the desk, on every edition: technology, world politics, US politics.</small></h2>
                    <div class="grid gap-2.5 md:grid-cols-3">
                        <template v-for="d in EVERY" :key="d">
                            <button v-for="p in peopleOf(d)" v-show="hit(p)" :key="p.id" class="person" :class="{ on: selected === p.id }" @click="selected = p.id">
                                <span class="face h-13 w-13"><ReporterFace v-bind="bind(lookOf(p))" mood="warm" :size="52" framing="face" :label="p.name" /></span>
                                <span class="who"><b>{{ edits[p.id].name }}</b><i>{{ roleOf(d)?.role }}</i><em>{{ voiceLabel(p) }}</em></span>
                            </button>
                        </template>
                    </div>
                </section>

                <!-- the field -->
                <section id="field" class="mb-8 scroll-mt-4">
                    <h2 class="mb-3 text-base font-semibold text-warning">Field <small class="ml-2 font-normal text-ink-3">One reporter per story we're following: they give every update on it, edition after edition.</small></h2>
                    <div v-for="s in waiting" :key="s.id" class="mb-2 flex flex-wrap items-center gap-2 rounded-lg border border-warning/50 bg-warning/10 px-3 py-2 text-sm">
                        <b>No reporter yet:</b> {{ s.title }} <span class="text-ink-3">· {{ s.state }}, day {{ s.day }}</span>
                        <select class="ml-auto rounded border border-line bg-surface px-2 py-1 text-sm" @change="assign(s.id, ($event.target as HTMLSelectElement).value)">
                            <option value="">Assign from the bench…</option><option v-for="p in bench" :key="p.id" :value="p.id">{{ edits[p.id].name }} ({{ p.temperament }})</option>
                        </select>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead><tr class="border-b border-line text-left text-xs tracking-wider text-ink-3 uppercase">
                                <th class="px-2 py-1.5">Reporter</th><th class="px-2 py-1.5">Following</th><th class="px-2 py-1.5">Status</th><th class="px-2 py-1.5 text-right">Day</th><th class="px-2 py-1.5 text-right">Updates</th><th class="px-2 py-1.5">Last on air</th>
                            </tr></thead>
                            <tbody>
                                <tr v-for="s in followed" v-show="!fieldPerson(s.reporter) || hit(fieldPerson(s.reporter)!)" :key="s.id" class="cursor-pointer border-b border-line/60 hover:bg-panel"
                                    :class="{ 'bg-warning/5': selected === s.reporter, 'opacity-50': s.state === 'quiet' }" @click="s.reporter && (selected = s.reporter)">
                                    <td class="px-2 py-1.5">
                                        <div v-if="fieldPerson(s.reporter)" class="flex items-center gap-2 whitespace-nowrap">
                                            <span class="face h-9 w-9"><ReporterFace v-bind="bind(lookOf(fieldPerson(s.reporter)!))" :mood="stateMood(s)" :size="36" framing="face" /></span>
                                            <span class="flex flex-col leading-tight"><b>{{ edits[s.reporter!].name }}</b><i class="text-xs text-ink-3 not-italic">{{ fieldPerson(s.reporter)!.temperament }}</i></span>
                                        </div>
                                        <span v-else class="text-ink-3">{{ s.reporter }}</span>
                                    </td>
                                    <td class="px-2 py-1.5"><a :href="`/stories/${s.id}`" class="font-medium hover:text-series-1" @click.stop>{{ s.title }}</a><i class="ml-2 text-xs text-ink-3 not-italic">{{ s.kind }}</i></td>
                                    <td class="px-2 py-1.5"><span class="rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap" :class="STATE[s.state]">{{ s.state }}{{ s.state === 'no news' ? ` · ${s.quiet}/2` : '' }}</span></td>
                                    <td class="px-2 py-1.5 text-right tabular-nums">{{ s.day }}</td>
                                    <td class="px-2 py-1.5 text-right tabular-nums">{{ s.updates }}</td>
                                    <td class="px-2 py-1.5 whitespace-nowrap text-ink-2">{{ s.last }}<span v-if="s.lastEdition" class="text-ink-3"> · {{ s.lastEdition }}</span></td>
                                </tr>
                                <tr v-if="!followed.length"><td colspan="6" class="px-2 py-3 text-ink-3">No followed stories yet: a story becomes followed after its first time on air.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <h3 class="mt-4 mb-2 text-sm font-semibold">On the bench <small class="ml-2 font-normal text-ink-3">{{ bench.length }} free. The next story to qualify gets whoever fits it best.</small></h3>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="p in bench" :key="p.id" class="flex items-center gap-2 rounded-full border py-1 pr-3 pl-1 text-sm"
                            :class="[selected === p.id ? 'border-warning bg-warning/10' : 'border-line bg-panel', hit(p) ? '' : 'opacity-30']" @click="selected = p.id">
                            <span class="face h-8 w-8"><ReporterFace v-bind="bind(lookOf(p))" mood="level" :size="32" framing="face" /></span>
                            <b>{{ edits[p.id].name }}</b><i class="text-xs text-ink-3 not-italic">{{ p.temperament }}</i>
                        </button>
                    </div>
                </section>

                <!-- analysts: Fable's data analysts, not built yet -->
                <section id="analysts" class="mb-8 scroll-mt-4">
                    <h2 class="mb-3 text-base font-semibold text-warning">Analysts <small class="ml-2 font-normal text-ink-3">Each watches the same data streams all the time and is on air only when something in them is unusual for that stream (checked every 15 minutes).</small></h2>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead><tr class="border-b border-line text-left text-xs tracking-wider text-ink-3 uppercase">
                                <th class="px-2 py-1.5">Analyst</th><th class="px-2 py-1.5">Watches</th><th class="px-2 py-1.5">Right now (last 24 h)</th><th class="px-2 py-1.5">Last on air</th>
                            </tr></thead>
                            <tbody>
                                <tr v-for="a in analysts" v-show="!fieldPerson(a.id) || hit(fieldPerson(a.id)!)" :key="a.id" class="cursor-pointer border-b border-line/60 align-top hover:bg-panel"
                                    :class="{ 'bg-warning/5': selected === a.id, 'opacity-55': !a.findings.length }" @click="selected = a.id">
                                    <td class="px-2 py-1.5">
                                        <div v-if="fieldPerson(a.id)" class="flex items-center gap-2 whitespace-nowrap">
                                            <span class="face h-9 w-9"><ReporterFace v-bind="bind(lookOf(fieldPerson(a.id)!))" :mood="a.findings.length ? 'curious' : 'level'" :size="36" framing="face" /></span>
                                            <span class="flex flex-col leading-tight"><b>{{ edits[a.id].name }}</b><i class="text-xs text-ink-3 not-italic">{{ a.label }}</i></span>
                                        </div>
                                    </td>
                                    <td class="max-w-64 px-2 py-1.5 text-xs text-ink-2">{{ a.streams.join(' · ') }}</td>
                                    <td class="px-2 py-1.5">
                                        <div v-for="f in a.findings" :key="f.title" class="mb-0.5"><b>{{ f.title }}</b>
                                            <span v-if="f.unusual" class="ml-1 rounded-full bg-warning/20 px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-warning">{{ f.unusual }}</span>
                                            <span v-if="f.aired" class="ml-1 text-xs text-ink-3">· aired {{ f.aired }}</span></div>
                                        <i v-if="!a.findings.length" class="text-ink-3 not-italic">Nothing unusual: no segment</i>
                                    </td>
                                    <td class="px-2 py-1.5 whitespace-nowrap text-ink-2">{{ a.last_aired ?? '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- culture & trends -->
                <section id="trends" class="mb-8 scroll-mt-4">
                    <h2 class="mb-3 text-base font-semibold text-warning">Culture &amp; trends <small class="ml-2 font-normal text-ink-3">What people are saying, searching and betting on: beliefs and curiosity, not facts.</small></h2>
                    <div class="grid gap-2.5 md:grid-cols-3">
                        <button v-for="p in peopleOf('trends')" v-show="hit(p)" :key="p.id" class="person" :class="{ on: selected === p.id }" @click="selected = p.id">
                            <span class="face h-13 w-13"><ReporterFace v-bind="bind(lookOf(p))" mood="curious" :size="52" framing="face" :label="p.name" /></span>
                            <span class="who"><b>{{ edits[p.id].name }}</b><i>{{ SHIFTS.find(([k]) => k === p.shift)?.[1] }}</i><em>{{ voiceLabel(p) }}</em></span>
                        </button>
                    </div>
                </section>

                <!-- off air -->
                <section id="offair" class="mb-8 scroll-mt-4">
                    <h2 class="mb-3 text-base font-semibold text-warning">Off air <small class="ml-2 font-normal text-ink-3">Writes the Broadcast and answers on Ask; never on the programme.</small></h2>
                    <div class="grid gap-2.5 md:grid-cols-3">
                        <button v-for="p in peopleOf('analyst')" :key="p.id" class="person" :class="{ on: selected === p.id }" @click="selected = p.id">
                            <span class="face h-13 w-13"><ReporterFace v-bind="bind(lookOf(p))" mood="curious" :size="52" framing="face" :label="p.name" /></span>
                            <span class="who"><b>{{ edits[p.id].name }}</b><i>The model in the background</i><em>{{ voiceLabel(p) }}</em></span>
                        </button>
                    </div>
                </section>
            </main>

            <!-- the selected person: their story, voice and face in one place -->
            <aside v-if="sel" class="flex flex-col gap-3 self-start xl:sticky xl:top-4 xl:max-h-[calc(100vh-2rem)] xl:overflow-auto">
                <div class="grid h-48 shrink-0 place-items-end overflow-hidden rounded-2xl bg-[radial-gradient(ellipse_at_50%_30%,#2f4470,#141c30)]">
                    <ReporterFace :key="sel.id" v-bind="bind(lookOf(sel))" :mood="stateMood(selStory) === 'level' ? 'warm' : stateMood(selStory)" :size="180" framing="bust" :label="sel.name" />
                </div>
                <div>
                    <input v-model="edits[sel.id].name" class="w-full rounded border border-transparent bg-transparent text-xl font-bold hover:border-line focus:border-line" />
                    <div class="text-sm text-warning">{{ sel.role }}<template v-if="sel.slot !== 'field' && sel.slot !== 'data' && sel.shift"> · {{ sel.shift }}</template><template v-if="sel.temperament"> · {{ sel.temperament }}</template><template v-if="sel.home?.length"> · {{ sel.home.join(', ') }}</template></div>
                    <p class="mt-1 text-sm text-ink-2">{{ sel.why }}</p>
                </div>

                <div v-if="sel.slot === 'field'" class="box">
                    <label>Following</label>
                    <template v-if="selStory">
                        <a :href="`/stories/${selStory.id}`" class="font-semibold hover:text-series-1">{{ selStory.title }}</a>
                        <span class="text-xs text-ink-3">{{ selStory.state }} · day {{ selStory.day }} · {{ selStory.updates }} on air · last {{ selStory.last }}</span>
                        <div class="flex gap-2"><button class="btn" @click="assign(selStory.id, null)" title="Next edition, whoever fits it best takes it">Release</button></div>
                    </template>
                    <template v-else>
                        <span class="text-sm text-ink-3">On the bench.</span>
                        <div class="flex gap-2">
                            <select v-model="assignTo" class="min-w-0 flex-1 rounded border border-line bg-surface px-2 py-1 text-sm">
                                <option value="">Give them a followed story…</option>
                                <option v-for="s in stories.filter(live)" :key="s.id" :value="s.id">{{ s.title }}{{ s.reporter ? ` (now ${edits[s.reporter]?.name ?? s.reporter})` : '' }}</option>
                            </select>
                            <button class="btn" :disabled="assignTo === ''" @click="assignTo !== '' && assign(assignTo, sel.id); assignTo = ''">Assign</button>
                        </div>
                    </template>
                </div>

                <div class="box">
                    <label>Voice</label>
                    <PickList :key="`v${pickerKey}-${sel.id}`" :options="voiceOptions" :value="edits[sel.id].voice" @pick="(id) => setVoice(sel, id)" />
                    <template v-if="voiceOf(edits[sel.id].voice)?.speakers.length">
                        <label>Speaker</label>
                        <PickList :key="`s${pickerKey}-${sel.id}`" :options="speakerOptions" :value="String(edits[sel.id].speaker)" @pick="(sp) => takeVoice(sel, edits[sel.id].voice, Number(sp))" />
                    </template>
                    <label>Speed {{ edits[sel.id].speed.toFixed(2) }}×</label>
                    <input v-model.number="edits[sel.id].speed" type="range" min="0.8" max="1.15" step="0.01" class="w-full" />
                    <p class="text-xs text-ink-3">One voice each. Amber marks a voice someone has: picking it swaps (you'll be asked first). Voices apply at once; name and speed need Save.</p>
                    <p v-if="usedBy(sel).length" class="text-xs text-warning">Same voice as {{ usedBy(sel).join(', ') }}</p>
                    <div class="flex items-center gap-2">
                        <button class="btn" @click="hear(sel)">{{ playing === sel.id ? '♪ playing…' : '▶ Hear intro' }}</button>
                        <button class="rounded-lg bg-series-1 px-3 py-1 text-sm font-semibold text-black disabled:opacity-40" :disabled="!changed(sel)" @click="save(sel)">Save</button>
                        <span v-if="saved === sel.id" class="text-xs text-good">✓ saved</span>
                    </div>
                </div>

                <div class="box">
                    <label>Face</label>
                    <AvatarBuilder :key="sel.id" :member="{ key: sel.id, name: sel.name, role: sel.role, avatars: sel.avatars }" :taken="taken" stacked />
                </div>
            </aside>
        </div>
    </AppLayout>
</template>

<style scoped>
@reference "../../css/app.css";
.person { @apply flex min-w-0 items-center gap-2.5 rounded-xl border border-line bg-panel px-2.5 py-2 text-left; }
.person.on { @apply border-warning bg-warning/10; }
.person.dim { @apply opacity-30; }
.face { @apply grid shrink-0 place-items-center overflow-hidden rounded-full bg-[#24304a]; }
.who { @apply flex min-w-0 flex-col text-sm leading-tight; }
.who b, .who i, .who em { @apply truncate; }
.who i, .who em { @apply text-xs text-ink-3 not-italic; }
.box { @apply flex flex-col gap-1.5 rounded-xl border border-line bg-panel p-3; }
.box label { @apply text-xs font-semibold tracking-wider text-ink-3 uppercase; }
.taken { color: #e8a33d; }
.btn { @apply rounded-lg border border-line px-3 py-1 text-sm hover:border-ink-3 disabled:opacity-40; }
</style>
