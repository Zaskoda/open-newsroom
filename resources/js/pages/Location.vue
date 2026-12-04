<script setup lang="ts">
/**
 * One place: everything the newsroom knows about it, in one page — now (time vs Here, weather,
 * warnings), forecast, cameras, what is coming up there and its own local news (the places batch),
 * news that mentions it (or its hub), quakes and disasters within 500 km, internet disruptions in
 * its country, and claims that mention it.
 */
import StoryImage from '@/components/ww/StoryImage.vue';
import AroundPlace from '@/components/ww/AroundPlace.vue';
import { Link, router, usePoll } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useNow } from '@/composables/useNow';
import AppLayout from '@/components/ww/AppLayout.vue';
import Card from '@/components/ww/Card.vue';
import PlaceWeather from '@/components/ww/PlaceWeather.vue';
import WindChart from '@/components/ww/WindChart.vue';
import WebcamGrid from '@/components/ww/WebcamGrid.vue';
import WarningList from '@/components/ww/WarningList.vue';
import HazardList from '@/components/ww/HazardList.vue';
import KindBadge from '@/components/ww/KindBadge.vue';
import { clock, relative, weatherLabel } from '@/lib/format';
import { KIND_ICON, KIND_LABEL, LAYER_LABEL, nextChange, relativeTo, utcLabel } from '@/lib/places';
import StoryStatus from '@/components/ww/StoryStatus.vue';
import type { Claim, Forecast, Place, StoryCard, WWEvent, Warning } from '@/types/ww';
import type { Around, StoryImage as StoryImageT } from '@/types/ww';

interface PlaceData {
    place: Place & { aliases: string | null }; forecast: Forecast | null; warnings: Warning[];
    news: { id: number; title: string; url: string | null; source: string; category: string | null; at: string | null }[];
    nearby: (WWEvent & { km: number })[]; internet: { title: string; at: string; hours: number | null }[];
    claims: Claim[]; served: { id: number; name: string }[];
    stories: { naming: StoryCard[]; country: string | null; in_country: StoryCard[] }; image: StoryImageT | null; around: Around;
    happenings?: Happenings;
}
/** What is going on there (app/Support/Happenings): local news, what is coming up, a holiday, the airport, the guide. */
interface Happenings {
    headlines: { title: string; outlet: string | null; at: string; url: string | null; source: string }[];
    events: { name: string; date: string | null; month: number | null; when: string; when_short: string; url: string | null; source: string; approx: boolean }[];
    holiday: { name: string; local: string | null; date: string; country_name: string | null } | null;
    travel: { text: string; item: string; airport: string } | null;
    guide: { text: string; heading: string; title: string; url: string; label: string } | null;
}
const props = defineProps<{ data: PlaceData; places: { id: number; name: string; timezone: string; is_home: boolean; layer: string }[];
    here: { id: number; name: string; timezone: string } | null;
    report?: { id: number; show: string; title: string; edition: string; date: string; produced: string; segment: string | null; text: string } | null }>();
usePoll(300_000, { only: ['data', 'here'] });
const now = useNow(30_000);
const p = computed(() => props.data.place);
const isHere = computed(() => p.value.is_home);
// the server gives offsets in minutes; compare with Here's offset (from the switcher list's Here entry)
const hereStub = computed(() => props.here && props.here.id !== p.value.id
    ? ({ id: props.here.id, clock: { offset: offsetMinutes(props.here.timezone), next: null } } as unknown as Place) : null);
function offsetMinutes(tz: string): number {
    const d = new Date();
    const local = new Date(d.toLocaleString('en-US', { timeZone: tz }));
    const utc = new Date(d.toLocaleString('en-US', { timeZone: 'UTC' }));
    return Math.round((local.getTime() - utc.getTime()) / 60000);
}
const day = (t: number, tz: string) => new Intl.DateTimeFormat('en-US', { timeZone: tz, weekday: 'long' }).format(new Date(t * 1000));
const makeHere = () => router.post(`/here/${p.value.id}`, {}, { preserveScroll: true });
const hap = computed(() => props.data.happenings ?? null);
const longDate = (d: string) => new Intl.DateTimeFormat('en-US', { weekday: 'short', month: 'short', day: 'numeric', timeZone: 'UTC' }).format(new Date(`${d}T12:00:00Z`));
const comingUp = computed(() => !!hap.value && (hap.value.events.length > 0 || !!hap.value.holiday || !!hap.value.travel || !!hap.value.guide));
</script>

