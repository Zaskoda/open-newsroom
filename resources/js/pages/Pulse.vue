<script setup lang="ts">
/**
 * Pulse: what people BET ON, SEARCH FOR and TALK ABOUT. This is attention data, kept apart
 * from the news: odds are beliefs, searches are curiosity, trends are chatter. ★ = matches one
 * of your topics of interest (set on the admin page).
 */
import { Link, usePoll } from '@inertiajs/vue3';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import { relative, trendColor } from '@/lib/format';
import type { Pulse } from '@/types/ww';

defineProps<{ pulse: Pulse }>();
usePoll(300_000);
const money = (n: number) => (n >= 1e6 ? `$${(n / 1e6).toFixed(1)}M` : n >= 1e3 ? `$${Math.round(n / 1e3)}k` : `$${n}`);
const change = (c: number | null) => (c === null ? '' : `${c > 0 ? '▲ +' : c < 0 ? '▼ ' : ''}${c.toFixed(0)} pts`);
const COUNTRY: Record<string, string> = { WORLD: 'worldwide', US: 'United States', MX: 'Mexico', BR: 'Brazil', CA: 'Canada', GB: 'United Kingdom', DE: 'Germany',
    FR: 'France', IN: 'India', JP: 'Japan', ID: 'Indonesia', AU: 'Australia', NG: 'Nigeria', ZA: 'South Africa' };
</script>

