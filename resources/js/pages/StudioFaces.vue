<script setup lang="ts">
/**
 * Faces: the cast's avatars in one gallery, the sibling of Backdrops (docs/PLAN-NAVIGATION.md Phase 3).
 *
 *   Faces     every face each person has (an edition picks one of them at random: Cast::pickAvatar)
 *   Moods     each person's first face in every mood (there is no neutral face: Support/Moods)
 *   Outfits   each person's first face dressed for a story's tags (the kit's dressFor: rain → raincoat, cold → coat
 *             and beanie, live → headset…), as the Broadcast dresses them
 *
 * Filter by role or name; a name links to that person on the Cast page, where faces are changed. The faces here are
 * still (motion reduced), so a page of hundreds stays light. ?sheet=faces|moods|outfits&role=world opens on one.
 */
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import ReporterFace from '@/components/reporter/reporter-face.vue';
import { STORY_RULES } from '@/components/reporter/cast.js';
import { bind, dressed, lookOf } from '@/lib/reporters';
import type { Look, Mood } from '@/lib/reporters';

interface Person { id: string; key: string; slot: string; name: string; role: string; shift: string | null; avatars: Look[] }
const props = defineProps<{ people: Person[]; roles: { key: string; role: string }[] }>();

const query = new URLSearchParams(typeof location !== 'undefined' ? location.search : '');
const SHEETS = [['faces', 'Faces'], ['moods', 'Moods'], ['outfits', 'Outfits']] as const;
type Sheet = (typeof SHEETS)[number][0];
const sheet = ref<Sheet>((['faces', 'moods', 'outfits'] as string[]).includes(query.get('sheet') ?? '') ? (query.get('sheet') as Sheet) : 'faces');
const role = ref(query.get('role') ?? '');
const find = ref('');
const MOODS: Mood[] = ['level', 'warm', 'amused', 'excited', 'curious', 'surprised', 'concerned', 'skeptical', 'stern', 'grave', 'urgent'];
const OUTFITS: { tag: string; label: string; why: string }[] = [{ tag: '', label: 'As saved', why: 'Their own clothes' },
    ...(STORY_RULES as { tag: string; why: string }[]).map((r) => ({ tag: r.tag, label: r.tag[0].toUpperCase() + r.tag.slice(1), why: r.why }))];

const shown = computed(() => props.people.filter((p) => (!role.value || p.slot === role.value)
    && (!find.value.trim() || `${p.name} ${p.role} ${lookOf(p).animal}`.toLowerCase().includes(find.value.trim().toLowerCase()))));
// the faces each person really has (a saved one this build cannot draw is skipped by lookOf; none saved: the kit's default)
const facesOf = (p: Person): Look[] => (p.avatars.length ? p.avatars.map((a) => lookOf({ ...p, avatars: [a] })) : [lookOf(p)]);
const count = (k: string) => props.people.filter((p) => p.slot === k).length;
const describe = (l: Look) => [l.animal, l.variant, l.outfit, l.hat, ...(l.extras ?? [])].filter(Boolean).join(' · ');
</script>

<template>
    <AppLayout title="Faces">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <h1 class="mr-3 text-2xl font-semibold tracking-tight">Faces</h1>
            <button v-for="[k, label] in SHEETS" :key="k" class="rounded-lg border px-3 py-1 text-sm" :class="sheet === k ? 'border-series-1 bg-series-1/10' : 'border-line text-ink-2 hover:border-ink-3'"
                @click="sheet = k">{{ label }}</button>
            <select v-model="role" class="ml-3 rounded-lg border border-line bg-panel px-2 py-1 text-sm" aria-label="Role">
                <option value="">Everyone ({{ people.length }})</option>
                <option v-for="r in roles.filter((x) => count(x.key))" :key="r.key" :value="r.key">{{ r.role }} ({{ count(r.key) }})</option>
            </select>
            <input v-model="find" type="search" placeholder="Name, role or animal" class="w-56 rounded-lg border border-line bg-panel px-3 py-1 text-sm" />
            <span class="ml-auto text-sm text-ink-3">Looking only: faces are changed on <Link href="/cast" class="text-series-1">Cast</Link>.</span>
        </div>
        <p v-if="sheet === 'outfits'" class="mb-3 text-sm text-ink-3">How the Broadcast dresses a reporter for a line's tags:
            <template v-for="(o, i) in OUTFITS.slice(1)" :key="o.tag"><b class="text-ink-2">{{ o.tag }}</b> {{ o.why.toLowerCase() }}{{ i < OUTFITS.length - 2 ? '; ' : '.' }}</template></p>

        <div v-if="sheet === 'faces'" class="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(15rem,1fr))]">
            <article v-for="p in shown" :key="p.id" class="rounded-xl border border-line bg-panel p-3">
                <header class="mb-2"><Link :href="`/cast?person=${p.id}`" class="font-medium hover:text-series-1">{{ p.name }}</Link>
                    <div class="text-xs text-ink-3">{{ p.role }}<template v-if="p.shift && !['data', 'main'].includes(p.shift)"> · {{ p.shift }}</template> · {{ p.avatars.length || 'no' }} saved {{ p.avatars.length === 1 ? 'face' : 'faces' }}</div></header>
                <div class="flex flex-wrap gap-2">
                    <figure v-for="(l, i) in facesOf(p)" :key="i" class="m-0 text-center" :title="describe(l)">
                        <ReporterFace v-bind="bind(l)" mood="warm" :size="96" framing="bust" motion="reduced" :label="p.name" />
                        <figcaption class="max-w-24 truncate text-[11px] text-ink-3">{{ l.outfit }}</figcaption>
                    </figure>
                </div>
            </article>
        </div>

        <div v-else class="overflow-x-auto rounded-xl border border-line bg-panel">
            <table class="text-sm">
                <thead><tr class="text-xs text-ink-3">
                    <th class="sticky left-0 bg-panel px-3 py-2 text-left font-normal">Person</th>
                    <th v-for="c in sheet === 'moods' ? MOODS : OUTFITS.map((o) => o.label)" :key="c" class="px-1 py-2 font-normal capitalize">{{ c }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="p in shown" :key="p.id" class="border-t border-line/60">
                        <th class="sticky left-0 bg-panel px-3 py-1 text-left font-normal"><Link :href="`/cast?person=${p.id}`" class="hover:text-series-1">{{ p.name }}</Link>
                            <div class="text-xs text-ink-3">{{ p.role }}</div></th>
                        <template v-if="sheet === 'moods'">
                            <td v-for="m in MOODS" :key="m" class="px-1 py-1"><ReporterFace v-bind="bind(lookOf(p))" :mood="m" :size="72" framing="bust" motion="reduced" :label="`${p.name}, ${m}`" /></td>
                        </template>
                        <template v-else>
                            <td v-for="o in OUTFITS" :key="o.tag" class="px-1 py-1"><ReporterFace v-bind="bind(dressed(lookOf(p), o.tag ? [o.tag] : []))" mood="warm" :size="72" framing="bust" motion="reduced" :label="`${p.name}, ${o.label}`" /></td>
                        </template>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="!shown.length" class="text-sm text-ink-3">Nobody matches.</p>
    </AppLayout>
</template>
