<script setup lang="ts">
/** One card shape for every watch: what, where, how sure, why it matters to you, since when. */
import { Link } from '@inertiajs/vue3';
import { relative } from '@/lib/format';
import { CONFIDENCE_LABEL, LEVEL_LABEL, WATCH_KIND_ICON } from '@/lib/layers';
import type { WatchItem } from '@/types/ww';

defineProps<{ w: WatchItem; compact?: boolean }>();
</script>

<template>
    <div class="rounded-xl border px-3 py-2" :class="w.level === 'urgent' ? 'border-critical/70 bg-critical/10' : w.level === 'heads_up' ? 'border-warning/50 bg-warning/5' : 'border-line'">
        <div class="flex items-baseline gap-2">
            <span class="shrink-0" aria-hidden="true">{{ WATCH_KIND_ICON[w.kind] ?? '⚠' }}</span>
            <span class="shrink-0 text-xs font-semibold uppercase" :class="w.level === 'urgent' ? 'text-critical' : w.level === 'heads_up' ? 'text-warning' : 'text-ink-3'">{{ LEVEL_LABEL[w.level] }}</span>
            <component :is="w.url ? 'a' : 'span'" :href="w.url ?? undefined" target="_blank" rel="noreferrer" class="min-w-0 flex-1 font-medium" :class="w.url ? 'hover:text-series-1' : ''">{{ w.title }}</component>
            <span class="shrink-0 text-xs text-ink-3 tabular">{{ w.ended ? 'ended ' + relative(w.ended) : 'since ' + relative(w.since) }}</span>
        </div>
        <template v-if="!compact">
            <p v-if="w.detail" class="mt-1 line-clamp-2 text-sm text-ink-2">{{ w.detail }}</p>
            <p class="mt-1 text-xs text-ink-3">
                <span :class="w.official ? 'text-good' : ''">{{ CONFIDENCE_LABEL[w.confidence] }}</span>
                <span v-if="w.place"> · <Link :href="`/locations/${w.place_id}`" class="hover:text-series-1">{{ w.place }}</Link></span>
                <span v-if="w.why"> · {{ w.why }}</span>
            </p>
        </template>
        <p v-else-if="w.why" class="mt-0.5 truncate text-xs text-ink-3">{{ w.why }}</p>
    </div>
</template>
