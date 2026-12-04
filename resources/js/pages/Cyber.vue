<script setup lang="ts">
import { usePoll } from '@inertiajs/vue3';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import HeadlineList from '@/components/ww/HeadlineList.vue';
import ServiceTiles from '@/components/ww/ServiceTiles.vue';
import SeverityBadge from '@/components/ww/SeverityBadge.vue';
import { relative } from '@/lib/format';
import type { Cyber, ServiceTile } from '@/types/ww';

defineProps<{ services: ServiceTile[]; cyber: Cyber }>();
usePoll(120_000);
const INFOCON: Record<string, string> = { green: 'good', yellow: 'warning', orange: 'serious', red: 'critical' };
const short = (n: number) => (n >= 1e9 ? `${(n / 1e9).toFixed(1)}B` : n >= 1e6 ? `${(n / 1e6).toFixed(1)}M` : n >= 1e3 ? `${Math.round(n / 1e3)}k` : `${n}`);
</script>

<template>
    <AppLayout title="Cyber & outages">
        <div class="grid gap-4 xl:grid-cols-3">
            <Card title="Internet services" note="official status pages · every 10 min" class="xl:col-span-2">
                <ServiceTiles v-if="services.some((s) => s.indicator !== 'none')" :services="services.filter((s) => s.indicator !== 'none')" />
                <div class="mt-3"><div class="mb-1 text-xs text-ink-3">Working normally</div>
                    <ServiceTiles :services="services.filter((s) => s.indicator === 'none')" compact /></div>
            </Card>
            <div class="grid content-start gap-4">
                <Card title="Threat level">
                    <div v-if="cyber.infocon" class="flex items-center gap-3">
                        <span class="h-6 w-6 rounded-full" :style="{ background: `var(--color-${INFOCON[cyber.infocon.status] ?? 'ink-3'})` }" />
                        <span class="text-2xl font-semibold capitalize">{{ cyber.infocon.status }}</span>
                        <span class="text-xs text-ink-3">SANS ISC InfoCON · since {{ relative(cyber.infocon.since) }}</span>
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-2 text-center">
                        <div><div class="text-2xl font-semibold tabular">{{ cyber.kev.added_7d ?? '–' }}</div><div class="text-xs text-ink-3">new actively-exploited flaws this week (CISA KEV)</div></div>
                        <div><div class="text-2xl font-semibold tabular">{{ cyber.ransomware.last_24h ?? '–' }}</div><div class="text-xs text-ink-3">ransomware claims, 24 h</div></div>
                    </div>
                </Card>
                <Card title="Country internet disruptions · 24 h" note="IODA, active measurements">
                    <ul v-if="cyber.internet.length" class="space-y-1 text-sm">
                        <li v-for="e in cyber.internet" :key="e.id" class="flex gap-2">
                            <a :href="e.url ?? '#'" target="_blank" class="flex-1 hover:text-series-1">{{ e.data.country }}</a>
                            <span class="tabular text-ink-3">{{ e.data.hours }} h{{ e.data.ongoing ? ' · ongoing' : '' }}</span>
                        </li>
                    </ul>
                    <div v-else class="text-sm text-ink-3">No significant country-level disruptions.</div>
                </Card>
            </div>

            <Card title="Actively exploited vulnerabilities" note="CISA KEV · patch these first" class="xl:col-span-2">
                <table class="w-full text-sm">
                    <tbody>
                        <tr v-for="k in cyber.kev.recent" :key="k.id" class="border-t border-line align-top first:border-0">
                            <td class="py-1.5 pr-3 whitespace-nowrap text-ink-3 tabular">{{ k.at.slice(0, 10) }}</td>
                            <td class="py-1.5 pr-3"><a :href="k.url ?? '#'" target="_blank" class="hover:text-series-1">{{ k.data.name }}</a>
                                <div class="text-xs text-ink-3">{{ k.data.description?.slice(0, 160) }}</div></td>
                            <td class="py-1.5 whitespace-nowrap"><SeverityBadge v-if="k.data.ransomware" :level="2" label="ransomware" /></td>
                        </tr>
                    </tbody>
                </table>
            </Card>
            <Card title="Ransomware claims · critical sectors" note="claims by the criminals themselves, unverified">
                <ul class="space-y-1.5 text-sm">
                    <li v-for="r in cyber.ransomware.critical" :key="r.id">
                        <span class="text-ink">{{ r.data.victim }}</span>
                        <div class="text-xs text-ink-3">{{ r.data.sector }}<template v-if="r.data.country"> · {{ r.data.country }}</template> · {{ r.data.group }} · {{ relative(r.at) }}</div>
                    </li>
                </ul>
                <div v-if="cyber.ransomware.by_sector" class="mt-3 border-t border-line pt-2 text-xs text-ink-3">
                    24 h by sector: <span v-for="(n, sector) in cyber.ransomware.by_sector" :key="sector" class="mr-2">{{ sector }} {{ n }}</span>
                </div>
            </Card>

            <Card title="Security news" class="xl:col-span-2"><HeadlineList :items="cyber.headlines" /></Card>
            <Card title="New products & services" note="security launches announced in the last 14 days">
                <ul v-if="cyber.products?.length" class="space-y-2">
                    <li v-for="p in cyber.products" :key="p.id" class="text-sm">
                        <a :href="p.url ?? '#'" target="_blank" class="hover:text-series-1">🆕 {{ p.title }}</a>
                        <div class="text-xs text-ink-3">{{ p.source }}<span v-if="p.at"> · {{ relative(p.at) }}</span></div>
                    </li>
                </ul>
                <p v-else class="text-sm text-ink-3">No launches spotted yet: these come from the security news feeds.</p>
            </Card>
            <Card title="New data breaches" note="Have I Been Pwned">
                <ul class="space-y-1.5 text-sm">
                    <li v-for="b in cyber.breaches" :key="b.id">
                        <a :href="b.url ?? '#'" target="_blank" class="hover:text-series-1">{{ b.title.replace(/^Data breach: /, '') }}</a>
                        <div class="text-xs text-ink-3">{{ (b.data.classes ?? []).join(', ') }} · added {{ relative(b.at) }}</div>
                    </li>
                </ul>
            </Card>
        </div>
    </AppLayout>
</template>