<template>
    <AppLayout title="Pulse">
        <p class="mb-3 text-sm text-ink-3">
            What people <b class="text-ink-2">bet on</b>, <b class="text-ink-2">look up</b> and <b class="text-ink-2">talk about</b>.
            Attention, not news: odds are beliefs, searches are curiosity.
            <span class="text-warning">★</span> = one of your topics
            (<Link href="/admin" class="text-series-1 hover:underline">edit</Link>: {{ pulse.topics.join(', ') }}).
        </p>
        <div class="grid gap-4 xl:grid-cols-3">
            <Card title="Prediction markets" note="Polymarket (real money) · Manifold (play money) · biggest moves first" class="xl:col-span-2">
                <ul class="divide-y divide-line">
                    <li v-for="m in pulse.markets" :key="m.provider + m.id" class="py-2">
                        <div class="flex items-baseline gap-3">
                            <a :href="m.url ?? '#'" target="_blank" class="min-w-0 flex-1 text-sm hover:text-series-1">
                                <span v-if="m.topics.length" class="mr-1 text-warning" :title="m.topics.join(', ')">★</span>{{ m.question }}
                            </a>
                            <span class="w-14 text-right text-lg font-semibold tabular">{{ Math.round(m.prob) }}%</span>
                            <span class="w-20 text-right text-xs tabular" :style="{ color: trendColor(m.change_24h) }">{{ change(m.change_24h) }}</span>
                        </div>
                        <div class="mt-1 flex items-center gap-3">
                            <div class="h-1.5 flex-1 overflow-hidden rounded bg-line">
                                <div class="h-full rounded bg-series-1" :style="{ width: `${m.prob}%` }" />
                            </div>
                            <span class="w-44 text-right text-xs text-ink-3">{{ m.provider }} · {{ m.provider === 'polymarket' ? money(m.vol24_usd) + ' traded 24 h' : (m.vol24_mana ?? 0) + ' mana 24 h' }}</span>
                        </div>
                    </li>
                </ul>
            </Card>

            <div class="grid content-start gap-4">
                <Card title="Wikipedia spikes" :note="pulse.wikipedia ? `read far more than usual on ${pulse.wikipedia.date}` : ''">
                    <ul v-if="pulse.wikipedia?.spikes.length" class="space-y-1.5">
                        <li v-for="a in pulse.wikipedia.spikes" :key="a.title" class="flex items-baseline gap-2">
                            <span class="w-20 shrink-0 text-right font-semibold tabular text-series-1">{{ a.ratio >= 100 ? Math.round(a.ratio) : a.ratio }}×</span>
                            <a :href="a.url" target="_blank" class="min-w-0 flex-1 truncate text-sm hover:text-series-1">
                                <span v-if="a.topics.length" class="mr-1 text-warning">★</span>{{ a.title }}</a>
                            <span class="text-xs text-ink-3 tabular">{{ Math.round(a.views / 1000) }}k</span>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-ink-3">No unusual spikes.</p>
                </Card>

                <Card v-for="(rows, geo) in pulse.searches" :key="geo" :title="`Rising searches · ${COUNTRY[geo] ?? geo}`"
                    :note="geo === 'WORLD' ? 'Rising in several of 13 countries at once · Google Trends · sports filtered out' : 'Google Trends · sports filtered out'">
                    <ul class="space-y-1.5">
                        <li v-for="t in rows.slice(0, 8)" :key="t.query" class="text-sm">
                            <span v-if="t.topics.length" class="mr-1 text-warning">★</span><span class="font-medium">{{ t.query }}</span>
                            <span class="ml-1 text-xs text-ink-3">· {{ relative(t.started) }}</span>
                            <span v-if="t.countries" class="ml-1 text-xs text-series-1">· {{ t.countries.length }} countries: {{ t.countries.join(' ') }}</span>
                            <a v-if="t.news[0]" :href="t.news[0].url" target="_blank" class="block truncate text-xs text-ink-3 hover:text-series-1">{{ t.news[0].title }}</a>
                        </li>
                    </ul>
                </Card>
            </div>

            <Card v-if="pulse.bluesky" title="Bluesky, live" class="xl:col-span-3"
                :note="`${pulse.bluesky.posts_last_hour.toLocaleString()} English/Spanish posts in the last hour · counted by distinct people · ${pulse.bluesky.baseline_hours < 24 ? `still learning what's normal (${pulse.bluesky.baseline_hours} h of history)` : 'compared with the usual hour'}`">
                <div class="grid gap-6 lg:grid-cols-3">
                    <div>
                        <div class="mb-1 text-xs text-ink-3">Rising hashtags</div>
                        <div class="flex flex-wrap gap-1.5">
                            <a v-for="t in (pulse.bluesky.hashtags_rising.length ? pulse.bluesky.hashtags_rising : pulse.bluesky.hashtags)" :key="t.key"
                                :href="`https://bsky.app/hashtag/${encodeURIComponent(t.key)}`" target="_blank" class="rounded border border-line px-2 py-0.5 text-sm hover:border-ink-3">
                                #{{ t.key }} <span class="text-xs text-ink-3">{{ t.authors_1h }}{{ t.ratio ? ` · ${t.ratio}×` : '' }}</span></a>
                        </div>
                    </div>
                    <div>
                        <div class="mb-1 text-xs text-ink-3">Most-shared links (people per hour)</div>
                        <ul class="space-y-1.5">
                            <li v-for="l in (pulse.bluesky.links_rising.length ? pulse.bluesky.links_rising : pulse.bluesky.links)" :key="l.key" class="text-sm">
                                <a :href="l.key" target="_blank" class="hover:text-series-1">{{ l.title }}</a>
                                <span class="text-xs text-ink-3"> · {{ l.domain }} · {{ l.authors_1h }}{{ l.ratio ? ` · ${l.ratio}× usual` : '' }}</span>
                            </li>
                            <li v-if="!pulse.bluesky.links.length" class="text-sm text-ink-3">Gathering…</li>
                        </ul>
                    </div>
                    <div>
                        <div class="mb-1 text-xs text-ink-3">Posts about your topics <span v-for="(n, t) in pulse.bluesky.topic_counts" :key="t">· {{ t }} {{ n }}</span></div>
                        <ul class="max-h-72 space-y-2 overflow-y-auto pr-1">
                            <li v-for="p in pulse.bluesky.topic_posts" :key="p.url" class="text-xs">
                                <a :href="p.url" target="_blank" class="text-ink-2 hover:text-series-1">{{ p.text }}</a>
                                <div class="text-xs text-ink-3"><span class="text-warning">★ {{ p.topics.join(', ') }}</span> · {{ relative(p.at) }}</div>
                            </li>
                            <li v-if="!pulse.bluesky.topic_posts.length" class="text-sm text-ink-3">None in the last while.</li>
                        </ul>
                    </div>
                </div>
            </Card>

            <Card v-if="pulse.mastodon" title="Trending on Mastodon" :note="pulse.mastodon.instance" class="xl:col-span-3">
                <div class="grid gap-6 md:grid-cols-2">
                    <div class="flex flex-wrap gap-1.5">
                        <a v-for="t in pulse.mastodon.tags" :key="t.tag" :href="t.url" target="_blank"
                            class="rounded border border-line px-2 py-0.5 text-sm hover:border-ink-3">#{{ t.tag }} <span class="text-xs text-ink-3">{{ t.accounts }}</span></a>
                    </div>
                    <ul class="space-y-1.5">
                        <li v-for="l in pulse.mastodon.links.slice(0, 6)" :key="l.url" class="truncate text-sm">
                            <a :href="l.url" target="_blank" class="hover:text-series-1">{{ l.title }}</a> <span class="text-xs text-ink-3">· {{ l.source }}</span>
                        </li>
                    </ul>
                </div>
            </Card>
        </div>
    </AppLayout>
</template>
