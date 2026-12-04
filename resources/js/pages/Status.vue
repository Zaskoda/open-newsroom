<script setup lang="ts">
/**
 * Sources: every feed the newsroom reads, with counts at the top (how many, how many working), and a
 * table you can group (by category, role or status), sort (click a column) and filter.
 */
import { usePoll } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import { relative } from '@/lib/format';
import type { SourceRow } from '@/types/ww';

const props = defineProps<{ sources: SourceRow[] }>();
usePoll(30_000);
const dot = { ok: 'good', stale: 'warning', failing: 'critical' } as const;
const HEALTH = { ok: 'Working', stale: 'Stale', failing: 'Failing' } as const;
const ROLE: Record<string, string> = { firsthand: 'Firsthand', reporting: 'Reporting', curated: 'Curated', aggregator: 'Aggregator',
    meta_aggregator: 'Aggregator of aggregators', social: 'Social', attention: 'Attention', data: 'Data' };

const count = (h: SourceRow['health']) => props.sources.filter((s) => s.health === h).length;
const roles = computed(() => Object.entries(props.sources.reduce<Record<string, number>>((a, s) => ((a[s.role] = (a[s.role] ?? 0) + 1), a), {}))
    .sort((a, b) => b[1] - a[1]));

type Key = 'name' | 'category' | 'role' | 'health' | 'poll_minutes' | 'last_success_at' | 'last_item_count';
const sortKey = ref<Key>('category');
const desc = ref(false);
const groupBy = ref<'none' | 'category' | 'role' | 'health'>('category');
const health = ref<'all' | SourceRow['health']>('all');
const q = ref('');
function sortOn(k: Key) {
    if (sortKey.value === k) desc.value = !desc.value;
    else { sortKey.value = k; desc.value = k === 'last_success_at' || k === 'last_item_count'; }
}
const ORDER = { failing: 0, stale: 1, ok: 2 };
const value = (s: SourceRow, k: Key): string | number => (k === 'health' ? ORDER[s.health] : k === 'last_success_at' ? (s.last_success_at ? Date.parse(s.last_success_at) : 0)
    : k === 'role' ? ROLE[s.role] ?? s.role : (s[k] ?? (typeof s[k] === 'number' ? 0 : '')) as string | number);
const rows = computed(() => props.sources
    .filter((s) => health.value === 'all' || s.health === health.value)
    .filter((s) => !q.value.trim() || `${s.name} ${s.key} ${s.category} ${s.role}`.toLowerCase().includes(q.value.trim().toLowerCase()))
    .sort((a, b) => {
        const x = value(a, sortKey.value), y = value(b, sortKey.value);
        const c = typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y));
        return (desc.value ? -c : c) || a.name.localeCompare(b.name);
    }));
const groups = computed(() => {
    if (groupBy.value === 'none') return [{ name: '', rows: rows.value }];
    const label = (s: SourceRow) => (groupBy.value === 'health' ? HEALTH[s.health] : groupBy.value === 'role' ? ROLE[s.role] ?? s.role : s.category);
    const m = new Map<string, SourceRow[]>();
    for (const s of rows.value) m.set(label(s), [...(m.get(label(s)) ?? []), s]);
    return [...m.entries()].sort((a, b) => a[0].localeCompare(b[0])).map(([name, rows]) => ({ name, rows }));
});
const COLS: [Key, string][] = [['health', 'Status'], ['name', 'Source'], ['category', 'Category'], ['role', 'Role'], ['poll_minutes', 'Schedule'],
    ['last_success_at', 'Last success'], ['last_item_count', 'New items']];
</script>

<template>
    <AppLayout title="Sources">
        <!-- counts -->
        <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <button class="rounded-xl border border-line bg-panel p-3 text-left" :class="health === 'all' && 'border-series-1'" @click="health = 'all'">
                <div class="text-xs tracking-widest text-ink-3 uppercase">Sources</div><div class="text-3xl font-semibold tabular">{{ sources.length }}</div></button>
            <button v-for="h in (['ok', 'stale', 'failing'] as const)" :key="h" class="rounded-xl border border-line bg-panel p-3 text-left"
                :class="health === h && 'border-series-1'" @click="health = health === h ? 'all' : h">
                <div class="flex items-center gap-1.5 text-xs tracking-widest text-ink-3 uppercase"><span class="h-2 w-2 rounded-full" :style="{ background: `var(--color-${dot[h]})` }" />{{ HEALTH[h] }}</div>
                <div class="text-3xl font-semibold tabular" :class="h === 'failing' && count(h) ? 'text-critical' : ''">{{ count(h) }}</div></button>
            <div class="rounded-xl border border-line bg-panel p-3">
                <div class="mb-1 text-xs tracking-widest text-ink-3 uppercase">By role</div>
                <div class="flex flex-wrap gap-x-3 gap-y-0.5 text-sm"><span v-for="[r, n] in roles" :key="r" class="text-ink-2">{{ ROLE[r] ?? r }} <b class="tabular text-ink">{{ n }}</b></span></div>
            </div>
        </div>

        <Card title="Data sources" note="each source has its own slot, so they take turns instead of all loading at once · click a column to sort">
            <template #actions>
                <div class="ml-auto flex flex-wrap items-center gap-2 text-sm">
                    <input v-model="q" type="search" placeholder="Filter…" class="w-44 rounded-lg border border-line bg-surface px-2 py-0.5" />
                    <span class="text-ink-3">Group by</span>
                    <button v-for="g in (['category', 'role', 'health', 'none'] as const)" :key="g" class="rounded-lg border px-2 py-0.5"
                        :class="groupBy === g ? 'border-series-1 bg-series-1/10' : 'border-line text-ink-2'" @click="groupBy = g">{{ g === 'health' ? 'status' : g }}</button>
                </div>
            </template>
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-ink-3">
                    <tr><th v-for="[k, label] in COLS" :key="k" class="py-1 font-normal">
                        <button class="hover:text-ink" :class="sortKey === k && 'text-ink'" @click="sortOn(k)">{{ label }}{{ sortKey === k ? (desc ? ' ▼' : ' ▲') : '' }}</button></th>
                        <th class="font-normal">Error</th></tr>
                </thead>
                <tbody v-for="g in groups" :key="g.name">
                    <tr v-if="g.name"><td colspan="8" class="pt-4 pb-1 text-xs font-semibold tracking-widest text-ink-2 uppercase">{{ g.name }} <span class="font-normal text-ink-3">· {{ g.rows.length }}</span></td></tr>
                    <tr v-for="s in g.rows" :key="s.key" class="border-t border-line align-top [&>td]:py-1.5">
                        <td class="py-1.5"><span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full" :style="{ background: `var(--color-${dot[s.health]})` }" />{{ HEALTH[s.health] }}</span></td>
                        <td>{{ s.name }} <span class="text-xs text-ink-3">({{ s.key }})</span></td>
                        <td class="text-ink-2">{{ s.category }}</td>
                        <td class="text-ink-2">{{ ROLE[s.role] ?? s.role }}</td>
                        <td class="tabular text-ink-2">{{ s.schedule }}</td>
                        <td class="text-ink-2">{{ s.last_success_at ? relative(s.last_success_at) : 'never' }}</td>
                        <td class="tabular text-ink-2">{{ s.last_item_count ?? '–' }}</td>
                        <td class="max-w-md text-xs text-critical">{{ s.last_error }}</td>
                    </tr>
                </tbody>
            </table>
            <p v-if="!rows.length" class="mt-2 text-sm text-ink-3">No sources match.</p>
        </Card>
    </AppLayout>
</template>
