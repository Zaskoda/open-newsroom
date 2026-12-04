<script setup lang="ts">
/**
 * Voices: who speaks with which voice, each with a play button, and the voices nobody has yet (docs/PLAN-NAVIGATION.md
 * Phase 3). One voice per person: a voice is a speaker whatever its quality (Cast::voiceKey), so lessac-high and
 * lessac-medium are one voice. The samples come from the existing preview route (/admin/narration/preview), in the
 * person's own speed and words. Looking only: voices are changed (and swapped) on the Cast page.
 */
import { Link } from '@inertiajs/vue3';
import { computed, onUnmounted, ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';

interface Person { id: string; slot: string; name: string; role: string; voice: string; speaker: number | null; speed: number; intro: string; voiceKey: string }
interface Voice { id: string; accent: string; name: string; quality: string; speakers: { id: number; name: string }[] }
const props = defineProps<{ people: Person[]; roles: { key: string; role: string }[]; voices: Voice[] }>();

const role = ref('');
const keyOf = (voice: string, speaker: number | null | undefined) => `${voice.replace(/-(x_low|low|medium|high)$/, '')}:${speaker ?? ''}`;
const voiceOf = (id: string) => props.voices.find((v) => v.id === id);
const label = (p: Person) => { const v = voiceOf(p.voice); const sp = v?.speakers.find((s) => s.id === p.speaker)?.name; return `${v?.name ?? p.voice}${sp ? ` · ${sp}` : ''}`; };
const shown = computed(() => props.people.filter((p) => !role.value || p.slot === role.value));
// a voice two people share (it should not happen: Cast swaps instead)
const shared = computed(() => { const n: Record<string, number> = {}; for (const p of props.people) n[p.voiceKey] = (n[p.voiceKey] ?? 0) + 1; return n; });
const taken = computed(() => new Set(props.people.map((p) => p.voiceKey)));
/** The voices (and, in a set of speakers, the speakers) nobody has: one entry per voice key, the best quality kept. */
const free = computed(() => {
    const out = new Map<string, { voice: Voice; speaker: { id: number; name: string } | null }>();
    const rank = (q: string) => ['x_low', 'low', 'medium', 'high'].indexOf(q);
    for (const v of props.voices) {
        for (const sp of v.speakers.length ? v.speakers : [null]) {
            const k = keyOf(v.id, sp?.id ?? null);
            if (taken.value.has(k)) continue;
            const had = out.get(k);
            if (!had || rank(v.quality) > rank(had.voice.quality)) out.set(k, { voice: v, speaker: sp });
        }
    }
    const list = [...out.values()];
    const byAccent: Record<string, typeof list> = {};
    for (const x of list) (byAccent[x.voice.accent] ??= []).push(x);
    return { count: list.length, byAccent };
});

let audio: HTMLAudioElement | null = null;
const playing = ref<string | null>(null);
function hear(id: string, voice: string, speaker: number | null, speed = 0.95, text?: string) {
    audio?.pause();
    if (playing.value === id) { playing.value = null; return; }
    const q = new URLSearchParams({ voice, speed: String(speed), ...(text ? { text } : {}), ...(speaker != null ? { speaker: String(speaker) } : {}) });
    audio = new Audio(`/admin/narration/preview?${q}`);
    playing.value = id;
    audio.onended = audio.onerror = () => (playing.value = null);
    void audio.play().catch(() => (playing.value = null));
}
onUnmounted(() => audio?.pause());
</script>

<template>
    <AppLayout title="Voices">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <h1 class="mr-3 text-2xl font-semibold tracking-tight">Voices</h1>
            <select v-model="role" class="rounded-lg border border-line bg-panel px-2 py-1 text-sm" aria-label="Role">
                <option value="">Everyone ({{ people.length }})</option>
                <option v-for="r in roles.filter((x) => people.some((p) => p.slot === x.key))" :key="r.key" :value="r.key">{{ r.role }}</option>
            </select>
            <span class="ml-auto text-sm text-ink-3">Looking only: voices are changed on <Link href="/cast" class="text-series-1">Cast</Link>.</span>
        </div>
        <div class="grid gap-4 xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
            <Card title="Who has which voice" :note="`${people.length} people · samples in their own words and speed`">
                <table class="w-full text-sm">
                    <tbody>
                        <tr v-for="p in shown" :key="p.id" class="border-t border-line/60 first:border-t-0">
                            <td class="w-8 py-1"><button class="h-7 w-7 rounded-full border border-line hover:border-ink-3" :aria-label="`Hear ${p.name}`" @click="hear(p.id, p.voice, p.speaker, p.speed, p.intro)">{{ playing === p.id ? '■' : '▶' }}</button></td>
                            <td class="py-1 pr-3"><Link :href="`/cast?person=${p.id}`" class="hover:text-series-1">{{ p.name }}</Link><div class="text-xs text-ink-3">{{ p.role }}</div></td>
                            <td class="py-1 pr-3">{{ label(p) }}<span v-if="shared[p.voiceKey] > 1" class="ml-2 rounded bg-warning/20 px-1 text-xs text-warning">shared</span>
                                <div class="text-xs text-ink-3">{{ p.voice }}<template v-if="p.speaker != null"> · speaker {{ p.speaker }}</template></div></td>
                            <td class="py-1 text-right text-ink-3 tabular">× {{ p.speed.toFixed(2) }}</td>
                        </tr>
                    </tbody>
                </table>
            </Card>
            <Card title="Free voices" :note="voices.length ? `${free.count} nobody has yet` : 'the Voice studio cannot be reached: no list'">
                <section v-for="(list, accent) in free.byAccent" :key="accent" class="mb-3">
                    <h3 class="mb-1 text-xs font-semibold tracking-wider text-ink-3 uppercase">{{ accent }}</h3>
                    <div class="flex flex-wrap gap-1.5">
                        <button v-for="x in list" :key="`${x.voice.id}:${x.speaker?.id ?? ''}`" class="rounded-md border border-line px-2 py-0.5 text-sm hover:border-ink-3"
                            :class="playing === `free:${x.voice.id}:${x.speaker?.id ?? ''}` ? 'border-series-1 text-series-1' : 'text-ink-2'"
                            @click="hear(`free:${x.voice.id}:${x.speaker?.id ?? ''}`, x.voice.id, x.speaker?.id ?? null)">▶ {{ x.voice.name }}<template v-if="x.speaker"> · {{ x.speaker.name }}</template></button>
                    </div>
                </section>
            </Card>
        </div>
    </AppLayout>
</template>
