<script setup lang="ts">
/**
 * Claims the analyst is tracking (its memory): consequential assertions that circulate in
 * the news and on social media. Each has a history of every time it came up; a claim that comes
 * back after 7+ days of silence is marked RESURFACED. Claims are not verified here.
 */
import { usePoll } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import { relative } from '@/lib/format';
import type { Claim } from '@/types/ww';

const props = defineProps<{ claims: Claim[] }>();
usePoll(300_000);
const filter = ref<'all' | 'resurfaced' | 'social'>('all');
const open = ref<number | null>(null);
const recentResurface = (c: Claim) => !!c.last_resurfaced && Date.now() - Date.parse(c.last_resurfaced) < 3 * 86_400_000;
const shown = computed(() => props.claims.filter((c) =>
    filter.value === 'all' || (filter.value === 'resurfaced' ? c.resurfaced_count > 0 : c.social > 0)));
const day = (iso: string) => new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
</script>

<template>
    <AppLayout title="Claims">
        <p class="mb-3 text-sm text-ink-3">
            Assertions circulating in the <b class="text-ink-2">news</b> and on <b class="text-ink-2">social media</b>, as tracked by the analyst.
            <b class="text-warning">Not verified</b>: this is what is being said, not what is true. A claim is
            <b class="text-ink-2">resurfaced</b> when it comes back after a week or more of silence. Checked hourly.
        </p>
        <Card title="Tracked claims" :note="`${shown.length} shown · most recently seen first`">
            <template #actions>
                <select v-model="filter" class="ml-auto rounded border border-line bg-surface px-2 py-0.5 text-xs">
                    <option value="all">all</option><option value="resurfaced">resurfaced</option><option value="social">on social media</option>
                </select>
            </template>
            <p v-if="!claims.length" class="text-sm text-ink-3">No claims yet: the first hourly run will start the register.</p>
            <ul class="divide-y divide-line">
                <li v-for="c in shown" :key="c.id" class="py-2.5">
                    <button class="flex w-full items-start gap-3 text-left" @click="open = open === c.id ? null : c.id">
                        <span class="mt-0.5 text-ink-3">{{ open === c.id ? '▾' : '▸' }}</span>
                        <span class="min-w-0 flex-1">
                            <span v-if="recentResurface(c)" class="mr-2 rounded bg-warning/20 px-1.5 text-xs font-semibold text-warning">↺ RESURFACED</span>
                            {{ c.text }}
                            <span class="mt-0.5 block text-xs text-ink-3">
                                first seen {{ day(c.first_seen) }} · last {{ relative(c.last_seen) }} ·
                                📰 {{ c.news }} news · 💬 {{ c.social }} social<span v-if="c.resurfaced_count"> · resurfaced {{ c.resurfaced_count }}×</span>
                            </span>
                        </span>
                    </button>
                    <ol v-if="open === c.id" class="mt-2 ml-7 space-y-1 border-l border-line pl-3 text-xs">
                        <li v-for="(m, i) in c.mentions" :key="i" class="flex gap-2">
                            <span class="w-14 shrink-0 text-ink-3 tabular">{{ day(m.at) }}</span>
                            <span class="w-5 shrink-0" :title="m.kind">{{ m.kind === 'social' ? '💬' : '📰' }}</span>
                            <span class="min-w-0 flex-1">
                                <span v-if="m.resurfaced" class="mr-1 text-warning">↺ back after {{ m.silent_days }} days</span>
                                <a :href="m.url ?? '#'" target="_blank" class="hover:text-series-1">{{ m.title }}</a>
                                <span class="text-ink-3"> · {{ m.source }}</span>
                            </span>
                        </li>
                    </ol>
                </li>
            </ul>
        </Card>
    </AppLayout>
</template>
