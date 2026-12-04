<script setup lang="ts">
/**
 * A cast member's faces: one or more avatars (with several, each Broadcast edition picks one at random). Pickers are
 * built from the kit's data (ANIMALS and their coats, OUTFITS, HATS, EXTRAS), so new animals and clothes appear
 * without a code change. A live preview in any mood; the kit's problemsWith() checks a look before it is saved.
 */
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import ReporterFace from '@/components/reporter/reporter-face.vue';
import { ANIMALS } from '@/components/reporter/animals.js';
import { MOODS } from '@/components/reporter/moods.js';
import { problemsWith } from '@/components/reporter/reporter-face.js';
import { EXTRAS, HATS, OUTFITS } from '@/components/reporter/wardrobe.js';
import { bind, known, lookOf } from '@/lib/reporters';
import type { Look, Mood } from '@/lib/reporters';

// taken: animal → who already has it (dimmed, so two reporters don't end up the same animal by accident)
// stacked: preview above the choices (for a narrow side panel)
const props = defineProps<{ member: { key: string; name: string; role: string; avatars: Look[] }; taken?: Record<string, string>; stacked?: boolean }>();
const animals = ANIMALS as Record<string, { label: string; variants?: Record<string, { label: string }> }>;
// the animals by family (Fable's groups); anything the kit adds later lands in "More"
const FAMILIES: [string, string[]][] = [
    ['Familiar', ['bear', 'panda', 'rabbit', 'fox', 'cat', 'dog', 'mouse', 'koala', 'frog', 'pig', 'elephant']],
    ['Big and bold', ['lion', 'lioness', 'tiger', 'wolf', 'bull', 'hippo', 'moose', 'giraffe', 'monkey', 'sheep', 'llama', 'bison', 'boar', 'yak', 'camel']],
    ['Birds', ['owl', 'eagle', 'penguin', 'duck', 'parrot', 'flamingo', 'toucan', 'pelican', 'pigeon', 'crane', 'roadrunner']],
    ['Sea and water', ['octopus', 'walrus', 'otter', 'manatee', 'orca', 'narwhal', 'axolotl', 'platypus', 'beaver']],
    ['The Americas', ['jaguar', 'coati', 'iguana', 'coyote', 'capybara', 'armadillo', 'sloth', 'tapir', 'opossum', 'raccoon', 'marmot', 'bighorn', 'lynx', 'squirrel', 'reindeer']],
    ['Less common', ['redPanda', 'fennec', 'hedgehog', 'chameleon', 'pangolin', 'quokka', 'meerkat', 'lemur', 'bat', 'tanuki', 'orangutan']],
];
const families = computed(() => {
    const placed = new Set<string>();
    const out = FAMILIES.map(([f, list]) => [f, list.filter((a) => animals[a] && !placed.has(a) && placed.add(a))] as [string, string[]]);
    out.push(['More', Object.keys(animals).filter((a) => !placed.has(a))]);
    return out.filter(([, list]) => list.length);
});
const holder = (a: string) => (props.taken?.[a] && props.taken[a] !== props.member.name ? props.taken[a] : null);
const outfits = OUTFITS as Record<string, { label: string; when?: string }>;
const hats = HATS as Record<string, { label: string; when?: string }>;
const extras = EXTRAS as Record<string, { label: string; when?: string }>;
const moods = MOODS as Record<string, { label: string; when: string }>;

const clone = (l: Look): Look => ({ animal: l.animal, variant: l.variant ?? null, outfit: l.outfit, outfitColor: l.outfitColor ?? null, accent: l.accent ?? null,
    hat: l.hat ?? null, hatColor: l.hatColor ?? null, extras: [...(l.extras ?? [])] });
