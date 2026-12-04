<script setup lang="ts">
import { usePoll } from '@inertiajs/vue3';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import CryptoPanel from '@/components/ww/CryptoPanel.vue';
import MarketTable from '@/components/ww/MarketTable.vue';
import TrendingList from '@/components/ww/TrendingList.vue';
import { relative } from '@/lib/format';
import type { Markets, Trending } from '@/types/ww';

defineProps<{ markets: Markets; trending: Trending }>();
usePoll(300_000);
</script>

<template>
    <AppLayout title="Markets">
        <div class="grid gap-4 xl:grid-cols-3">
            <Card title="Markets" :note="markets.updated ? `updated ${relative(markets.updated)} · polled hourly` : ''" class="xl:col-span-2">
                <div class="grid gap-x-10 md:grid-cols-2">
                    <MarketTable :quotes="markets.quotes" :groups="['Crypto', 'US', 'Americas', 'Europe', 'Asia']" />
                    <MarketTable :quotes="markets.quotes" :groups="['FX', 'Commodities', 'Risk']" />
                </div>
                <p class="mt-3 text-xs text-ink-3">Day change vs. previous close · sparkline = last month of daily closes · data: Yahoo Finance (unofficial), delayed.</p>
            </Card>
            <Card title="Crypto sentiment & Bitcoin network" class="self-start"><CryptoPanel :markets="markets" /></Card>
            <Card title="What people are reading · around the web" class="xl:col-span-3"><TrendingList :trending="trending" /></Card>
        </div>
    </AppLayout>
</template>
