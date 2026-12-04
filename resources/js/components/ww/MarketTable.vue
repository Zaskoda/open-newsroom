<script setup lang="ts">
import { computed } from 'vue';
import Sparkline from './Sparkline.vue';
import { seriesTrendColor, trendColor } from '@/lib/format';
import type { Quote } from '@/types/ww';

const props = withDefaults(defineProps<{ quotes: Quote[]; groups?: string[]; big?: boolean; spark?: boolean }>(), { spark: true });
const shown = computed(() => props.groups ? props.quotes.filter((q) => props.groups!.includes(q.group)) : props.quotes);
// groups appear in the order the page asks for them (Crypto first: Bitcoin always leads)
const grouped = computed(() => {
    const g = shown.value.reduce<Record<string, Quote[]>>((a, q) => ((a[q.group] ??= []).push(q), a), {});
    return Object.fromEntries((props.groups ?? Object.keys(g)).filter((k) => g[k]).map((k) => [k, g[k]]));
});

function price(q: Quote): string {
    const digits = q.price >= 1000 ? 0 : q.price >= 10 ? 2 : 4;
    return q.price.toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
}
// direction is shown with ▲/▼ and a sign, never colour alone
const arrow = (p: number | null) => (p === null ? '' : p > 0 ? '▲' : p < 0 ? '▼' : '•');
const pct = (p: number | null) => (p === null ? '–' : `${p > 0 ? '+' : ''}${p.toFixed(2)}%`);
const age = (q: Quote) => (Date.now() / 1000 - q.at) / 3600;
</script>

<template>
    <table class="w-full tabular" :class="big ? 'text-2xl' : 'text-sm'">
        <tbody v-for="(rows, group) in grouped" :key="group">
            <tr><td colspan="5" class="pt-2 text-ink-3 uppercase tracking-wider" :class="big ? 'text-sm' : 'text-xs'">{{ group }}</td></tr>
            <tr v-for="q in rows" :key="q.symbol" class="border-t border-line">
                <td class="py-1 pr-2 text-ink-2" :title="q.symbol">{{ q.name }}</td>
                <td class="py-1 pr-2 text-right text-ink">{{ price(q) }}</td>
                <td class="py-1 pr-2 text-right" :class="Math.abs(q.change_pct ?? 0) >= 1.5 ? 'font-semibold' : ''" :style="{ color: trendColor(q.change_pct) }">
                    <span class="mr-1" aria-hidden="true">{{ arrow(q.change_pct) }}</span>{{ pct(q.change_pct) }}</td>
                <td v-if="spark" class="py-1 pr-2"><Sparkline :values="q.spark" :width="big ? 160 : 80" :height="big ? 36 : 20" :color="seriesTrendColor(q.spark)" /></td>
                <td class="py-1 text-right text-ink-3" :class="big ? 'text-base' : 'text-xs'" :title="'1 month: ' + pct(q.month_pct)">
                    <span v-if="age(q) > 20">closed</span><span v-else>1M <span :style="{ color: trendColor(q.month_pct) }">{{ pct(q.month_pct) }}</span></span></td>
            </tr>
        </tbody>
    </table>
</template>
