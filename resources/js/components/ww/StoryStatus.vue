<script setup lang="ts">
/**
 * A story's state in words (never colour alone):
 *   ● Breaking     confirmed by real reporting in the last 2 hours, and big or fast
 *   Update · 12m   an important new development on an older story (last 2 hours)
 *   ● Developing   new coverage in the last 6 hours
 *   Ongoing · Fading
 *   Talked about   only aggregators (and soon social media) mention it: unconfirmed
 */
import { computed } from 'vue';
import { useNow } from '@/composables/useNow';

const props = defineProps<{ status: string; update?: string | null }>();
const now = useNow(30_000);
const S: Record<string, [string, string]> = {
    breaking: ['● Breaking', 'font-semibold text-critical'], developing: ['● Developing', 'text-warning'], steady: ['Ongoing', 'text-ink-2'],
    fading: ['Fading', 'text-ink-3'], unconfirmed: ['◌ Talked about · unconfirmed', 'italic text-ink-3'],
};
const ago = computed(() => (props.update ? Math.max(1, Math.round((now.value.getTime() - Date.parse(props.update)) / 60_000)) : 0));
</script>

<template>
    <span class="inline-flex items-center gap-1.5 text-xs whitespace-nowrap">
        <span v-if="status === 'breaking'" class="relative flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-critical opacity-60" /><span class="relative inline-flex h-2 w-2 rounded-full bg-critical" /></span>
        <span :class="(S[status] ?? S.steady)[1]">{{ status === 'breaking' ? 'Breaking' : (S[status] ?? S.steady)[0] }}</span>
        <span v-if="update" class="rounded border border-warning/60 px-1 font-semibold text-warning">Update · {{ ago < 60 ? `${ago}m` : `${Math.round(ago / 60)}h` }}</span>
    </span>
</template>
