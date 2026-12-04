<script setup lang="ts">
import SeverityBadge from './SeverityBadge.vue';
import { relative } from '@/lib/format';
import type { WWEvent } from '@/types/ww';

defineProps<{ items: WWEvent[]; big?: boolean }>();
const kindLabel = (e: WWEvent) => e.kind === 'earthquake' ? 'Quake' : e.kind === 'storm' ? 'Storm' : e.type_name ?? 'Alert';
</script>

<template>
    <ul v-if="items.length" class="divide-y divide-line">
        <li v-for="e in items" :key="e.id" class="flex items-start gap-3 py-2 first:pt-0">
            <SeverityBadge :level="e.severity" />
            <a :href="e.url ?? '#'" target="_blank" rel="noopener" class="group min-w-0 flex-1">
                <div class="text-ink group-hover:text-series-1" :class="big ? 'text-2xl' : 'text-sm'">{{ e.title }}</div>
                <div class="text-ink-3" :class="big ? 'text-base' : 'text-xs'">{{ kindLabel(e) }} · {{ relative(e.at) }}</div>
            </a>
        </li>
    </ul>
    <div v-else class="text-sm text-ink-3">Nothing significant right now.</div>
</template>
