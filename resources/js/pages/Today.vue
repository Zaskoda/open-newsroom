<script setup lang="ts">
/**
 * Today: the front page. One clear start ("What changed?"), then the big picture and your
 * subjects; on the right, where you are and the quick checks. Every card answers a question
 * and links to the page with the detail.
 */
import { Link, usePage, usePoll } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import HazardList from '@/components/ww/HazardList.vue';
import PlaceWeather from '@/components/ww/PlaceWeather.vue';
import SituationCard from '@/components/ww/SituationCard.vue';
import SummaryCard from '@/components/ww/SummaryCard.vue';
import WarningList from '@/components/ww/WarningList.vue';
import KindBadge from '@/components/ww/KindBadge.vue';
import TimeStrip from '@/components/ww/TimeStrip.vue';
import ReporterFace from '@/components/reporter/reporter-face.vue';
import { bind, faceOf, HEAVY, moodOfText } from '@/lib/reporters';
import type { FaceHandle, Mood } from '@/lib/reporters';
import { relative, seriesTrendColor, trendColor } from '@/lib/format';
import Sparkline from '@/components/ww/Sparkline.vue';
import { markdown } from '@/lib/markdown';
import StoryStatus from '@/components/ww/StoryStatus.vue';
import WatchStrip from '@/components/ww/WatchStrip.vue';
import AroundPlace from '@/components/ww/AroundPlace.vue';
import type { Markets, Place, Quote, Pulse, ServiceTile, Situation, Sky, StoryCard, Summaries, Warning, Watches, WWEvent, Around } from '@/types/ww';

interface Highlight { id: number; title: string; url: string | null; source: string; scope: string; topics: string[]; score: number; why: string[]; at: string | null }
const machines = usePage().props.machines as { model?: string | null } | undefined;   // where things run (config newsroom.machines)
const props = defineProps<{
    situation: Situation; summaries: Summaries; daily: { content: string; updated_at: string; meta: { model?: string } | null } | null;
    here: Place | null; places: Place[]; hereWarnings: Warning[]; sky: Sky; hazards: WWEvent[]; markets: Markets; services: ServiceTile[]; pulse: Pulse;
    interests: Highlight[]; stories: StoryCard[]; take: { text: string; updated_at: string } | null; analystUp: boolean; watches: Watches; hereAround: Around | null;
}>();
usePoll(120_000);

