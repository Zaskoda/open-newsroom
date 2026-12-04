<script setup lang="ts">
import { useNow } from '@/composables/useNow';
import { countdown } from '@/lib/format';
import type { Launch } from '@/types/ww';

defineProps<{ items: Launch[]; detailed?: boolean; big?: boolean }>();
const now = useNow();
</script>

<template>
    <ul class="divide-y divide-line">
        <li v-for="l in items" :key="l.id" class="flex gap-3 py-2 first:pt-0">
            <img v-if="detailed && l.image" :src="l.image" alt="" class="h-16 w-16 shrink-0 rounded object-cover" loading="lazy" />
            <div class="min-w-0 flex-1">
                <div class="flex items-baseline gap-2">
                    <span class="font-semibold tabular text-series-1" :class="big ? 'text-3xl' : 'text-sm'">{{ countdown(l.net, now.getTime()) }}</span>
                    <span v-if="l.status" class="text-xs text-ink-3 uppercase" :title="l.status_name ?? ''">{{ l.status }}</span>
                </div>
                <div class="truncate text-ink" :class="big ? 'text-2xl' : 'text-sm'">{{ l.name }}</div>
                <div class="truncate text-ink-3" :class="big ? 'text-base' : 'text-xs'">{{ l.provider }} · {{ l.location }}</div>
                <p v-if="detailed && l.mission_description" class="mt-1 line-clamp-2 text-xs text-ink-2">{{ l.mission_description }}</p>
                <a v-if="detailed && l.webcast" :href="l.webcast" target="_blank" class="text-xs text-series-1">webcast ↗</a>
            </div>
        </li>
    </ul>
</template>
