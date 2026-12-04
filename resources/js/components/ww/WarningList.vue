<script setup lang="ts">
/** Official warnings (CAP): level word + colour bar, what, where, until when. Spanish SMN events show the English gloss first. */
import { TriangleAlert } from '@lucide/vue';
import { relative, warningLevel } from '@/lib/format';
import type { Warning } from '@/types/ww';

defineProps<{ items: Warning[]; empty?: string }>();
const until = (iso: string | null) => (iso ? new Date(iso).toLocaleString('en-US', { weekday: 'short', hour: 'numeric', minute: '2-digit' }) : '');
</script>

<template>
    <ul v-if="items.length" class="space-y-2">
        <li v-for="w in items" :key="w.id" class="flex gap-3 rounded-lg border border-line p-2.5" :style="{ borderLeft: `4px solid ${warningLevel(w.level).color}` }">
            <TriangleAlert class="mt-0.5 size-5 shrink-0" :style="{ color: warningLevel(w.level).color }" aria-hidden="true" />
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-baseline gap-x-2">
                    <span class="text-xs font-semibold tracking-wide uppercase" :style="{ color: warningLevel(w.level).color }">{{ warningLevel(w.level).label }}</span>
                    <span class="font-medium">{{ w.event_en || w.event }}</span>
                    <span v-if="w.event_en && w.event_en.toLowerCase() !== w.event.toLowerCase()" class="text-xs text-ink-3">({{ w.event }})</span>
                    <span v-if="w.place" class="rounded bg-series-1/15 px-1.5 text-xs text-series-1">{{ w.place }}</span>
                </div>
                <div class="truncate text-xs text-ink-2" :title="w.area">{{ w.area }}</div>
                <div v-if="w.summary" class="mt-1 line-clamp-2 text-xs text-ink-3" :title="w.summary">{{ w.summary }}</div>
                <div class="mt-1 text-xs text-ink-3">
                    <a :href="w.url" target="_blank" class="hover:text-series-1">{{ w.source }}</a>
                    <span v-if="w.starts"> · issued {{ relative(w.starts) }}</span><span v-if="w.expires"> · until {{ until(w.expires) }}</span>
                </div>
            </div>
        </li>
    </ul>
    <p v-else class="text-sm text-ink-3">{{ empty ?? 'No active warnings.' }}</p>
</template>