// the daily summary: its title line and first paragraph only (the rest is on the Daily page)
const dailyTitle = computed(() => props.daily?.content.match(/^#\s*(.+)$/m)?.[1] ?? 'Today in brief');
const dailyLead = computed(() => props.daily?.content.replace(/^#.*$/m, '').trim().split(/\n\s*\n/)[0] ?? '');
// in the pack's order (config newsroom.markets), then the indexes, the peso, commodities, fear, Ethereum
const KEY = ['BTC-USD', '^GSPC', '^IXIC', '^DJI', '^MXX', 'MXN=X', 'CL=F', 'GC=F', '^VIX', 'ETH-USD'];
const SHORT: Record<string, string> = { '^GSPC': 'S&P 500', '^IXIC': 'Nasdaq', '^DJI': 'Dow Jones', '^MXX': 'Mexico IPC', 'BTC-USD': 'Bitcoin',
    'MXN=X': 'Dollar in pesos', 'CL=F': 'Oil (WTI)', 'GC=F': 'Gold', '^VIX': 'VIX (fear)', 'ETH-USD': 'Ethereum' };
const quotes = computed(() => KEY.map((s) => props.markets.quotes.find((q) => q.symbol === s)).filter((q): q is Quote => !!q));
const pct = (p: number | null) => (p === null ? '–' : `${p > 0 ? '▲ +' : p < 0 ? '▼ ' : ''}${p.toFixed(1)}%`);
const price = (q: Quote) => (q.symbol === 'MXN=X' ? `$${q.price.toFixed(2)}` : q.price >= 1000
    ? `${q.group === 'Crypto' ? '$' : ''}${Math.round(q.price).toLocaleString('en-US')}` : q.price.toFixed(2));
// the biggest move today among them (the VIX swings by nature, so it doesn't count)
const mover = computed(() => [...quotes.value].filter((q) => q.symbol !== '^VIX' && q.change_pct !== null)
    .sort((a, b) => Math.abs(b.change_pct!) - Math.abs(a.change_pct!))[0] ?? null);
const trouble = computed(() => props.services.filter((s) => s.indicator !== 'none' && s.indicator !== 'unknown'));
const odds = computed(() => [...props.pulse.markets].filter((m) => m.change_24h !== null).sort((a, b) => Math.abs(b.change_24h!) - Math.abs(a.change_24h!)).slice(0, 3));
const skySoon = computed(() => props.sky.events.filter((e) => e.kind !== 'moon').slice(0, 3));
// The `analyst` face (the main anchor unless the pack has an analyst): the mood follows the model's own take on the last hour (never neutral); she nods when you come
// near, unless the news is heavy; she emphasizes when her take changes; urgent or grave when something serious is on
const helper = faceOf('analyst');
const face = ref<FaceHandle | null>(null);
const near = ref(false);
const helperMood = computed<Mood>(() => {
    if (!props.analystUp) return 'concerned';
    if ((props.watches?.open ?? []).some((w) => w.level === 'urgent')) return 'urgent';
    if (props.hazards.some((h) => (h.severity ?? 0) >= 3)) return 'grave';
    return moodOfText(props.take?.text, near.value ? 'warm' : 'level');
});
watch(near, (n) => { if (n && !HEAVY.includes(helperMood.value)) face.value?.play('nod'); });
watch(() => props.take?.text, (t, old) => { if (old && t !== old) face.value?.play('emphasize'); });
watch(() => props.situation.latest?.id, (id, old) => { if (old && id !== old) face.value?.play('glance'); });
const holidays = computed(() => [...props.sky.holidays_today.map((h) => ({ ...h, when: 'Today' })), ...props.sky.holidays_tomorrow.map((h) => ({ ...h, when: 'Tomorrow' }))]);
</script>

<template>
    <AppLayout title="Today">
        <TimeStrip :here="here" :places="places" class="mb-4" />
        <WatchStrip :watches="watches" />
        <section v-if="hereAround && here" class="mb-4" aria-label="Around you now">
            <AroundPlace :around="hereAround" :name="here.name" compact />
        </section>
        <div class="grid gap-4 xl:grid-cols-[2fr_1fr]">
            <!-- ===== main column ===== -->
            <div class="grid content-start gap-4">
                <div class="flex items-center gap-4 rounded-xl border border-line bg-[radial-gradient(ellipse_at_left,rgba(60,40,120,0.35),transparent_60%)] px-4 py-2"
                    @mouseenter="near = true" @mouseleave="near = false">
                    <div class="h-[92px] w-[92px] shrink-0 overflow-hidden rounded-full border border-white/10 bg-[radial-gradient(circle,#24304a_0%,#121826_75%)]">
                        <ReporterFace ref="face" v-bind="bind(helper.look)" :mood="helperMood" :size="92" framing="bust" :label="helper.member?.name ?? 'the newsroom'" />
                    </div>
                    <div class="min-w-0">
                        <div class="text-xs font-semibold tracking-widest text-ink-3 uppercase">{{ helper.member?.name ?? 'the newsroom' }} · {{ helper.member?.role ?? 'Analyst' }}</div>
                        <p class="text-[16px] leading-snug">{{ !analystUp ? (machines?.model ? `I can’t reach my mind on ${machines.model} right now.` : 'I can’t reach my mind right now.') + ' The data keeps coming in; I’ll catch up when it’s back.' : take?.text ?? 'Nothing to report yet.' }}</p>
                        <div v-if="take" class="mt-0.5 text-xs text-ink-3">her take on the last hour · {{ relative(take.updated_at) }} · <Link href="/ask" class="text-series-1">ask her something →</Link></div>
                    </div>
                </div>
                <Card title="What changed in the last hour?" note="the analyst checks every 30 minutes" href="/reports">
                    <SituationCard :situation="situation" big />
                </Card>

                <Card title="What are the top stories?" note="grouped from every outlet's coverage" href="/stories">
                    <p v-if="!stories.length" class="text-sm text-ink-3">No stories yet.</p>
                    <ul class="grid gap-x-6 gap-y-3 md:grid-cols-2">
                        <li v-for="s in [...stories].sort((a, b) => (a.status === 'breaking' ? 0 : a.update ? 1 : 2) - (b.status === 'breaking' ? 0 : b.update ? 1 : 2))" :key="s.id">
                            <Link :href="`/stories/${s.id}`" class="group block">
                                <div class="flex items-center gap-2 text-xs text-ink-3"><StoryStatus :status="s.status" :update="s.update" /><span>{{ s.sources }} outlets</span>
                                    <span v-if="s.last">· {{ relative(s.last) }}</span></div>
                                <div class="text-[16px] leading-snug font-medium group-hover:text-series-1">{{ s.title }}</div>
                                <div v-if="s.lead" class="mt-0.5 line-clamp-2 text-sm text-ink-2">{{ s.lead }}</div>
                            </Link>
                        </li>
                    </ul>
                </Card>

                <Card v-if="daily" title="What's today's story?" note="the daily summary" href="/daily">
                    <h3 class="mb-2 text-xl font-semibold">{{ dailyTitle }}</h3>
                    <div class="prose-ww text-[15px]" v-html="markdown(dailyLead)" />
                    <p class="mt-2 text-xs text-ink-3">Updated {{ relative(daily.updated_at) }} · <Link href="/daily" class="text-series-1">read the whole summary →</Link></p>
                </Card>

                <Card title="What's the big picture right now?" note="hourly world brief" href="/stories">
                    <SummaryCard :summary="summaries.world_brief" />
                </Card>

                <Card title="Anything new in your subjects?" note="highlights from your interests" href="/interests">
                    <ul v-if="interests.length" class="space-y-2">
                        <li v-for="h in interests" :key="h.id" class="text-[15px]">
                            <KindBadge kind="interest" class="mr-2" />
                            <a :href="h.url ?? '#'" target="_blank" class="hover:text-series-1">{{ h.title }}</a>
                            <div class="ml-1 text-xs text-ink-3">{{ h.source }}<span v-if="h.at"> · {{ relative(h.at) }}</span><span v-if="h.why.length"> · {{ h.why.join(' · ') }}</span></div>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-ink-3">Nothing stands out in the last two days.</p>
                </Card>
            </div>

            <!-- ===== side column: where you are, quick checks ===== -->
            <div class="grid content-start gap-4">
                <Card :title="here ? `How is it in ${here.name}?` : 'Where are you?'" :href="here ? `/locations/${here.id}` : '/here'">
                    <PlaceWeather v-if="here" :place="here" />
                    <div v-if="hereWarnings.length" class="mt-3"><WarningList :items="hereWarnings" /></div>
                    <div v-for="h in holidays" :key="h.when + h.title" class="mt-2 text-sm">🎉 <b>{{ h.when }}:</b> {{ h.title }} <span class="text-ink-3">({{ h.detail }})</span></div>
                    <ul v-if="skySoon.length" class="mt-3 space-y-1 text-sm text-ink-2">
                        <li v-for="e in skySoon" :key="e.at + e.title">{{ e.kind === 'eclipse' ? '🌘' : e.kind === 'season' ? '☀️' : e.kind === 'meteor' ? '☄️' : '🎉' }}
                            {{ e.title }} <span class="text-ink-3">· {{ new Date(`${e.date}T12:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric' }) }}</span></li>
                    </ul>
                    <Link href="/here" class="mt-3 inline-block text-xs text-series-1">📍 Somewhere else?</Link>
                </Card>

                <Card title="Is anything dangerous happening?" note="significant hazards, 24 h" href="/hazards">
                    <HazardList v-if="hazards.length" :items="hazards" />
                    <p v-else class="text-sm text-ink-3">🟢 Nothing significant.</p>
                </Card>

                <Card title="How are the markets?" note="day change · line = last month" href="/markets">
                    <p v-if="mover" class="mb-2 text-sm">Biggest move: <b>{{ SHORT[mover.symbol] ?? mover.name }}</b>
                        <span class="tabular" :style="{ color: trendColor(mover.change_pct) }">{{ pct(mover.change_pct) }}</span></p>
                    <div class="grid grid-cols-2 gap-2">
                        <div v-for="q in quotes" :key="q.symbol" class="rounded-lg border border-line px-2 py-1.5">
                            <div class="flex items-baseline justify-between gap-1">
                                <span class="truncate text-xs text-ink-3">{{ SHORT[q.symbol] ?? q.name }}</span>
                                <span class="text-xs tabular" :style="{ color: trendColor(q.symbol === '^VIX' && q.change_pct !== null ? -q.change_pct : q.change_pct) }">{{ pct(q.change_pct) }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-1">
                                <span class="font-semibold tabular">{{ price(q) }}</span>
                                <Sparkline :values="q.spark" :width="64" :height="20" :color="seriesTrendColor(q.spark)" />
                            </div>
                            <div v-if="q.month_pct !== null" class="text-xs text-ink-3 tabular">month {{ q.month_pct > 0 ? '+' : '' }}{{ q.month_pct.toFixed(1) }}%</div>
                        </div>
                    </div>
                    <p v-if="markets.fear_greed" class="mt-2 text-xs text-ink-3">Crypto fear &amp; greed:
                        <b class="text-ink-2">{{ markets.fear_greed.value }} · {{ markets.fear_greed.label }}</b></p>
                </Card>

                <Card title="Is the internet working?" href="/cyber">
                    <p v-if="!trouble.length" class="text-sm text-ink-3">🟢 All {{ services.length }} watched services are working normally.</p>
                    <ul v-else class="space-y-1 text-sm">
                        <li v-for="s in trouble" :key="s.name"><span class="text-warning">●</span> <b>{{ s.name }}</b> <span class="text-ink-3">{{ s.description ?? s.indicator }}</span></li>
                    </ul>
                </Card>

                <Card title="What are people betting on?" note="odds are beliefs, not facts" href="/pulse">
                    <ul class="space-y-1.5 text-sm">
                        <li v-for="m in odds" :key="m.provider + m.id" class="flex items-baseline gap-2">
                            <KindBadge kind="odds" />
                            <span class="min-w-0 flex-1">{{ m.question }}</span>
                            <span class="tabular">{{ Math.round(m.prob) }}%</span>
                            <span class="text-xs tabular" :style="{ color: trendColor(m.change_24h) }">{{ m.change_24h! > 0 ? '+' : '' }}{{ Math.round(m.change_24h!) }}</span>
                        </li>
                    </ul>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
