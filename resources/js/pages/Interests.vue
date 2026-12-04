<script setup lang="ts">
/**
 * Your interests, by subject. Highlights first: items scored by how much they are likely to
 * matter — a specialized source that posts rarely, a story picked up by several sources, or
 * one of your topics of interest. General sources (searches, Fark, Nostr trending) rise only
 * as part of a trend. Not part of the world-news checks.
 */
import { usePoll } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import { relative } from '@/lib/format';

interface Item { id: number; title: string; url: string | null; source: string; scope: 'specialized' | 'search' | 'general'; topics: string[];
    score: number; why: string[]; at: string | null }
interface Topic { key: string; label: string; sources: string[]; items: Item[] }
const props = defineProps<{ streams: { highlights: Item[]; groups: { key: string; label: string; topics: Topic[] }[] } }>();
usePoll(300_000);
const open = ref<Record<string, boolean>>({});
const SCOPE: Record<Item['scope'], string> = { specialized: 'specialized', search: 'search', general: 'general' };
const label = (k: string) => props.streams.groups.flatMap((g) => g.topics).find((t) => t.key === k)?.label ?? k;
</script>

<template>
    <AppLayout title="Interests">
        <p class="mb-3 text-sm text-ink-3">Your subjects, kept apart from world news. Items are ranked by how likely they are to matter:
            a <b class="text-ink-2">specialized</b> source posting (especially one that posts rarely), a story <b class="text-ink-2">picked up by several sources</b>,
            or one of your <span class="text-warning">★</span> topics. General sources only rise as part of a trend.</p>

        <Card title="Highlights" note="last 7 days · highest scores across all your subjects" class="mb-4">
            <ul v-if="streams.highlights.length" class="grid gap-x-8 gap-y-2 lg:grid-cols-2">
                <li v-for="h in streams.highlights" :key="h.id" class="text-sm">
                    <span class="mr-2 inline-block w-8 rounded bg-series-1/15 text-center text-xs tabular text-series-1" title="importance score">{{ Math.round(h.score) }}</span>
                    <a :href="h.url ?? '#'" target="_blank" class="hover:text-series-1">{{ h.title }}</a>
                    <div class="ml-10 text-xs text-ink-3">{{ h.topics.map(label).join(' · ') }} · {{ h.source }}<span v-if="h.at"> · {{ relative(h.at) }}</span>
                        <span v-if="h.why.length" class="text-ink-2"> · {{ h.why.join(' · ') }}</span></div>
                </li>
            </ul>
            <p v-else class="text-sm text-ink-3">Nothing stands out yet.</p>
        </Card>

        <div v-for="g in streams.groups" :key="g.key" class="mb-5">
            <h2 class="mb-2 text-xs tracking-wider text-ink-3 uppercase">{{ g.label }}</h2>
            <div class="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                <Card v-for="t in g.topics" :key="t.key" :title="t.label">
                    <ul v-if="t.items.length" class="space-y-2">
                        <li v-for="h in (open[t.key] ? t.items : t.items.slice(0, 5))" :key="h.id" class="text-sm">
                            <a :href="h.url ?? '#'" target="_blank" class="hover:text-series-1">{{ h.title }}</a>
                            <div class="text-xs text-ink-3">{{ h.source }} <span class="rounded border border-line px-1">{{ SCOPE[h.scope] }}</span>
                                <span v-if="h.at"> · {{ relative(h.at) }}</span><span v-if="h.why.length"> · {{ h.why.join(' · ') }}</span></div>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-ink-3">Nothing this week.</p>
                    <button v-if="t.items.length > 5" class="mt-2 text-xs text-series-1" @click="open[t.key] = !open[t.key]">{{ open[t.key] ? 'less' : `${t.items.length - 5} more` }}</button>
                    <p class="mt-2 text-xs text-ink-3">{{ t.sources.join(' · ') }}</p>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
