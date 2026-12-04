<script setup lang="ts">
/**
 * Hourly situation report. Newer reports carry structured items:
 *   New this hour   written by the model for this report
 *   Still current   carried over from earlier reports while still true (code decides),
 *                   with when each was first seen
 */
import { computed, ref } from 'vue';
import SeverityBadge from './SeverityBadge.vue';
import { clock, nextCheck, relative } from '@/lib/format';
import { useNow } from '@/composables/useNow';
import type { Report, ReportItem, Situation } from '@/types/ww';

const props = defineProps<{ situation: Situation; big?: boolean }>();
const showSignals = ref(false);
const now = useNow(30_000);
const level = (l: string) => (l === 'major' ? 3 : l === 'notable' ? 2 : 0);
const hhmm = (iso: string) => new Date(iso).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: 'UTC' });
const bullets = (s: string) => s.replace(/^\s*[*-]\s+/gm, '• ');

const latest = computed(() => props.situation.latest);
const items = computed<ReportItem[] | null>(() => latest.value?.items ?? null);
const fresh = computed(() => items.value?.filter((i) => i.new) ?? []);
const ongoing = computed(() => items.value?.filter((i) => !i.new) ?? []);
// legacy reports (before items) or a fully quiet hour: show the last report that had news
const fallback = computed<Report | null>(() => (items.value?.length ? null : props.situation.previous));
</script>

<template>
    <div v-if="latest">
        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
            <span class="font-semibold tabular text-ink" :class="big ? 'text-3xl' : 'text-lg'">{{ hhmm(latest.at) }} UTC</span>
            <span class="text-ink-3" :class="big ? 'text-lg' : 'text-xs'">{{ relative(latest.at, now.getTime()) }} · checked every 10 min · next {{ clock(nextCheck(now), 'UTC') }} UTC</span>
        </div>

        <!-- structured report -->
        <template v-if="items">
            <div class="mt-2">
                <div class="tracking-wider text-ink-3 uppercase" :class="big ? 'text-sm' : 'text-xs'">New</div>
                <ul v-if="fresh.length" class="mt-1 space-y-1.5">
                    <li v-for="it in fresh" :key="it.key" class="flex gap-2" :class="big ? 'text-2xl leading-snug' : 'text-sm leading-snug'">
                        <span :class="it.level === 'major' ? 'text-critical' : 'text-ink-3'" aria-hidden="true">{{ it.level === 'major' ? '■' : '•' }}</span>
                        <span class="text-ink">{{ it.text }}<span v-if="it.level === 'major'" class="sr-only"> (major)</span></span>
                    </li>
                </ul>
                <p v-else class="mt-1 text-ink-3" :class="big ? 'text-xl' : 'text-sm'">🟢 Nothing new since {{ latest.since ? hhmm(latest.since) : 'the last check' }} UTC.</p>
            </div>
            <div v-if="ongoing.length" class="mt-3 border-t border-line pt-2">
                <div class="tracking-wider text-ink-3 uppercase" :class="big ? 'text-sm' : 'text-xs'">Still current</div>
                <ul class="mt-1 space-y-1">
                    <li v-for="it in ongoing" :key="it.key" class="flex gap-2" :class="big ? 'text-xl' : 'text-xs'">
                        <span class="text-ink-3" aria-hidden="true">{{ it.level === 'major' ? '■' : '◦' }}</span>
                        <span class="min-w-0 flex-1 text-ink-2">{{ it.text }}</span>
                        <span class="shrink-0 text-ink-3 tabular" title="when the analyst noted it, not when it happened">noted {{ hhmm(it.first_seen) }}</span>
                    </li>
                </ul>
            </div>
        </template>

        <!-- older plain-text reports -->
        <template v-else>
            <p v-if="latest.quiet" class="mt-2 text-ink-2" :class="big ? 'text-2xl' : 'text-sm'">🟢 {{ latest.content }}</p>
            <div v-else class="mt-2 whitespace-pre-line text-ink" :class="big ? 'text-2xl leading-relaxed' : 'text-sm leading-relaxed'">{{ bullets(latest.content) }}</div>
        </template>

        <div v-if="fallback && fallback.id !== latest.id" class="mt-3 border-t border-line pt-2 opacity-70">
            <div class="text-ink-3" :class="big ? 'text-base' : 'text-xs'">Last report with news · {{ hhmm(fallback.at) }} UTC ({{ relative(fallback.at) }})</div>
            <div class="mt-1 whitespace-pre-line text-ink-2" :class="big ? 'text-xl' : 'text-xs'">{{ bullets(fallback.content) }}</div>
        </div>

        <div v-if="!big" class="mt-3 flex items-center gap-3 text-xs text-ink-3">
            <span>✨ {{ latest.model }} · {{ Math.round(latest.seconds) }}s · {{ latest.findings.length }} new signals ·
                {{ latest.headline_count }} new headlines checked</span>
            <button v-if="latest.findings.length" class="text-series-1 hover:underline" @click="showSignals = !showSignals">
                {{ showSignals ? 'hide' : 'show' }} signals</button>
        </div>
        <ul v-if="showSignals" class="mt-2 space-y-1">
            <li v-for="f in latest.findings" :key="f.key" class="flex items-start gap-2 text-xs">
                <SeverityBadge :level="level(f.level)" :label="f.level" /><span class="text-ink-3">{{ f.feed }}:</span><span>{{ f.text }}</span>
            </li>
        </ul>
    </div>
    <div v-else class="text-sm text-ink-3">The first check runs within 10 minutes.</div>
</template>
