<script setup lang="ts">
/**
 * Monitor: watch the analyst work. What it is reading (the whole prompt), what it is writing (streamed,
 * as it comes), how far along the model server is, what is waiting in line, and the last answers.
 * The `analyst` face mirrors it: curious while the model reads, speaking while it writes (in the mood of what it writes),
 * concerned if the analyst can't be reached or a call failed.
 */
import { usePage, usePoll } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import ReporterFace from '@/components/reporter/reporter-face.vue';
import { useNow } from '@/composables/useNow';
import { relative } from '@/lib/format';
import { bind, faceOf, moodOfText } from '@/lib/reporters';
import type { FaceHandle, Mood } from '@/lib/reporters';

interface Live { state: 'reading' | 'writing' | 'done' | 'failed'; task: string | null; model: string; started: string; finished?: string; seconds?: number;
    system: string; user: string; chars_in: number; output: string; tokens_out: number; error?: string }
interface Progress { processing: boolean; prompt_tokens: number | null; prompt_done: number | null; written: number | null; remaining: number | null }
const machines = usePage().props.machines as { model?: string | null } | undefined;   // where things run (config newsroom.machines)
const props = defineProps<{
    live: { live: Live | null; progress: Progress | null; recent: { id: number; task: string; model: string; seconds: number; created_at: string; output: string }[] } | null;
    queue: { queue: string; job: string; waiting: number; running: boolean }[];
}>();
usePoll(1500, { only: ['live', 'queue'] });
const now = useNow(1000);
const l = computed(() => props.live?.live ?? null);
const p = computed(() => props.live?.progress ?? null);
const busy = computed(() => l.value && (l.value.state === 'reading' || l.value.state === 'writing'));
const state = computed(() => (!props.live ? 'offline' : !busy.value ? (l.value?.state === 'failed' ? 'annoyed' : 'idle') : l.value!.state === 'writing' ? 'talking' : 'thinking'));
const helper = faceOf('analyst');
const face = ref<FaceHandle | null>(null);
const helperMood = computed<Mood>(() => (state.value === 'offline' || state.value === 'annoyed' ? 'concerned'
    : state.value === 'thinking' ? 'curious' : moodOfText(l.value?.output, state.value === 'talking' ? 'level' : 'warm')));
watch(() => l.value?.state, (s, old) => { if (old && old !== s && s === 'done') face.value?.play('nod'); });

const TASKS: Record<string, string> = { 'situation.triage': '10-minute check: picking what matters', 'situation.write': '10-minute check: writing it up',
    translate: 'Translating local headlines', narration: 'Kiosk narration lines', 'facts.card': 'Reading an article (fact card)', 'stories.write': 'Writing a story',
    'claims.track': 'Tracking claims', 'daily.storylines': 'Daily digest: storylines', 'daily.notes': 'Daily digest: notes', 'daily.summary': 'Daily digest: summary',
    'summary.world_brief': 'World brief', 'summary.locations_brief': 'Weather brief', 'summary.space_brief': 'Ham radio brief', ask: 'Answering a question', 'broadcast.write': 'Writing the Broadcast' };
const label = (t: string | null | undefined) => (t ? TASKS[t] ?? t : '—');
const elapsed = computed(() => (l.value ? Math.max(0, Math.round((now.value.getTime() - Date.parse(l.value.started)) / 1000)) : 0));
const pct = (a: number | null | undefined, b: number | null | undefined) => (a != null && b ? Math.min(100, Math.round((a / b) * 100)) : 0);
const out = ref<HTMLElement | null>(null);
watch(() => l.value?.output, () => nextTick(() => out.value && (out.value.scrollTop = out.value.scrollHeight)));
const mins = (s: number) => (s >= 60 ? `${Math.floor(s / 60)} min` : `${s} s`);
</script>

