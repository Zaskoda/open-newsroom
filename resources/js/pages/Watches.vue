<script setup lang="ts">
import { usePoll } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import WatchCard from '@/components/ww/WatchCard.vue';
import type { Watches } from '@/types/ww';

const props = defineProps<{ watches: Watches }>();
usePoll(60_000);
const learning = computed(() => props.watches.learning_until && new Date(props.watches.learning_until) > new Date());
</script>

<template>
    <AppLayout title="Watches">
        <div class="grid gap-4 xl:grid-cols-3">
            <Card title="Open now" :note="`${watches.open.length} heads-up or urgent`" class="xl:col-span-2">
                <div v-if="watches.open.length" class="grid gap-2"><WatchCard v-for="w in watches.open" :key="w.id" :w="w" /></div>
                <p v-else class="text-ink-2">🟢 Nothing needs your attention. Rules check the data every two minutes.</p>
            </Card>
            <div class="grid content-start gap-4">
                <Card title="How watches work">
                    <ul class="list-disc space-y-1 pl-5 text-sm text-ink-2">
                        <li><b class="text-critical">Urgent</b>: pushed to your phone and shown across the kiosks until it ends.</li>
                        <li><b class="text-warning">Heads-up</b>: shown here, at the top of Today and on the map.</li>
                        <li><b>Logged</b>: noted quietly, below.</li>
                        <li>Where matters: warnings where you are (Here) count more than the same warning at a Regular.</li>
                        <li v-if="learning">Until {{ watches.learning_until }}, only official sources (weather services, hurricane and tsunami centres) can be urgent, while normal ranges are learned.</li>
                    </ul>
                </Card>
                <Card v-if="watches.push" title="Phone alerts (ntfy)">
                    <p class="text-sm text-ink-2">Install the <b>ntfy</b> app, add the server <code class="text-ink">{{ watches.push.server }}</code> and subscribe to the topic
                        <code class="break-all text-ink">{{ watches.push.topic }}</code>. Pushes: {{ watches.push.level === 'urgent' ? 'urgent only' : 'heads-up and urgent' }}.</p>
                    <p class="mt-1 text-xs text-ink-3">If the server is only on your home network, pushes arrive while your phone is on it (or through a VPN).</p>
                </Card>
            </div>
            <Card v-if="watches.quiet?.length" title="Logged" note="open, below heads-up" class="xl:col-span-3">
                <div class="grid gap-2 md:grid-cols-2"><WatchCard v-for="w in watches.quiet" :key="w.id" :w="w" compact /></div>
            </Card>
            <Card v-if="watches.ended?.length" title="Ended" note="last 7 days" class="xl:col-span-3">
                <div class="grid gap-2 md:grid-cols-2"><WatchCard v-for="w in watches.ended" :key="w.id" :w="w" compact /></div>
            </Card>
        </div>
    </AppLayout>
</template>