const list = ref<Look[]>([]);
const missing = ref<string[]>([]);
const sel = ref(0);
const mood = ref<Mood>('warm');
const saved = ref(false);
function reset() {
    const valid = props.member.avatars.filter(known);
    missing.value = props.member.avatars.filter((a) => !known(a)).map((a) => (a as unknown as Look).animal);
    list.value = (valid.length ? valid : [lookOf(props.member)]).map(clone);
    sel.value = 0;
}
reset();
watch(() => props.member.key, reset);
const look = computed(() => list.value[sel.value]);
const variants = computed(() => [{ key: null as string | null, label: animals[look.value.animal]?.label ?? '' },
    ...Object.entries(animals[look.value.animal]?.variants ?? {}).map(([k, v]) => ({ key: k as string | null, label: v.label }))]);
const problems = computed(() => list.value.flatMap((l, i) => (problemsWith({ ...l, mood: 'level' }) as string[]).map((p) => `Face ${i + 1}: ${p}`)));
const changed = computed(() => JSON.stringify(list.value) !== JSON.stringify(props.member.avatars.filter(known).map(clone)));

function setAnimal(name: string) { look.value.animal = name; look.value.variant = null; }
function toggleExtra(name: string) { const e = look.value.extras; look.value.extras = e.includes(name) ? e.filter((x) => x !== name) : [...e, name]; }
function add() { list.value.push(clone(look.value)); sel.value = list.value.length - 1; }
function remove(i: number) { if (list.value.length > 1) { list.value.splice(i, 1); sel.value = Math.max(0, sel.value - (i <= sel.value ? 1 : 0)); } }
function save() {
    if (problems.value.length) return;
    router.post(`/admin/cast/${props.member.key}/avatars`, { avatars: list.value as unknown as Record<string, string>[] }, { preserveScroll: true,
        onSuccess: () => { saved.value = true; setTimeout(() => (saved.value = false), 3000); } });
}
const color = (v: string | null | undefined) => v ?? '#888888';
</script>

