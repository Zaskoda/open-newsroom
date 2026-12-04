<script setup lang="ts">
import { relative } from '@/lib/format';
import type { Trending } from '@/types/ww';

defineProps<{ trending: Trending; big?: boolean; limit?: number }>();
</script>

<template>
    <div class="grid gap-6" :class="big ? 'grid-cols-2 gap-12' : 'sm:grid-cols-2'">
        <div>
            <div class="mb-1 text-ink-3" :class="big ? 'text-lg' : 'text-xs'">Most-read on Wikipedia · {{ trending.wikipedia?.date }}</div>
            <ol class="space-y-1">
                <li v-for="(a, i) in trending.wikipedia?.articles.slice(0, limit ?? 10)" :key="a.url" class="flex gap-2" :class="big ? 'text-2xl' : 'text-sm'">
                    <span class="w-6 shrink-0 text-right text-ink-3 tabular">{{ i + 1 }}</span>
                    <a :href="a.url" target="_blank" class="min-w-0 flex-1 truncate hover:text-series-1">{{ a.title }}</a>
                    <span class="text-ink-3 tabular" :class="big ? 'text-base' : 'text-xs'">{{ (a.views / 1000).toFixed(0) }}k</span>
                </li>
            </ol>
        </div>
        <div>
            <div class="mb-1 text-ink-3" :class="big ? 'text-lg' : 'text-xs'">Hacker News front page</div>
            <ol class="space-y-1">
                <li v-for="(s, i) in trending.hackernews.slice(0, limit ?? 10)" :key="s.id" class="flex gap-2" :class="big ? 'text-2xl' : 'text-sm'">
                    <span class="w-6 shrink-0 text-right text-ink-3 tabular">{{ i + 1 }}</span>
                    <a :href="s.url" target="_blank" class="min-w-0 flex-1 truncate hover:text-series-1">{{ s.title }}</a>
                    <a :href="s.discuss" target="_blank" class="text-ink-3 tabular hover:text-ink" :class="big ? 'text-base' : 'text-xs'">{{ s.score }}▲</a>
                </li>
            </ol>
        </div>
    </div>
    <!-- around the web: one column per site -->
    <div v-if="!big && trending.web && Object.keys(trending.web).length" class="mt-6 grid gap-6 border-t border-line pt-4 md:grid-cols-3">
        <div v-for="(rows, site) in trending.web" :key="site">
            <div class="mb-1 text-xs text-ink-3">{{ site }}</div>
            <ul class="space-y-1.5">
                <li v-for="h in rows.slice(0, limit ?? 8)" :key="h.id" class="text-sm leading-snug">
                    <a :href="h.url ?? '#'" target="_blank" rel="noopener" class="hover:text-series-1">{{ h.title }}</a>
                    <span class="ml-1 text-xs text-ink-3">{{ relative(h.at) }}</span>
                </li>
            </ul>
        </div>
    </div>
</template>
