<script setup lang="ts">
import { computed } from 'vue';
import MiniLineChart from './MiniLineChart.vue';
import Sparkline from './Sparkline.vue';
import { fearGreedColor, seriesTrendColor, trendColor } from '@/lib/format';
import type { Markets, Quote } from '@/types/ww';

const props = defineProps<{ markets: Markets; big?: boolean }>();

const btc = computed(() => props.markets.quotes.find((q) => q.symbol === 'BTC-USD'));
const eth = computed(() => props.markets.quotes.find((q) => q.symbol === 'ETH-USD'));
/** The sparkline holds daily closes ending today (crypto trades every day), so dates count back from the quote. */
const datesFor = (q: Quote) => q.spark.map((_, i) => new Date((q.at - (q.spark.length - 1 - i) * 86400) * 1000));
const usd = (v: number) => '$' + v.toLocaleString('en-US', { maximumFractionDigits: v >= 100 ? 0 : 2 });
const pct = (p: number | null) => (p === null ? '–' : `${p > 0 ? '▲ +' : p < 0 ? '▼ ' : ''}${p.toFixed(1)}%`);
</script>

<template>
    <div class="grid gap-4">
        <!-- Bitcoin: price, changes, 30-day chart -->
        <div v-if="btc">
            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-0">
                <span class="text-ink-3" :class="big ? 'text-xl' : 'text-xs'">Bitcoin</span>
                <span class="font-semibold tabular" :class="big ? 'text-7xl' : 'text-3xl'">{{ usd(btc.price) }}</span>
                <span class="tabular" :class="[big ? 'text-2xl' : 'text-sm', Math.abs(btc.change_pct ?? 0) >= 4 ? 'font-semibold' : '']" :style="{ color: trendColor(btc.change_pct) }">{{ pct(btc.change_pct) }} <span class="text-ink-3">today</span></span>
                <span class="tabular text-ink-3" :class="big ? 'text-xl' : 'text-xs'"><span :style="{ color: trendColor(btc.month_pct) }">{{ pct(btc.month_pct) }}</span> in 30 days</span>
            </div>
            <MiniLineChart class="mt-1" :values="btc.spark" :dates="datesFor(btc)" :format="usd" :height="big ? 160 : 76" :big="big" :color="seriesTrendColor(btc.spark)" />
            <div v-if="eth" class="mt-1 flex items-center gap-2" :class="big ? 'text-xl' : 'text-xs'">
                <span class="text-ink-3">Ethereum</span>
                <span class="tabular">{{ usd(eth.price) }}</span>
                <span class="tabular" :style="{ color: trendColor(eth.change_pct) }">{{ pct(eth.change_pct) }}</span>
                <Sparkline :values="eth.spark" :width="big ? 200 : 90" :height="big ? 30 : 18" :color="seriesTrendColor(eth.spark)" />
            </div>
        </div>

        <div class="grid gap-4 border-t border-line pt-3" :class="big ? 'grid-cols-2 gap-10' : 'grid-cols-2'">
            <div v-if="markets.fear_greed">
                <div class="text-ink-3" :class="big ? 'text-lg' : 'text-xs'">Fear & Greed (0 extreme fear · 100 extreme greed)</div>
                <div class="flex items-baseline gap-2">
                    <span class="font-semibold tabular" :class="big ? 'text-6xl' : 'text-2xl'" :style="{ color: fearGreedColor(markets.fear_greed.value) }">{{ markets.fear_greed.value }}</span>
                    <span :class="big ? 'text-2xl' : 'text-sm'" :style="{ color: fearGreedColor(markets.fear_greed.value) }">{{ markets.fear_greed.label }}</span>
                </div>
                <Sparkline class="mt-1" :values="markets.fear_greed.history" :width="big ? 360 : 140" :height="big ? 50 : 24" :color="fearGreedColor(markets.fear_greed.value)" />
                <div class="text-ink-3" :class="big ? 'text-sm' : 'text-xs'">last 30 days · a week ago {{ markets.fear_greed.week_ago }}</div>
            </div>
            <div v-if="markets.bitcoin_network">
                <div class="text-ink-3" :class="big ? 'text-lg' : 'text-xs'">Bitcoin network</div>
                <dl class="grid grid-cols-2 gap-x-3 gap-y-0.5 tabular" :class="big ? 'text-2xl' : 'text-sm'">
                    <dt class="text-ink-3">Block</dt><dd>{{ markets.bitcoin_network.height.toLocaleString() }}</dd>
                    <dt class="text-ink-3">Fast fee</dt><dd>{{ markets.bitcoin_network.fees.fastestFee }} sat/vB</dd>
                    <dt class="text-ink-3">1-hour fee</dt><dd>{{ markets.bitcoin_network.fees.hourFee }} sat/vB</dd>
                    <dt class="text-ink-3">Mempool</dt><dd>{{ markets.bitcoin_network.mempool_tx?.toLocaleString() }} tx</dd>
                </dl>
            </div>
        </div>
    </div>
</template>
