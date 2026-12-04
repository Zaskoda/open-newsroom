<script setup lang="ts">
import { computed } from 'vue';
import { SEVERITY, statusColor } from '@/lib/format';

// Status colour + icon + label: never colour alone.
const props = defineProps<{ level: number; label?: string }>();
const s = computed(() => SEVERITY[Math.max(0, Math.min(3, props.level))]);
</script>

<template>
    <span class="inline-flex shrink-0 items-center gap-1 rounded px-1.5 py-0.5 text-xs font-medium text-ink"
        :style="{ background: `color-mix(in oklab, ${statusColor(s.role)} 22%, transparent)` }">
        <span :style="{ color: statusColor(s.role) }" aria-hidden="true">{{ s.icon }}</span>{{ label ?? s.label }}
    </span>
</template>
