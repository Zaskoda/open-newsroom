<script setup lang="ts">
import { relative } from '@/lib/format';
import type { Headline } from '@/types/ww';

defineProps<{ items: Headline[]; showSummary?: boolean; big?: boolean }>();
</script>

<template>
    <ul class="divide-y divide-line">
        <li v-for="h in items" :key="h.id" class="py-2 first:pt-0">
            <a :href="h.url ?? '#'" target="_blank" rel="noopener" class="group block">
                <div class="text-ink group-hover:text-series-1" :class="big ? 'text-2xl' : 'text-sm'">{{ h.title }}</div>
                <div v-if="h.original" class="mt-0.5 text-ink-3 italic" :class="big ? 'text-base' : 'text-xs'" :lang="h.language">{{ h.original }}</div>
                <div v-if="showSummary && h.summary && h.summary !== h.source" class="mt-0.5 line-clamp-2 text-xs text-ink-3">{{ h.summary }}</div>
                <div class="mt-0.5 text-ink-3" :class="big ? 'text-base' : 'text-xs'">{{ h.source }} · {{ relative(h.at) }}<span v-if="h.original"> · translated by local model</span><span v-else-if="h.translating"> · translation pending</span></div>
            </a>
        </li>
    </ul>
</template>
