<script setup lang="ts">
/** Search results: stories, places, headlines from the last 30 days, and tracked claims. */
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import KindBadge from '@/components/ww/KindBadge.vue';
import { relative } from '@/lib/format';
import { LAYER_LABEL } from '@/lib/places';
import StoryStatus from '@/components/ww/StoryStatus.vue';
import type { Claim, StoryCard } from '@/types/ww';

defineProps<{ results: { q: string;
    places: { id: number; name: string; region: string | null; country: string | null; layer: 'here' | 'regular' | 'favorite' | 'noticed' }[];
    headlines: { id: number; title: string; url: string | null; source: string; category: string | null; at: string | null }[];
    claims: Claim[]; stories: StoryCard[];
    found?: { kind: 'article' | 'fact'; ref: number; title: string; snippet: string; at: string | null; story_id: number | null }[] } }>();
</script>

<template>
    <AppLayout :title="`Search: ${results.q}`">
        <h1 class="mb-4 text-xl">Results for <b>“{{ results.q }}”</b></h1>
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="grid content-start gap-4">
                <Card title="Stories" note="last 14 days">
                    <ul v-if="results.stories.length" class="space-y-2">
                        <li v-for="s in results.stories" :key="s.id"><Link :href="`/stories/${s.id}`" class="font-medium hover:text-series-1">{{ s.title }}</Link>
                            <div class="text-xs text-ink-3"><StoryStatus :status="s.status" :update="s.update" /> · {{ s.sources }} outlets</div></li>
                    </ul>
                    <p v-else class="text-sm text-ink-3">No stories.</p>
                </Card>
                <Card v-if="results.found?.length" title="In articles and facts" note="most relevant first; word forms match">
                    <ul class="space-y-2 text-sm">
                        <li v-for="f in results.found" :key="f.kind + f.ref"><KindBadge :kind="f.kind" class="mr-1" />
                            <component :is="f.story_id ? Link : 'span'" :href="`/stories/${f.story_id}`" class="hover:text-series-1"><b v-if="f.title">{{ f.title }}: </b>{{ f.snippet }}</component></li>
                    </ul>
                </Card>
                <Card title="Places">
                    <ul v-if="results.places.length" class="space-y-1.5">
                        <li v-for="p in results.places" :key="p.id"><Link :href="`/locations/${p.id}`" class="hover:text-series-1">{{ p.name }}</Link>
                            <span class="text-xs text-ink-3"> · {{ [p.region, p.country].filter(Boolean).join(', ') }} · {{ LAYER_LABEL[p.layer] }}</span></li>
                    </ul>
                    <p v-else class="text-sm text-ink-3">No places.</p>
                </Card>
                <Card title="Claims" note="unverified">
                    <ul v-if="results.claims.length" class="space-y-2 text-sm">
                        <li v-for="c in results.claims" :key="c.id"><KindBadge kind="claim" class="mr-1" /> {{ c.text }}
                            <div class="text-xs text-ink-3">first seen {{ c.first_seen.slice(0, 10) }} · {{ c.news }} news / {{ c.social }} social</div></li>
                    </ul>
                    <p v-else class="text-sm text-ink-3">No claims.</p>
                </Card>
            </div>
            <Card title="Headlines" :note="`last 30 days · ${results.headlines.length}`" class="lg:col-span-2">
                <ul v-if="results.headlines.length" class="space-y-2">
                    <li v-for="h in results.headlines" :key="h.id" class="text-sm">
                        <KindBadge :kind="h.category ?? 'news'" class="mr-2" />
                        <a :href="h.url ?? '#'" target="_blank" class="hover:text-series-1">{{ h.title }}</a>
                        <span class="text-xs text-ink-3"> · {{ h.source }}<span v-if="h.at"> · {{ relative(h.at) }}</span></span>
                    </li>
                </ul>
                <p v-else class="text-sm text-ink-3">Nothing in the last 30 days.</p>
            </Card>
        </div>
    </AppLayout>
</template>
