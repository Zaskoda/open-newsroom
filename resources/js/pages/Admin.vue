<script setup lang="ts">
/**
 * Admin panel: what's running now, what's coming up (with countdown bars), system on/off,
 * manual triggers, and the daily digests. No login (home network).
 */
import { router, usePage, usePoll } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useNewsroom } from '@/composables/useNewsroom';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import { useNow } from '@/composables/useNow';
import { relative } from '@/lib/format';
import { markdown } from '@/lib/markdown';

interface Digest { content: string; meta: Record<string, any> | null; updated: string }
interface Lane { label: string; step: string | null; progress: number | null; started: string; updated: string }
interface Route { provider: 'local' | 'anthropic'; model: string; effort: string | null; label: string }
interface AnalystStatus {
    providers: Record<'local' | 'anthropic', { label: string; available: boolean; models: { id: string; label: string }[] }>;
    routing: Record<string, Route>;
    calls: { id: number; task: string; provider: string; model: string; ok: boolean; error: string | null; note: string | null;
        tokens_in: number | null; tokens_out: number | null; seconds: number | null; cost_usd: number | null; created_at: string }[];
    spend: { month_usd: number; today_usd: number };
}
interface Upcoming { key: string; label: string; type: 'job' | 'feed'; next: string; prev: string; paused_when_off: boolean }
const props = defineProps<{ bulletin: { items: Record<string, string>; on: string[]; url: string | null } | null;
    systemOn: boolean; changedAt: string | null; model: string | null; lastPoll: string | null; lastCheck: string | null;
    queue: { id: number; queue: string; name: string; running: boolean; since: string }[];
    activity: { poll: Lane | null; llm: Lane | null; recent: { lane: string; label: string; summary: string | null; finished: string; seconds: number }[] };
    upcoming: Upcoming[];
    sources: Record<string, number>;
    digests: { date: string; notes: Digest | null; public: Digest | null }[];
    topics: string[];
    topicsReport: { merged: [string, string][]; skipped: string[] } | null;
    gears: { gear: number; since: string | null; pinned: number | null; behind: number; careful: string; fast: string; always_careful: string[];
        history: { at: string; from: number; to: number; behind: number }[]; names: Record<number, string>; up: Record<number, number>; down: Record<number, number> };
    analyst: AnalystStatus | null;
    narration: { settings: { enabled: boolean; quiet_from: string; quiet_to: string; volume: number; voices: string[] };
        lines: Record<string, { text: string; url: string | null; seconds: number | null; voice: string | null; at: string }>; slides: Record<string, string>;
        voices: { id: string; accent: string; name: string; quality: string; speakers: { id: number; name: string }[] }[] };
}>();
usePoll(3_000, { only: ['systemOn', 'queue', 'activity', 'model', 'lastPoll', 'lastCheck'] });
usePoll(20_000, { only: ['upcoming', 'sources'] });
usePoll(30_000, { only: ['digests'] });
const now = useNow(1000);
const { home: homeNames } = useNewsroom();
const machines = usePage().props.machines as { model?: string | null } | undefined;   // where things run (config newsroom.machines)

const busy = ref<string | null>(null);
const flash = ref('');
function post(url: string, data: Record<string, string | number | boolean | string[]> = {}, msg = '') {
    busy.value = url;
    router.post(url, data, { preserveScroll: true, onFinish: () => { busy.value = null; flash.value = msg; setTimeout(() => (flash.value = ''), 6000); } });
}
const showNotes = ref<string | null>(null);

// topics of interest: edited as plain text (comma or one per line)
const topicsText = ref(props.topics.join(', '));
const topicsSaved = ref(false);
function saveTopics() {
    router.post('/admin/topics', { topics: topicsText.value }, { preserveScroll: true, onSuccess: () => {
        topicsText.value = props.topics.join(', ');
        topicsSaved.value = true;
        setTimeout(() => (topicsSaved.value = false), 4000);
    } });
}
// --- analyst: which model does which task ---------------------------------------------
const routes = ref<Record<string, Route>>(JSON.parse(JSON.stringify(props.analyst?.routing ?? {})));
const routesSaved = ref(false);
function setProvider(task: string, provider: 'local' | 'anthropic') {
    const r = routes.value[task];
    r.provider = provider;
    r.model = props.analyst?.providers[provider].models[0]?.id ?? '';
    if (provider === 'anthropic' && !r.effort) r.effort = 'medium';
}
function saveRoutes() {
    const routing = Object.fromEntries(Object.entries(routes.value).map(([t, r]) => [t, { provider: r.provider, model: r.model, effort: r.effort }]));
    router.post('/admin/routing', { routing }, { preserveScroll: true, only: ['analyst'], onSuccess: () => {
        routesSaved.value = true;
        setTimeout(() => (routesSaved.value = false), 4000);
    } });
}
const refreshAnalyst = () => router.reload({ only: ['analyst', 'model'] });
const usd = (n: number | null) => (n === null ? '' : n > 0 && n < 0.01 ? '<$0.01' : `$${n.toFixed(2)}`);

