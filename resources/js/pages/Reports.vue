<script setup lang="ts">
import { usePoll } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import SeverityBadge from '@/components/ww/SeverityBadge.vue';
import { relative } from '@/lib/format';
import type { Report } from '@/types/ww';

defineProps<{ reports: Report[] }>();
usePoll(120_000);
const hideQuiet = ref(true);   // checks run every 30 min: by default show only the ones that found something
const open = ref<Record<number, boolean>>({});
const level = (l: string) => (l === 'major' ? 3 : l === 'notable' ? 2 : 0);
const stamp = (iso: string) => new Date(iso).toLocaleString('en-GB', { weekday: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'UTC' }) + ' UTC';
</script>

<template>
    <AppLayout title="Reports">
        <Card title="Situation checks (every 30 minutes)" note="signals are detected by code; the model only writes up what changed">
            <template #actions>
                <label class="ml-auto flex items-center gap-1 text-xs text-ink-2"><input v-model="hideQuiet" type="checkbox" /> only checks that found something new</label>
            </template>
            <ol class="divide-y divide-line">
                <li v-for="r in reports.filter((r) => !hideQuiet || (r.items ? r.items.some((i) => i.new) : !r.quiet))" :key="r.id" class="py-3">
                    <div class="flex flex-wrap items-baseline gap-x-3 text-sm">
                        <span class="font-semibold tabular">{{ stamp(r.at) }}</span>
                        <span class="text-xs text-ink-3">{{ relative(r.at) }} · {{ r.model }}<template v-if="r.seconds"> · {{ Math.round(r.seconds) }}s</template> ·
                            {{ r.findings.length }} signals · {{ r.headline_count }} new headlines</span>
                        <button v-if="r.findings.length" class="text-xs text-series-1 hover:underline" @click="open[r.id] = !open[r.id]">signals</button>
                    </div>
                    <p v-if="r.quiet" class="mt-1 text-sm text-ink-3">🟢 {{ r.content }}</p>
                    <div v-else class="mt-1 whitespace-pre-line text-sm">{{ r.content.replace(/^\s*[*-]\s+/gm, '• ') }}</div>
                    <ul v-if="open[r.id]" class="mt-2 space-y-1">
                        <li v-for="f in r.findings" :key="f.key" class="flex items-start gap-2 text-xs">
                            <SeverityBadge :level="level(f.level)" :label="f.level" /><span class="text-ink-3">{{ f.feed }}:</span><span>{{ f.text }}</span>
                        </li>
                    </ul>
                </li>
            </ol>
            <div v-if="!reports.length" class="text-sm text-ink-3">No reports yet.</div>
        </Card>
    </AppLayout>
</template>