<template>
    <AppLayout title="Monitor">
        <div class="mb-4 flex items-center gap-5 rounded-xl border border-line bg-[radial-gradient(ellipse_at_left,rgba(60,40,120,0.35),transparent_60%)] p-4">
            <div class="h-[130px] w-[130px] shrink-0 overflow-hidden rounded-full border border-white/10 bg-[radial-gradient(circle,#24304a_0%,#121826_75%)]">
                <ReporterFace ref="face" v-bind="bind(helper.look)" :mood="helperMood" :speaking="state === 'talking'" :size="130" framing="bust" :label="helper.member?.name ?? 'the newsroom'" />
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-xs font-semibold tracking-widest text-ink-3 uppercase">{{ !live ? 'Analyst unreachable' : busy ? 'Working now' : 'Last finished' }}</div>
                <div class="text-2xl font-semibold">{{ !live ? `${machines?.model ?? 'The analyst'} is not answering` : label(l?.task) }}</div>
                <div v-if="l" class="text-sm text-ink-2">{{ l.model }} ·
                    <template v-if="busy">{{ l.state === 'reading' ? 'reading the prompt' : 'writing' }} for {{ mins(elapsed) }}</template>
                    <template v-else>{{ l.state === 'failed' ? 'failed' : 'took ' + l.seconds + ' s' }} · {{ relative(l.finished ?? l.started) }}</template>
                    · {{ Math.round(l.chars_in / 4).toLocaleString() }} tokens in · {{ l.tokens_out }} out</div>
                <div v-if="busy && p" class="mt-2 grid max-w-xl grid-cols-[5rem_1fr_4rem] items-center gap-x-3 gap-y-1 text-xs text-ink-3">
                    <span>Reading</span><div class="h-2 overflow-hidden rounded bg-line"><div class="h-full bg-series-1 transition-all" :style="{ width: pct(p.prompt_done, p.prompt_tokens) + '%' }" /></div>
                    <span class="tabular">{{ p.prompt_done }}/{{ p.prompt_tokens }}</span>
                    <span>Writing</span><div class="h-2 overflow-hidden rounded bg-line"><div class="h-full bg-good transition-all" :style="{ width: pct(p.written, (p.written ?? 0) + (p.remaining ?? 0)) + '%' }" /></div>
                    <span class="tabular">{{ p.written ?? 0 }} of ≤{{ (p.written ?? 0) + (p.remaining ?? 0) }}</span>
                </div>
            </div>
            <div class="w-72 shrink-0 self-start">
                <div class="mb-1 text-xs font-semibold tracking-widest text-ink-3 uppercase">In line ({{ queue.filter((q) => !q.running).length }})</div>
                <ul class="max-h-36 space-y-0.5 overflow-auto text-sm">
                    <li v-for="(q, i) in queue" :key="i" class="flex justify-between gap-2" :class="q.running ? 'text-series-1' : 'text-ink-2'">
                        <span class="truncate">{{ q.running ? '▶ ' : '' }}{{ q.job }} <span class="text-xs text-ink-3">{{ q.queue }}</span></span><span class="text-xs tabular text-ink-3">{{ mins(q.waiting) }}</span></li>
                </ul>
            </div>
        </div>

        <div v-if="l" class="grid gap-4 xl:grid-cols-2">
            <Card title="What she's reading" :note="`the whole prompt · ${l.chars_in.toLocaleString()} characters`">
                <div class="mb-2 rounded bg-surface p-2 text-xs whitespace-pre-wrap text-ink-3">{{ l.system }}</div>
                <pre class="max-h-[55vh] overflow-auto rounded bg-surface p-2 text-xs whitespace-pre-wrap text-ink-2">{{ l.user }}</pre>
            </Card>
            <Card title="What she's writing" :note="busy ? 'live, as it comes' : 'her last answer'">
                <pre ref="out" class="max-h-[62vh] min-h-40 overflow-auto rounded bg-surface p-3 text-sm whitespace-pre-wrap">{{ l.output }}<span v-if="busy" class="animate-pulse text-series-1">▍</span></pre>
                <p v-if="l.error" class="mt-2 text-sm text-critical">{{ l.error }}</p>
            </Card>
        </div>

        <Card v-if="live?.recent?.length" title="Recent answers" class="mt-4">
            <ul class="divide-y divide-line/60 text-sm">
                <li v-for="r in live.recent" :key="r.id" class="grid grid-cols-[14rem_6rem_1fr] gap-3 py-1.5">
                    <span class="truncate">{{ label(r.task) }}</span><span class="text-xs text-ink-3 tabular">{{ r.model }} · {{ r.seconds }}s</span>
                    <span class="truncate text-ink-3">{{ r.output }}</span>
                </li>
            </ul>
        </Card>
    </AppLayout>
</template>