<template>
    <AppLayout :title="data.place.name">
        <!-- switcher: Here and Regulars -->
        <nav class="mb-4 flex flex-wrap gap-2" aria-label="Places">
            <Link v-for="x in places" :key="x.id" :href="`/locations/${x.id}`" preserve-scroll
                class="rounded-lg border px-3 py-1 text-sm transition hover:border-ink-3"
                :class="x.id === data.place.id ? 'border-series-1 bg-series-1/15 text-ink' : 'border-line text-ink-2'">
                {{ x.name }}<span v-if="x.is_home" class="ml-1 text-xs tracking-wider text-warning uppercase">here</span>
                <span class="ml-2 text-xs text-ink-3 tabular">{{ clock(now, x.timezone) }}</span>
            </Link>
            <Link href="/locations" class="rounded-lg px-3 py-1 text-sm text-series-1">All places →</Link>
        </nav>

        <!-- who/what this place is (with its Wikipedia photo, linked) -->
        <StoryImage v-if="data.image" :image="data.image" img-class="h-40 w-full" class="mb-3" />
        <div class="mb-4 flex flex-wrap items-baseline gap-x-4 gap-y-1">
            <h1 class="text-3xl font-semibold">{{ data.place.name }}</h1>
            <span class="text-ink-3">{{ [data.place.region, data.place.country].filter(Boolean).join(', ') }}</span>
            <span class="rounded-full border border-line px-2 text-xs" :class="isHere ? 'border-warning text-warning' : 'text-ink-2'">{{ LAYER_LABEL[data.place.layer] }}</span>
            <span class="text-sm text-ink-2">{{ KIND_ICON[data.place.kind] }} {{ KIND_LABEL[data.place.kind] }}</span>
            <span v-if="data.place.hub" class="text-sm text-ink-3">relies on <Link :href="`/locations/${data.place.hub.id}`" class="text-series-1">{{ data.place.hub.name }}</Link></span>
            <span v-if="data.served.length" class="text-sm text-ink-3">hub for
                <template v-for="(s, i) in data.served" :key="s.id"><Link :href="`/locations/${s.id}`" class="text-series-1">{{ s.name }}</Link>{{ i < data.served.length - 1 ? ', ' : '' }}</template></span>
            <button v-if="!isHere && (data.place.layer === 'regular')" class="ml-auto rounded-lg border border-line px-3 py-1 text-sm hover:border-ink-3" @click="makeHere">📍 I'm here now</button>
        </div>

        <!-- the latest report from here (The Rounds or The Long Way Round): read it, or watch just this place's part -->
        <div v-if="report" class="mb-4 flex flex-wrap items-baseline gap-x-3 gap-y-1 rounded-xl border border-line bg-panel px-4 py-2.5 text-sm">
            <span class="text-xs font-semibold tracking-wider text-ink-2 uppercase">Latest report from here</span>
            <span class="min-w-0 flex-1 text-ink-2">{{ report.title }}, {{ relative(report.produced) }}<template v-if="report.text">: <span class="text-ink">{{ report.text }}</span></template></span>
            <a :href="`/shows/${report.id}/watch${report.segment ? `?from=${encodeURIComponent(report.segment)}` : ''}`" class="text-series-1">▶ Watch</a>
            <Link :href="`/shows/${report.id}${report.segment ? `#seg-${report.segment}` : ''}`" class="text-ink-3 hover:text-ink">Read</Link>
        </div>

        <!-- around this place: watches, sea, air, ground, the local map -->
        <section class="mb-4 rounded-xl border border-line bg-panel p-4" aria-label="Around this place">
            <h2 class="mb-3 text-xs font-semibold tracking-wider text-ink-2 uppercase">Around {{ data.place.name }}</h2>
            <AroundPlace :around="data.around" :name="data.place.name" :lat="data.place.lat" :lon="data.place.lon" />
        </section>

        <div class="grid gap-4 lg:grid-cols-3">
            <!-- now -->
            <div class="grid content-start gap-3">
                <PlaceWeather :place="data.place" />
                <div class="rounded-lg border border-line p-3 text-sm">
                    <div><span class="text-ink-3">Time:</span> <b class="tabular">{{ clock(now, data.place.timezone) }}</b>
                        · {{ utcLabel(data.place.clock.offset) }}<span v-if="hereStub"> · {{ relativeTo(data.place, hereStub) }}</span></div>
                    <div class="text-ink-3">{{ data.place.clock.next ? nextChange(data.place, null) : 'No daylight-saving changes here' }}</div>
                    <div v-if="data.place.air?.aqi != null" class="text-ink-3">Air quality (US AQI): <b class="text-ink-2">{{ data.place.air.aqi }}</b>
                        <span v-if="data.place.air.uv != null"> · UV {{ Math.round(data.place.air.uv) }}</span></div>
                </div>
                <div v-if="data.forecast" class="grid grid-cols-3 gap-2">
                    <div v-for="d in data.forecast.daily.slice(0, 6)" :key="d.t" class="rounded-lg border border-line p-2 text-center">
                        <div class="text-xs text-ink-3">{{ day(d.t, data.place.timezone).slice(0, 3) }}</div>
                        <div class="text-2xl" :title="weatherLabel(d.code).label">{{ weatherLabel(d.code).icon }}</div>
                        <div class="text-sm tabular">{{ Math.round(d.min) }}–{{ Math.round(d.max) }}°</div>
                        <div class="text-xs text-ink-3">wind {{ Math.round(d.wind_max) }} kt<span v-if="d.rain != null"> · {{ d.rain }}%</span></div>
                    </div>
                </div>
            </div>
            <div class="grid content-start gap-4 lg:col-span-2">
                <Card v-if="data.warnings.length" title="Official warnings"><WarningList :items="data.warnings" /></Card>
                <Card title="Wind · next 24 h (kt)" v-if="data.forecast">
                    <WindChart :hours="data.forecast.hourly" :timezone="data.place.timezone" :kite-band="isHere" :height="200" />
                </Card>
            </div>

            <Card v-if="data.stories.naming.length || data.stories.in_country.length" title="Stories" :note="`naming ${data.place.name}, then the biggest in ${data.stories.country === 'United States of America' ? 'the United States' : data.stories.country}`" class="lg:col-span-2" href="/stories">
                <ul class="space-y-2">
                    <li v-for="s in data.stories.naming" :key="s.id" class="flex items-baseline gap-2"><StoryStatus :status="s.status" :update="s.update" />
                        <Link :href="`/stories/${s.id}`" class="font-medium hover:text-series-1">{{ s.title }}</Link><span class="text-xs text-ink-3">{{ s.sources }} outlets</span></li>
                </ul>
                <div v-if="data.stories.in_country.length" class="mt-3 border-t border-line/60 pt-2">
                    <div class="mb-1 text-xs text-ink-3">Elsewhere in {{ data.stories.country === 'United States of America' ? 'the United States' : data.stories.country }}
                        · <Link :href="`/stories?country=${encodeURIComponent(data.stories.country ?? '')}`" class="text-series-1">all</Link></div>
                    <ul class="space-y-1 text-sm">
                        <li v-for="s in data.stories.in_country" :key="s.id" class="flex items-baseline gap-2"><StoryStatus :status="s.status" :update="s.update" />
                            <Link :href="`/stories/${s.id}`" class="hover:text-series-1">{{ s.title }}</Link></li>
                    </ul>
                </div>
            </Card>
            <!-- the places batch: what is coming up there, and its own local news -->
            <Card v-if="comingUp" title="Coming up" note="recurring events (Wikidata, the Wikivoyage guide), holidays, travel" class="lg:col-span-1">
                <ul class="space-y-1.5 text-sm">
                    <li v-if="hap?.travel" class="text-warning">✈ {{ hap.travel.text }}</li>
                    <li v-if="hap?.holiday">🎉 <b>{{ hap.holiday.name }}</b><span v-if="hap.holiday.local && hap.holiday.local !== hap.holiday.name" class="text-ink-3"> · {{ hap.holiday.local }}</span>
                        <span class="text-xs text-ink-3"> · {{ longDate(hap.holiday.date) }} · public holiday</span></li>
                    <li v-for="e in hap?.events ?? []" :key="`${e.source}-${e.name}`">
                        <a v-if="e.url" :href="e.url" target="_blank" class="hover:text-series-1">{{ e.name }}</a><span v-else>{{ e.name }}</span>
                        <span class="text-xs text-ink-3"> · {{ e.date ? longDate(e.date) : (e.approx ? `usually ${e.when_short}` : e.when_short) }} · {{ e.source === 'wikidata' ? 'Wikidata' : 'Wikivoyage' }}</span></li>
                </ul>
                <p v-if="hap?.guide" class="mt-3 border-t border-line/60 pt-2 text-sm text-ink-2">
                    <span class="text-xs tracking-wider text-ink-3 uppercase">{{ hap.guide.label }} · {{ hap.guide.heading }}</span><br />{{ hap.guide.text }}
                    <a :href="hap.guide.url" target="_blank" class="text-xs text-series-1">Wikivoyage →</a></p>
            </Card>
            <Card v-if="hap?.headlines.length" title="Local news" note="its own news search and Wikipedia's Current events · signals, not checked" class="lg:col-span-2">
                <ul class="space-y-2">
                    <li v-for="(h, i) in hap.headlines" :key="i" class="text-sm">
                        <a :href="h.url ?? '#'" target="_blank" class="hover:text-series-1">{{ h.title }}</a>
                        <span class="text-xs text-ink-3"> · {{ h.outlet ?? h.source }} · {{ relative(h.at) }}</span>
                    </li>
                </ul>
            </Card>
            <Card title="In the news" :note="`last 7 days · headlines naming ${data.place.name}${data.place.hub ? ' or ' + data.place.hub.name : ''}`" class="lg:col-span-2">
                <ul v-if="data.news.length" class="space-y-2">
                    <li v-for="h in data.news" :key="h.id" class="text-sm">
                        <KindBadge :kind="h.category ?? 'news'" class="mr-2" />
                        <a :href="h.url ?? '#'" target="_blank" class="hover:text-series-1">{{ h.title }}</a>
                        <span class="text-xs text-ink-3"> · {{ h.source }}<span v-if="h.at"> · {{ relative(h.at) }}</span></span>
                    </li>
                </ul>
                <p v-else class="text-sm text-ink-3">Nothing in the news naming this place this week.</p>
            </Card>
            <div class="grid content-start gap-4">
                <Card title="Quakes & disasters within 500 km" note="last 7 days">
                    <div v-if="data.nearby.length" class="space-y-1">
                        <div v-for="e in data.nearby" :key="e.id"><HazardList :items="[e]" /><div class="-mt-1 mb-1 text-xs text-ink-3">{{ e.km }} km away</div></div>
                    </div>
                    <p v-else class="text-sm text-ink-3">🟢 None.</p>
                </Card>
                <Card title="Internet in this country" note="disruptions, last 7 days">
                    <ul v-if="data.internet.length" class="space-y-1 text-sm">
                        <li v-for="(o, i) in data.internet" :key="i">{{ o.title }} <span class="text-xs text-ink-3">· {{ relative(o.at) }}<span v-if="o.hours"> · {{ o.hours }} h</span></span></li>
                    </ul>
                    <p v-else class="text-sm text-ink-3">🟢 No disruptions.</p>
                </Card>
                <Card v-if="data.claims.length" title="Claims mentioning it" note="unverified">
                    <ul class="space-y-1.5 text-sm"><li v-for="c in data.claims" :key="c.id">{{ c.text }}
                        <span class="text-xs text-ink-3">· {{ c.news }} news / {{ c.social }} social</span></li></ul>
                </Card>
            </div>

            <Card v-if="data.place.webcams.length" title="Live cameras" class="lg:col-span-3" note="public road cameras, refresh every minute">
                <WebcamGrid :cams="data.place.webcams" />
            </Card>
        </div>
    </AppLayout>
</template>
