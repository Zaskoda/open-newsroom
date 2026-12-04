<script setup lang="ts">
/** One tile per service; status = colour + word (never colour alone). Problems sort first. */
import type { ServiceTile } from '@/types/ww';

withDefaults(defineProps<{ services: ServiceTile[]; compact?: boolean }>(), { compact: false });
const ROLE: Record<string, string> = { none: 'good', maintenance: 'good', minor: 'warning', major: 'serious', critical: 'critical', unknown: 'ink-3' };
const WORD: Record<string, string> = { none: 'OK', maintenance: 'maintenance', minor: 'degraded', major: 'outage', critical: 'major outage', unknown: 'unknown' };
</script>

<template>
    <div v-if="compact" class="flex flex-wrap gap-1.5">
        <span v-for="s in services" :key="s.name" class="inline-flex items-center gap-1 rounded border border-line px-1.5 py-0.5 text-xs"
            :title="s.description ?? ''">
            <span class="h-2 w-2 rounded-full" :style="{ background: `var(--color-${ROLE[s.indicator]})` }" />{{ s.name }}
            <span v-if="s.indicator !== 'none'" class="text-ink-3">{{ WORD[s.indicator] }}</span>
        </span>
    </div>
    <div v-else class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
        <div v-for="s in services" :key="s.name" class="rounded-lg border p-2.5"
            :class="s.indicator === 'none' ? 'border-line' : 'border-ink-3'">
            <div class="flex items-center gap-2">
                <span class="h-2.5 w-2.5 rounded-full" :style="{ background: `var(--color-${ROLE[s.indicator]})` }" />
                <span class="font-medium">{{ s.name }}</span>
                <span class="ml-auto text-xs text-ink-3">{{ WORD[s.indicator] }}</span>
            </div>
            <ul v-if="s.incidents.length" class="mt-1.5 space-y-1">
                <li v-for="i in s.incidents.slice(0, 4)" :key="i.title" class="text-xs leading-snug text-ink-2">
                    <a :href="i.url ?? '#'" target="_blank" class="hover:text-series-1">{{ i.title }}</a>
                    <span v-if="i.status" class="text-ink-3"> · {{ i.status }}</span>
                </li>
                <li v-if="s.incidents.length > 4" class="text-xs text-ink-3">+{{ s.incidents.length - 4 }} more</li>
            </ul>
        </div>
    </div>
</template>
