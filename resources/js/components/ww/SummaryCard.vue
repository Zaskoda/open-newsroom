<script setup lang="ts">
import { relative, writtenBy } from '@/lib/format';
import type { SummaryItem } from '@/types/ww';

defineProps<{ summary: SummaryItem | null; big?: boolean }>();
</script>

<template>
    <div v-if="summary">
        <div class="whitespace-pre-line text-ink" :class="big ? 'text-2xl leading-relaxed' : 'text-sm leading-relaxed'">{{ summary.content.replace(/^\s*[*-]\s+/gm, '• ') }}</div>
        <div class="mt-2 text-xs text-ink-3">✨ written by {{ writtenBy(summary.model) }} · {{ relative(summary.at) }} · took {{ Math.round(summary.seconds) }}s</div>
    </div>
    <div v-else class="text-sm text-ink-3">No summary yet; the local model writes one on a schedule.</div>
</template>
