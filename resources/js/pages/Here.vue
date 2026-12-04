<script setup lang="ts">
import { computed } from 'vue';
import { byClock } from '@/lib/places';
/** "I'm here": pick where you are. Everything that follows Here (kiosk, weather slide, clocks) follows it. */
import { router } from '@inertiajs/vue3';
import AppLayout from '@/components/ww/AppLayout.vue';
import { useNow } from '@/composables/useNow';
import { clock } from '@/lib/format';
import type { Place } from '@/types/ww';

const props = defineProps<{ places: Place[] }>();
// Here first, then the rest by their clocks (west to east)
const ordered = computed(() => [...props.places.filter((p) => p.is_home), ...byClock(props.places.filter((p) => !p.is_home))]);
const now = useNow(30_000);
const go = (p: Place) => router.post(`/here/${p.id}`, {}, { preserveScroll: true });
</script>

<template>
    <AppLayout title="Where are you?">
        <p class="mb-4 text-sm text-ink-3">Choose where you are now. The kiosk, the weather and the clocks follow it. Only Here and your Regulars are listed.</p>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <button v-for="p in ordered" :key="p.id" class="rounded-xl border p-4 text-left transition hover:border-ink-3"
                :class="p.is_home ? 'border-warning bg-warning/10' : 'border-line'" @click="go(p)">
                <div class="text-xl font-semibold">{{ p.name }} <span v-if="p.is_home" class="ml-1 text-xs tracking-wider text-warning uppercase">you are here</span></div>
                <div class="text-sm text-ink-3">{{ p.region ?? p.country }} · {{ clock(now, p.timezone) }}</div>
            </button>
        </div>
    </AppLayout>
</template>
