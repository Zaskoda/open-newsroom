<script setup lang="ts">
/**
 * Daily summaries: the analyst's public summary and, beside it, its own notes for that day. When a
 * comparison summary written by Claude exists for the day, the two summaries sit side by side.
 */
import { usePoll } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import { relative, writtenBy } from '@/lib/format';
import { markdown } from '@/lib/markdown';

interface Version { content: string; updated: string; model: string | null }
const props = defineProps<{ days: { date: string; content: string | null; updated: string | null; model: string | null; claude: Version | null; notes: string | null }[];
    periods: { kind: 'weekly' | 'monthly'; date: string; to: string | null; content: string; model: string | null; updated: string }[] }>();
const period = ref<string | null>(null);   // "kind:date" when a week or month is open
const shownPeriod = computed(() => props.periods.find((x) => `${x.kind}:${x.date}` === period.value));
const periodLabel = (x: { kind: string; date: string }) => (x.kind === 'monthly'
    ? new Date(x.date + 'T12:00:00').toLocaleDateString('en-US', { month: 'long', year: 'numeric' })
    : 'Week of ' + new Date(x.date + 'T12:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric' }));
usePoll(300_000);
const open = ref(props.days[0]?.date ?? null);
const day = computed(() => props.days.find((d) => d.date === open.value));
const nice = (d: string) => new Date(d + 'T12:00:00').toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric' });
const short = (d: string) => new Date(d + 'T12:00:00').toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
</script>

<template>
    <AppLayout title="Daily summary">
        <nav class="mb-4 flex flex-wrap gap-1.5" aria-label="Days">
            <button v-for="d in days" :key="d.date" class="rounded-lg border px-3 py-1 text-sm"
                :class="open === d.date && !period ? 'border-series-1 bg-series-1/10' : 'border-line text-ink-2 hover:border-ink-3'" @click="open = d.date; period = null">{{ short(d.date) }}<span v-if="d.claude"> · 2 versions</span></button>
        </nav>
        <nav v-if="periods.length" class="-mt-2 mb-4 flex flex-wrap items-center gap-1.5" aria-label="Weeks and months">
            <span class="mr-1 text-xs text-ink-3">Weeks & months</span>
            <button v-for="x in periods" :key="x.kind + x.date" class="rounded-lg border px-3 py-1 text-sm"
                :class="period === `${x.kind}:${x.date}` ? 'border-series-1 bg-series-1/10' : 'border-line text-ink-2 hover:border-ink-3'"
                @click="period = `${x.kind}:${x.date}`">{{ periodLabel(x) }}</button>
        </nav>
        <Card v-if="shownPeriod" :title="periodLabel(shownPeriod)" :note="`${shownPeriod.kind} summary · written by ${writtenBy(shownPeriod.model)} · ${relative(shownPeriod.updated)}`" class="mb-4">
            <article class="prose-ww max-w-4xl text-[16px] leading-relaxed" v-html="markdown(shownPeriod.content)" />
        </Card>
        <p v-if="!days.length" class="text-sm text-ink-3">No daily summary yet: the analyst writes one each morning (or use the button on the admin page).</p>
        <template v-if="day && !shownPeriod">
            <div class="grid gap-4 xl:grid-cols-2" :class="!day.claude && 'xl:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]'">
                <Card :title="day.claude ? `${nice(day.date)} · the analyst` : nice(day.date)" :note="day.content ? `written by ${writtenBy(day.model)} · updated ${relative(day.updated!)}` : ''">
                    <article v-if="day.content" class="prose-ww text-[16px] leading-relaxed" v-html="markdown(day.content)" />
                    <p v-else class="text-sm text-ink-3">The analyst hasn't written this day's summary yet (the daily digest may still be running).</p>
                </Card>
                <Card v-if="day.claude" :title="`${nice(day.date)} · Claude`" :note="`comparison run · ${writtenBy(day.claude.model)} · ${relative(day.claude.updated)}`">
                    <article class="prose-ww text-[16px] leading-relaxed" v-html="markdown(day.claude.content)" />
                </Card>
                <Card v-else title="Behind the summary" note="the analyst's own notes for this day: storylines, data, what to watch">
                    <article v-if="day.notes" class="prose-ww text-sm" v-html="markdown(day.notes)" />
                    <p v-else class="text-sm text-ink-3">No notes kept for this day.</p>
                </Card>
            </div>
            <Card v-if="day.claude && day.notes" title="Behind the analyst's summary" note="its own notes for this day" class="mt-4">
                <article class="prose-ww text-sm" v-html="markdown(day.notes)" />
            </Card>
        </template>
    </AppLayout>
</template>