<template>
    <div class="grid gap-4" :class="stacked ? '' : 'lg:grid-cols-[17rem_minmax(0,1fr)]'">
        <div>
            <div class="mx-auto h-[250px] w-[250px] overflow-hidden rounded-2xl border border-line bg-[radial-gradient(circle,#24304a_0%,#121826_75%)]">
                <ReporterFace v-bind="bind(look)" :mood="mood" :size="250" framing="bust" :label="member.name" />
            </div>
            <div class="mt-2 flex flex-wrap justify-center gap-2">
                <button v-for="(l, i) in list" :key="i" class="relative h-14 w-14 overflow-hidden rounded-full border-2" :class="i === sel ? 'border-series-1' : 'border-line'"
                    :aria-label="`Face ${i + 1}`" @click="sel = i">
                    <ReporterFace v-bind="bind(l)" mood="warm" :size="56" />
                </button>
                <button v-if="list.length < 6" class="h-14 w-14 rounded-full border-2 border-dashed border-line text-xl text-ink-3 hover:border-ink-3" title="Add another face (each edition picks one at random)" @click="add">+</button>
            </div>
            <p class="mt-2 text-center text-xs text-ink-3">{{ list.length > 1 ? `${list.length} faces: each Broadcast edition picks one at random` : 'One face. Add more to rotate between editions.' }}</p>
            <div class="mt-2 flex justify-center gap-2">
                <button v-if="list.length > 1" class="rounded-lg border border-line px-3 py-1 text-sm hover:border-ink-3" @click="remove(sel)">Remove this face</button>
                <button class="rounded-lg bg-series-1 px-3 py-1 text-sm font-semibold text-black disabled:opacity-40" :disabled="!changed || problems.length > 0" @click="save">Save faces</button>
                <span v-if="saved" class="self-center text-xs text-good">✓ saved</span>
            </div>
            <p v-for="p in problems" :key="p" class="mt-1 text-xs text-critical">{{ p }}</p>
            <p v-if="missing.length" class="mt-1 text-xs text-warning">Saved face(s) use an animal this build doesn't have ({{ missing.join(', ') }}); showing the default instead.</p>
        </div>
        <div class="grid content-start gap-3 text-sm">
            <div><div class="mb-1 text-xs text-ink-3 uppercase">Animal <span class="normal-case">· dimmed: someone has it (hover for who)</span></div>
                <div v-for="[fam, list] in families" :key="fam" class="mb-1.5"><div class="mb-0.5 text-[11px] text-ink-3">{{ fam }}</div>
                    <button v-for="name in list" :key="name" class="mr-1 mb-1 rounded-lg border px-2 py-0.5"
                        :class="[look.animal === name ? 'border-series-1 bg-series-1/10' : 'border-line', holder(name) && look.animal !== name ? 'opacity-40' : '']"
                        :title="holder(name) ? `${holder(name)} has this animal` : ''" @click="setAnimal(name)">{{ animals[name].label }}</button></div></div>
            <div v-if="variants.length > 1"><div class="mb-1 text-xs text-ink-3 uppercase">Coat</div>
                <button v-for="v in variants" :key="String(v.key)" class="mr-1 mb-1 rounded-lg border px-2 py-0.5" :class="look.variant === v.key ? 'border-series-1 bg-series-1/10' : 'border-line'" @click="look.variant = v.key">{{ v.label }}</button></div>
            <div><div class="mb-1 text-xs text-ink-3 uppercase">Outfit</div>
                <button v-for="(def, name) in outfits" :key="name" :title="def.when" class="mr-1 mb-1 rounded-lg border px-2 py-0.5" :class="look.outfit === name ? 'border-series-1 bg-series-1/10' : 'border-line'" @click="look.outfit = String(name)">{{ def.label }}</button>
                <div class="mt-1 flex items-center gap-3 text-xs text-ink-3">
                    <label class="flex items-center gap-1">colour <input type="color" :value="color(look.outfitColor)" @input="look.outfitColor = ($event.target as HTMLInputElement).value" /></label>
                    <label class="flex items-center gap-1">accent <input type="color" :value="color(look.accent)" @input="look.accent = ($event.target as HTMLInputElement).value" /></label>
                    <button class="underline" @click="look.outfitColor = null; look.accent = null">its own colours</button>
                </div></div>
            <div><div class="mb-1 text-xs text-ink-3 uppercase">Hat</div>
                <button class="mr-1 mb-1 rounded-lg border px-2 py-0.5" :class="!look.hat ? 'border-series-1 bg-series-1/10' : 'border-line'" @click="look.hat = null">None</button>
                <button v-for="(def, name) in hats" :key="name" :title="def.when" class="mr-1 mb-1 rounded-lg border px-2 py-0.5" :class="look.hat === name ? 'border-series-1 bg-series-1/10' : 'border-line'" @click="look.hat = String(name)">{{ def.label }}</button>
                <label v-if="look.hat" class="ml-2 inline-flex items-center gap-1 text-xs text-ink-3">colour <input type="color" :value="color(look.hatColor)" @input="look.hatColor = ($event.target as HTMLInputElement).value" /></label></div>
            <div><div class="mb-1 text-xs text-ink-3 uppercase">Extras</div>
                <button v-for="(def, name) in extras" :key="name" :title="def.when" class="mr-1 mb-1 rounded-lg border px-2 py-0.5" :class="look.extras.includes(String(name)) ? 'border-series-1 bg-series-1/10' : 'border-line'" @click="toggleExtra(String(name))">{{ def.label }}</button></div>
            <div><div class="mb-1 text-xs text-ink-3 uppercase">Preview a mood</div>
                <button v-for="(def, name) in moods" :key="name" :title="def.when" class="mr-1 mb-1 rounded-lg border px-2 py-0.5" :class="mood === name ? 'border-warning bg-warning/10' : 'border-line'" @click="mood = name as Mood">{{ def.label }}</button>
                <p class="mt-1 text-xs text-ink-3">{{ moods[mood].label }}: {{ moods[mood].when }}.</p></div>
            <p class="text-xs text-ink-3">On air, clothes also follow the story: a headset when live, a raincoat when rain is forecast, a winter coat when it's cold.</p>
        </div>
    </div>
</template>