// --- kiosk narration ---------------------------------------------------------------------
const nar = ref({ ...props.narration.settings, voices: [...(props.narration.settings.voices ?? [])] });
// is it quiet hours right now at home? (same rule as the kiosk)
const quietNow = computed(() => {
    const hm = new Intl.DateTimeFormat('en-GB', { timeZone: homeNames.value.tz, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(now.value);
    const { quiet_from: f, quiet_to: t } = nar.value;
    return f <= t ? hm >= f && hm < t : hm >= f || hm < t;
});
const quietSpan = computed(() => {
    const [fh, fm] = nar.value.quiet_from.split(':').map(Number), [th, tm] = nar.value.quiet_to.split(':').map(Number);
    let mins = (th * 60 + tm) - (fh * 60 + fm);
    if (mins <= 0) mins += 1440;
    return `${nar.value.quiet_from}–${nar.value.quiet_to}, ${Math.round(mins / 60)} h a day`;
});
const voiceGroups = computed(() => {
    const g: Record<string, typeof props.narration.voices> = {};
    for (const v of props.narration.voices) (g[v.accent] ??= []).push(v);
    return g;
});
function toggleVoice(id: string) {
    const i = nar.value.voices.indexOf(id);
    if (i >= 0) { if (nar.value.voices.length > 1) nar.value.voices.splice(i, 1); } else nar.value.voices.push(id);
}
const voiceLabel = (id: string | null) => (id ? id.replace(/^en_(US|GB)-/, (_m, c) => (c === 'GB' ? '🇬🇧 ' : '🇺🇸 ')).replace(/_/g, ' ') : '');
const narSaved = ref(false);
function saveNarration() {
    router.post('/admin/narration', { ...nar.value }, { preserveScroll: true, only: ['narration'], onSuccess: () => {
        narSaved.value = true;
        setTimeout(() => (narSaved.value = false), 4000);
    } });
}
let sample: HTMLAudioElement | null = null;
function playLine(url: string | null) {
    if (!url) return;
    sample?.pause();
    sample = new Audio(url);
    sample.volume = nar.value.volume;
    sample.play();
}

const NAMES: Record<string, string> = { DailyNotes: 'Daily digest', SituationReport: 'Situation check', TranslateHeadlines: 'Translation', GenerateSummary: 'Brief', ProduceBroadcast: 'Broadcast', FactCards: 'Fact cards', WriteStories: 'Story writing', BuildStories: 'Story grouping' };

// --- countdowns ----------------------------------------------------------------------
const secs = (iso: string) => Math.max(0, Math.round((Date.parse(iso) - now.value.getTime()) / 1000));
function countdown(iso: string): string {
    const s = secs(iso);
    if (s >= 172800) return `${Math.floor(s / 86400)} days`;
    if (s >= 3600) return `${Math.floor(s / 3600)} h ${Math.floor((s % 3600) / 60)} min`;
    if (s >= 60) return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
    return s > 0 ? `${s} s` : 'now';
}
/** How far along the wait is: 0 = just ran, 1 = about to run. */
function fill(u: Upcoming): number {
    const a = Date.parse(u.prev), b = Date.parse(u.next);
    return Math.min(1, Math.max(0, (now.value.getTime() - a) / Math.max(1, b - a)));
}
const elapsed = (iso: string) => {
    const s = Math.max(0, Math.round((now.value.getTime() - Date.parse(iso)) / 1000));
    return s >= 60 ? `${Math.floor(s / 60)} min ${s % 60} s` : `${s} s`;
};
const clockAt = (iso: string) => new Date(iso).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: homeNames.value.tz });
const jobs = computed(() => props.upcoming.filter((u) => u.type === 'job'));
const feeds = computed(() => props.upcoming.filter((u) => u.type === 'feed'));
const waiting = computed(() => props.queue.filter((j) => !j.running));
function toggleBulletin(key: string) {
    if (!props.bulletin) return;
    const on = props.bulletin.on.includes(key) ? props.bulletin.on.filter((k) => k !== key) : [...props.bulletin.on, key];
    router.post('/admin/bulletin', { on }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout title="Admin">
        <div class="grid gap-4 lg:grid-cols-3">
            <!-- ================= NOW RUNNING ================= -->
            <Card title="Now running" note="live · updates every few seconds" class="lg:col-span-3">
                <div class="grid gap-4 md:grid-cols-2">
                    <div v-for="lane in [{ key: 'poll', title: '📡 Feeds', data: activity.poll }, { key: 'llm', title: '🧠 AI (analyst)', data: activity.llm }]"
                        :key="lane.key" class="rounded-lg border p-3" :class="lane.data ? 'border-series-1' : 'border-line'">
                        <div class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-full" :class="lane.data ? 'animate-pulse' : ''"
                                :style="{ background: lane.data ? 'var(--color-series-1)' : 'var(--color-ink-3)' }" />
                            <span class="font-medium">{{ lane.title }}</span>
                            <span class="ml-auto text-xs text-ink-3">{{ lane.data ? 'running for ' + elapsed(lane.data.started) : 'idle' }}</span>
                        </div>
                        <template v-if="lane.data">
                            <div class="mt-2 text-lg">{{ lane.data.label }}</div>
                            <div class="text-sm text-ink-2">{{ lane.data.step ?? '…' }}</div>
                            <div v-if="lane.data.progress !== null" class="mt-2 h-2 overflow-hidden rounded bg-line">
                                <div class="h-full bg-series-1 transition-[width] duration-700" :style="{ width: `${Math.round(lane.data.progress * 100)}%` }" />
                            </div>
                        </template>
                        <div v-else class="mt-2 text-sm text-ink-3">
                            <template v-if="activity.recent.find((r) => r.lane === lane.key)">
                                Last: {{ activity.recent.find((r) => r.lane === lane.key)!.label }}
                                · {{ relative(activity.recent.find((r) => r.lane === lane.key)!.finished, now.getTime()) }}
                            </template>
                            <template v-else>Nothing yet.</template>
                        </div>
                        <div v-if="lane.key === 'llm' && waiting.length" class="mt-2 border-t border-line pt-2 text-xs text-ink-3">
                            Waiting in line: {{ waiting.map((j) => NAMES[j.name] ?? j.name).join(' → ') }}
                        </div>
                    </div>
                </div>
            </Card>

            <!-- ================= COMING UP ================= -->
            <Card title="Coming up" :note="systemOn ? `bars fill as each one gets closer · times in ${homeNames.local}` : 'PAUSED: the system is off'" class="lg:col-span-2">
                <div class="grid gap-6 md:grid-cols-2" :class="{ 'opacity-50': !systemOn }">
                    <div v-for="col in [{ title: 'Scheduled jobs', rows: jobs }, { title: 'Next feed polls', rows: feeds }]" :key="col.title">
                        <div class="mb-2 text-xs tracking-wider text-ink-3 uppercase">{{ col.title }}</div>
                        <ul class="space-y-2">
                            <li v-for="u in col.rows" :key="u.key">
                                <div class="flex items-baseline gap-2 text-sm">
                                    <span class="min-w-0 flex-1 truncate" :title="u.label">{{ u.label }}</span>
                                    <span class="tabular text-ink-3 text-xs">{{ clockAt(u.next) }}</span>
                                    <span class="w-20 text-right tabular" :class="secs(u.next) < 60 ? 'text-series-1 font-semibold' : 'text-ink-2'">
                                        {{ !systemOn && u.paused_when_off ? 'paused' : countdown(u.next) }}</span>
                                </div>
                                <div class="mt-1 h-1.5 overflow-hidden rounded bg-line">
                                    <div class="h-full rounded transition-[width] duration-1000 ease-linear"
                                        :style="{ width: `${Math.round(fill(u) * 100)}%`, background: secs(u.next) < 60 ? 'var(--color-series-1)' : 'var(--color-ink-3)' }" />
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>
            </Card>

            <!-- ================= SYSTEM ================= -->
            <Card title="System">
                <div class="flex items-center gap-3">
                    <span class="h-4 w-4 rounded-full" :style="{ background: systemOn ? 'var(--color-good)' : 'var(--color-critical)' }" />
                    <span class="text-2xl font-semibold">{{ systemOn ? 'ON' : 'OFF' }}</span>
                    <span class="text-xs text-ink-3">{{ changedAt ? 'since ' + relative(changedAt, now.getTime()) : '' }}</span>
                </div>
                <p class="mt-2 text-sm text-ink-2">
                    {{ systemOn ? 'Crawling feeds and running scheduled AI work.' : 'Not crawling and no scheduled AI work. Pages still show the existing data; the buttons below still work.' }}
                </p>
                <button class="mt-3 w-full rounded-lg px-4 py-2.5 font-semibold text-black disabled:opacity-50"
                    :style="{ background: systemOn ? 'var(--color-critical)' : 'var(--color-good)' }" :disabled="busy !== null"
                    @click="post('/admin/system', { on: !systemOn }, systemOn ? 'System turned off.' : 'System turned on.')">
                    {{ systemOn ? 'Turn off (stop all syncing)' : 'Turn on (resume syncing)' }}
                </button>
                <dl class="mt-4 grid grid-cols-2 gap-y-1 text-sm">
                    <dt class="text-ink-3">Last feed poll</dt><dd>{{ lastPoll ? relative(lastPoll.replace(' ', 'T') + 'Z', now.getTime()) : '–' }}</dd>
                    <dt class="text-ink-3">Last situation check</dt><dd>{{ lastCheck ? relative(lastCheck, now.getTime()) : '–' }}</dd>
                    <dt class="text-ink-3">Model loaded</dt><dd>{{ model ?? 'server unreachable' }}</dd>
                    <dt class="text-ink-3">Sources</dt><dd>
                        <span v-for="(n, h) in sources" :key="h" class="mr-2">{{ n }} {{ h }}</span>
                        <a href="/status" class="text-series-1">details</a></dd>
                    <dt class="text-ink-3">Advisory pieces</dt><dd><a href="/review" class="text-series-1">review modes and advice</a></dd>
                </dl>
            </Card>

            <!-- ================= GEARS ================= -->
            <Card title="Analyst gears" note="the careful model normally; faster models when work piles up">
                <div class="flex items-baseline gap-3">
                    <span class="text-3xl font-semibold">{{ gears.pinned ?? gears.gear }} · {{ gears.names[gears.pinned ?? gears.gear] }}</span>
                    <span class="text-sm" :class="gears.behind > 30 ? 'text-warning' : 'text-ink-3'">{{ gears.behind }} min behind</span>
                    <span v-if="gears.pinned" class="text-xs text-warning">pinned</span>
                </div>
                <p class="mt-1 text-xs text-ink-3">1 Careful: {{ gears.careful }} for everything · 2 Split: quick jobs on {{ gears.fast }}, long ones on {{ gears.careful }} ·
                    3 Fast: {{ gears.fast }} for everything · 4 Shed: fast, and fact cards, story rewrites and claims are skipped.
                    Up at {{ Object.values(gears.up).join(' / ') }} min behind, down below {{ Object.values(gears.down).join(' / ') }}.</p>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                    <span class="text-ink-3">Gear:</span>
                    <button v-for="g in [0, 1, 2, 3, 4]" :key="g" class="rounded-lg border px-2.5 py-0.5" :disabled="busy !== null"
                        :class="(gears.pinned ?? 0) === g ? 'border-series-1 bg-series-1/10' : 'border-line text-ink-2 hover:border-ink-3'"
                        @click="post('/admin/gears', { pinned: g }, g ? `Pinned to gear ${g}.` : 'Gears are automatic again.')">{{ g ? `${g} ${gears.names[g]}` : 'Automatic' }}</button>
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                    <span class="text-ink-3">Fast model:</span>
                    <button v-for="m in ['gemma', 'qwen4b']" :key="m" class="rounded-lg border px-2.5 py-0.5" :disabled="busy !== null"
                        :class="gears.fast === m ? 'border-series-1 bg-series-1/10' : 'border-line text-ink-2 hover:border-ink-3'"
                        @click="post('/admin/gears', { pinned: gears.pinned ?? 0, fast: m }, `Fast model: ${m}.`)">{{ m }}{{ m === 'gemma' ? ' (unreliable with JSON)' : '' }}</button>
                </div>
                <p v-if="gears.always_careful.length" class="mt-1 text-xs text-ink-3">Always on {{ gears.careful }}: {{ gears.always_careful.join(', ') }} (the bake-off showed the 10-minute triage loses judgment on smaller models).</p>
                <ul v-if="gears.history.length" class="mt-2 space-y-0.5 text-xs text-ink-3">
                    <li v-for="h in gears.history.slice(0, 5)" :key="h.at">{{ relative(h.at) }}: gear {{ h.from }} → {{ h.to }} ({{ h.behind }} min behind)</li>
                </ul>
            </Card>

            <!-- ================= RUN NOW ================= -->
            <Card title="Run now">
                <div class="grid gap-2">
                    <button class="rounded-lg border border-line px-4 py-2.5 text-left hover:border-ink-3 disabled:opacity-50" :disabled="busy !== null"
                        @click="post('/admin/daily', {}, 'Daily digest queued: about 25 minutes. Watch it under Now running.')">
                        <div class="font-medium">📝 Update today's daily summary</div>
                        <div class="text-xs text-ink-3">The analyst re-reads the last 24 h of headlines → reference notes → public summary. Replaces today's entry; the morning run (5:00 {{ homeNames.local }} time, ready by about 5:25) writes the next one. ~25 min.</div>
                    </button>
                    <button class="rounded-lg border border-line px-4 py-2.5 text-left hover:border-ink-3 disabled:opacity-50" :disabled="busy !== null"
                        @click="post('/admin/broadcast', {}, 'Broadcast edition queued: about 10 minutes. It plays on the Broadcast kiosk when ready.')">
                        <div class="font-medium">📺 Produce a Broadcast edition now</div>
                        <div class="text-xs text-ink-3">The analyst writes the top stories (one at a time), the cast records them, and the Broadcast kiosk plays it. Scheduled for 06:30, 13:00 and 19:30. ~10 min.</div>
                    </button>
                    <button class="rounded-lg border border-line px-4 py-2.5 text-left hover:border-ink-3 disabled:opacity-50" :disabled="busy !== null"
                        @click="post('/admin/check', {}, 'Situation check queued.')">
                        <div class="font-medium">🔎 Run a situation check</div>
                        <div class="text-xs text-ink-3">What's new since the last check → report box + situation log. ~1 min.</div>
                    </button>
                    <button class="rounded-lg border border-line px-4 py-2.5 text-left hover:border-ink-3 disabled:opacity-50" :disabled="busy !== null"
                        @click="post('/admin/poll', {}, 'Polling all sources in the background (about a minute).')">
                        <div class="font-medium">🔄 Poll all sources now</div>
                        <div class="text-xs text-ink-3">Ignore the schedule and fetch every feed once. ~1 min.</div>
                    </button>
                </div>
                <p v-if="flash" class="mt-3 rounded bg-series-1/15 px-3 py-2 text-sm">{{ flash }}</p>
            </Card>

            <!-- ================= RECENTLY FINISHED ================= -->
            <Card title="Recently finished">
                <ul v-if="activity.recent.length" class="space-y-1.5 text-sm">
                    <li v-for="(r, i) in activity.recent.slice(0, 10)" :key="i" class="flex gap-2">
                        <span class="shrink-0">{{ r.lane === 'poll' ? '📡' : '🧠' }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate">{{ r.label }} <span class="text-xs text-ink-3">· {{ r.seconds }} s</span></div>
                            <div v-if="r.summary" class="truncate text-xs text-ink-3" :title="r.summary">{{ r.summary }}</div>
                        </div>
                        <span class="shrink-0 text-xs text-ink-3">{{ relative(r.finished, now.getTime()) }}</span>
                    </li>
                </ul>
                <p v-else class="text-sm text-ink-3">Nothing has finished since tracking started.</p>
            </Card>

            <!-- ================= ANALYST ================= -->
            <Card title="Analyst: which model does which job" class="lg:col-span-3"
                :note="analyst ? `analyst${machines?.model ? ` on ${machines.model}` : ''} · Claude spend today ${usd(analyst.spend.today_usd)}, this month ${usd(analyst.spend.month_usd)}` : ''">
                <p v-if="!analyst" class="text-sm text-critical">The analyst{{ machines?.model ? ` on ${machines.model}` : '' }} is unreachable: AI work will fail until it is back.</p>
                <div v-else class="grid gap-6 xl:grid-cols-2">
                    <div>
                        <table class="w-full text-sm">
                            <thead class="text-left text-xs text-ink-3"><tr><th class="pb-1 font-normal">Job</th><th class="font-normal">Provider</th><th class="font-normal">Model</th><th class="font-normal">Effort</th></tr></thead>
                            <tbody>
                                <tr v-for="(r, task) in routes" :key="task" class="border-t border-line">
                                    <td class="py-1.5 pr-2"><div>{{ r.label }}</div><div class="text-xs text-ink-3">{{ task }}</div></td>
                                    <td><select :value="r.provider" class="rounded border border-line bg-surface px-1.5 py-0.5 text-xs"
                                        @change="setProvider(String(task), ($event.target as HTMLSelectElement).value as 'local' | 'anthropic')">
                                        <option value="local">Local</option>
                                        <option value="anthropic" :disabled="!analyst.providers.anthropic.available">Claude{{ analyst.providers.anthropic.available ? '' : ' (no key)' }}</option>
                                    </select></td>
                                    <td><select v-model="r.model" class="rounded border border-line bg-surface px-1.5 py-0.5 text-xs">
                                        <option v-for="m in analyst.providers[r.provider].models" :key="m.id" :value="m.id">{{ m.label }}</option>
                                    </select></td>
                                    <td><select v-if="r.provider === 'anthropic'" v-model="r.effort" class="rounded border border-line bg-surface px-1.5 py-0.5 text-xs">
                                        <option>low</option><option>medium</option><option>high</option></select>
                                        <span v-else class="text-xs text-ink-3">–</span></td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="mt-3 flex items-center gap-3">
                            <button class="rounded-lg bg-series-1 px-4 py-1.5 text-sm font-semibold text-black" @click="saveRoutes">Save</button>
                            <span v-if="routesSaved" class="text-xs text-good">✓ saved: takes effect on the next job</span>
                        </div>
                        <p class="mt-3 text-xs text-ink-3">
                            Local models run one at a time (switching costs a model load). Claude needs an API key in the analyst's
                            settings; it is billed per use, and if it fails the job falls back to the local model.
                        </p>
                    </div>
                    <div>
                        <div class="mb-1 flex items-center text-xs text-ink-3">Recent calls<button class="ml-auto text-series-1" @click="refreshAnalyst">refresh</button></div>
                        <ul class="max-h-80 space-y-1 overflow-y-auto pr-1 text-xs">
                            <li v-for="c in analyst.calls" :key="c.id" class="flex gap-2 border-t border-line pt-1">
                                <span :class="c.ok ? 'text-good' : 'text-critical'">{{ c.ok ? '✓' : '✗' }}</span>
                                <span class="w-32 shrink-0 truncate">{{ c.task }}</span>
                                <span class="w-28 shrink-0 truncate text-ink-2">{{ c.model }}</span>
                                <span class="w-12 shrink-0 text-right tabular">{{ c.seconds }}s</span>
                                <span class="w-20 shrink-0 text-right tabular text-ink-3">{{ c.tokens_in ?? '–' }}→{{ c.tokens_out ?? '–' }}</span>
                                <span class="w-12 shrink-0 text-right tabular">{{ usd(c.cost_usd) }}</span>
                                <span class="min-w-0 flex-1 truncate text-ink-3" :title="c.error ?? c.note ?? ''">{{ c.error ?? c.note ?? '' }} · {{ relative(c.created_at) }}</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </Card>

            <!-- ================= KIOSK NARRATION ================= -->
            <Card id="narration" title="Kiosk narration" class="scroll-mt-28 lg:col-span-3"
                note="a spoken line per slide · written by the analyst, voiced by Piper · played by whichever browser shows the kiosk">
                <div class="grid gap-6 xl:grid-cols-[1fr_2fr]">
                    <div class="space-y-3 text-sm">
                        <label class="flex items-center gap-2"><input v-model="nar.enabled" type="checkbox" class="size-4" /> Narration on</label>
                        <div class="flex flex-wrap items-center gap-2">Quiet from
                            <input v-model="nar.quiet_from" type="text" pattern="[0-2][0-9]:[0-5][0-9]" placeholder="22:00" class="w-20 rounded border border-line bg-surface px-1.5 py-0.5 tabular" /> to
                            <input v-model="nar.quiet_to" type="text" pattern="[0-2][0-9]:[0-5][0-9]" placeholder="07:00" class="w-20 rounded border border-line bg-surface px-1.5 py-0.5 tabular" />
                            <span class="text-xs text-ink-3">24-hour, home time</span></div>
                        <div class="text-sm" :class="quietNow ? 'text-warning' : 'text-good'">{{ quietNow ? `🔇 Quiet right now (${quietSpan})` : `🔊 Narration plays now (quiet ${quietSpan})` }}</div>
                        <label class="flex items-center gap-2">Volume
                            <input v-model.number="nar.volume" type="range" min="0" max="1" step="0.05" class="flex-1" />
                            <span class="w-10 text-right tabular">{{ Math.round(nar.volume * 100) }}%</span></label>
                        <div class="flex flex-wrap items-center gap-2">
                            <button class="rounded-lg bg-series-1 px-4 py-1.5 font-semibold text-black" @click="saveNarration">Save</button>
                            <button class="rounded-lg border border-line px-3 py-1.5 hover:border-ink-3 disabled:opacity-50" :disabled="busy !== null"
                                @click="post('/admin/narration/run', {}, 'Rewriting all narration lines: about a minute.')">Rewrite all lines now</button>
                            <button class="rounded-lg border border-line px-3 py-1.5 hover:border-ink-3 disabled:opacity-50" :disabled="busy !== null"
                                @click="post('/admin/narration/unmute', {}, 'Every kiosk will unmute within 2 minutes.')">🔊 Unmute every kiosk</button>
                            <a href="/cast" class="rounded-lg border border-line px-3 py-1.5 hover:border-ink-3">🎙️ Broadcast cast →</a>
                            <span v-if="narSaved" class="text-xs text-good">✓ saved</span>
                        </div>
                        <div>
                            <div class="mb-1 text-xs text-ink-3">Voices: {{ nar.voices.length === 1 ? 'one voice for every line' : `${nar.voices.length} voices take turns, a new one for each line` }}
                                · ▶ to hear a sample · save, then "Rewrite all lines now" to hear them on the kiosk</div>
                            <p v-if="!narration.voices.length" class="text-xs text-critical">The voice studio (port 5100) is unreachable.</p>
                            <div v-for="(vs, accent) in voiceGroups" :key="accent" class="mb-2">
                                <div class="text-xs tracking-wider text-ink-3 uppercase">{{ accent }}</div>
                                <div class="flex flex-wrap gap-1">
                                    <span v-for="v in vs" :key="v.id" class="inline-flex items-center rounded-full border text-xs"
                                        :class="nar.voices.includes(v.id) ? 'border-series-1 bg-series-1/15' : 'border-line'">
                                        <button class="py-0.5 pr-1 pl-2" :title="v.id" @click="toggleVoice(v.id)">{{ nar.voices.includes(v.id) ? '✓ ' : '' }}{{ v.name }}
                                            <span class="text-ink-3">{{ v.quality }}</span></button>
                                        <button class="py-0.5 pr-2 pl-1 text-series-1" title="hear a sample" @click="playLine(`/admin/narration/preview?voice=${v.id}`)">▶</button>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <p class="text-xs text-ink-3">New lines are written at :08, :28 and :48 for slides whose information changed.
                            Add <code>?audio=0</code> to a kiosk URL to keep that screen silent.</p>
                    </div>
                    <ul class="space-y-1.5 text-sm">
                        <li v-for="(title, key) in narration.slides" :key="key" class="flex items-start gap-2 border-t border-line pt-1.5">
                            <button class="shrink-0 text-series-1 disabled:opacity-30" :disabled="!narration.lines[key]?.url" title="play" @click="playLine(narration.lines[key]?.url ?? null)">▶</button>
                            <span class="w-36 shrink-0 text-ink-3">{{ title }}</span>
                            <span class="min-w-0 flex-1">{{ narration.lines[key]?.text ?? '–' }}</span>
                            <span v-if="narration.lines[key]" class="shrink-0 text-xs text-ink-3">{{ voiceLabel(narration.lines[key].voice) }} · {{ narration.lines[key].seconds }}s · {{ relative(narration.lines[key].at) }}</span>
                        </li>
                    </ul>
                </div>
            </Card>

            <!-- ================= TOPICS OF INTEREST ================= -->
            <Card v-if="bulletin" title="Archon: the hourly update" :note="`Archon (optional companion) says this aloud on the hour${bulletin.url ? ` · ${bulletin.url}` : ''}`" class="lg:col-span-3">
                <div class="flex flex-wrap gap-2">
                    <button v-for="(label, key) in bulletin.items" :key="key" class="rounded-full border px-3 py-1 text-sm"
                        :class="bulletin.on.includes(String(key)) ? 'border-series-1 bg-series-1/15 text-ink' : 'border-line text-ink-3'"
                        @click="toggleBulletin(String(key))">{{ bulletin.on.includes(String(key)) ? '✓ ' : '' }}{{ label }}</button>
                </div>
                <p class="mt-2 text-xs text-ink-3">Nothing ticked: no hourly update. Said in this order; Bitcoin first among money.</p>
            </Card>

            <Card title="Topics of interest" note="The analyst gives these extra weight in checks, signals and the daily notes" class="lg:col-span-3">
                <div class="grid gap-4 md:grid-cols-[2fr_1fr]">
                    <div>
                        <textarea v-model="topicsText" rows="3" class="w-full rounded-lg border border-line bg-surface p-2 text-sm"
                            placeholder="e.g. hurricane, solar storm, AI" />
                        <div class="mt-2 flex items-center gap-3">
                            <button class="rounded-lg bg-series-1 px-4 py-1.5 text-sm font-semibold text-black" @click="saveTopics">Save topics</button>
                            <span class="text-xs text-ink-3">Comma-separated or one per line · case and accents don't matter · whole words · saved alphabetically, duplicates merged</span>
                            <span v-if="topicsSaved" class="text-xs text-good">✓ saved</span>
                        </div>
                        <p v-if="topicsSaved && topicsReport?.merged.length" class="mt-1 text-xs text-warning">
                            Merged duplicates: <span v-for="([d, k], i) in topicsReport.merged" :key="i">“{{ d }}” → {{ k }}{{ i < topicsReport.merged.length - 1 ? ', ' : '' }}</span></p>
                        <p v-if="topicsSaved && topicsReport?.skipped.length" class="mt-1 text-xs text-warning">
                            Not saved (over 60 characters, or past the 60-topic limit): {{ topicsReport.skipped.join(', ') }}</p>
                    </div>
                    <div class="flex flex-wrap content-start gap-1.5">
                        <span v-for="t in topics" :key="t" class="rounded-full border border-warning/50 bg-warning/10 px-2.5 py-0.5 text-sm">★ {{ t }}</span>
                    </div>
                </div>
            </Card>

            <!-- ================= DAILY DIGESTS ================= -->
            <Card title="Daily digests" note="public summary · the analyst's private reference notes (its memory)" class="lg:col-span-3">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-ink-3"><tr><th class="py-1 font-normal">Day</th><th class="font-normal">Reference notes</th><th class="font-normal">Public summary</th><th></th></tr></thead>
                    <tbody>
                        <template v-for="d in digests" :key="d.date">
                            <tr class="border-t border-line">
                                <td class="py-1.5 tabular">{{ d.date }}</td>
                                <td class="text-ink-2">{{ d.notes ? `${d.notes.meta?.headlines ?? '?'} headlines → ${d.notes.meta?.storylines ?? '?'} storylines · ${d.notes.meta?.seconds ?? '?'}s · ${relative(d.notes.updated, now.getTime())}` : '–' }}</td>
                                <td class="text-ink-2">{{ d.public ? `${d.public.meta?.days_used ?? '?'} days used · ${d.public.meta?.seconds ?? '?'}s · ${relative(d.public.updated, now.getTime())}` : '–' }}</td>
                                <td class="text-right"><button v-if="d.notes" class="text-xs text-series-1 hover:underline" @click="showNotes = showNotes === d.date ? null : d.date">{{ showNotes === d.date ? 'hide' : 'read' }} notes</button></td>
                            </tr>
                            <tr v-if="showNotes === d.date && d.notes"><td colspan="4" class="pb-4">
                                <article class="prose-ww max-w-4xl rounded-lg border border-line bg-surface p-4 text-sm" v-html="markdown(d.notes.content)" />
                            </td></tr>
                        </template>
                    </tbody>
                </table>
                <p v-if="!digests.length" class="text-sm text-ink-3">None yet. Use "Update today's daily summary" or wait for the morning run.</p>
                <p class="mt-2 text-xs text-ink-3">Public summaries are on the <a href="/daily" class="text-series-1">Daily</a> page.</p>
            </Card>
        </div>
    </AppLayout>
</template>
