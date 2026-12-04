<script setup lang="ts">
/**
 * The backdrop library on one page: for looking at it, for checking it after a change, and for choosing.
 * It needs no data from the server: give it a route (for instance /admin/backdrops) and it works.
 *
 *   Try it     one backdrop, large, with every input the Broadcast gives it: place, edition, season, weather, the
 *              date and today's events. Under it: what is up and why. It also shows what the chooser would pick for
 *              a speaker and a list of topics, so a label can be tested against TOPIC_ALIASES before going on air.
 *   Places     every place in the three editions
 *   Weather    every place in every kind of weather
 *   Calendar   every prop on a day it is up: found by walking the year, so a new entry in DECORATIONS shows up here
 *              by itself (a prop matched by name needs a sample name in SAMPLE_EVENTS below)
 *
 * ?sheet=try|places|weather|calendar opens on one sheet (for screenshots); the Try inputs are also read from the
 * address: ?place=farm&edition=morning&season=winter&weather=snow&date=2026-12-24&events=Diwali
 *
 * Everything is drawn live by Backdrop.vue: this page has no pictures of its own, so it cannot go out of date.
 */
import { computed, ref } from 'vue';
import Backdrop from '@/components/ww/Backdrop.vue';
import { chooseBackdrop, DECORATIONS, decorationsFor, misses, PLACES, TOPICS, topicOf, type Decoration, type Weather } from '@/lib/backdrops';

const query = new URLSearchParams(typeof location !== 'undefined' ? location.search : '');
const SHEETS = ['try', 'places', 'weather', 'calendar'] as const;
const sheet = ref<(typeof SHEETS)[number]>((SHEETS as readonly string[]).includes(query.get('sheet') ?? '') ? (query.get('sheet') as (typeof SHEETS)[number]) : 'try');
const EDITIONS = ['morning', 'midday', 'evening'];
const SEASONS = ['winter', 'spring', 'summer', 'autumn'];
const WEATHERS: Weather[] = ['clear', 'cloud', 'rain', 'storm', 'snow', 'fog', 'wind'];
const REGIONS = ['mx', 'us'];
const seasonOf = (date: string) => { const m = new Date(`${date}T12:00:00Z`).getUTCMonth(); return m === 11 || m <= 1 ? 'winter' : m <= 4 ? 'spring' : m <= 7 ? 'summer' : 'autumn'; };

/** A name to stand for each prop that is matched by name (the app's calendar will have its own spelling: test it in Try). */
const SAMPLE_EVENTS: Record<string, string> = {
    'lunar-new-year': 'Lunar New Year', 'mid-autumn': 'Mid-Autumn Festival', 'ramadan-eid': 'Eid al-Fitr', vesak: 'Vesak', 'festival-of-lights': 'Diwali', easter: 'Easter Sunday',
    nowruz: 'Nowruz', harvest: 'Harvest festival', 'mothers-day': "Mother's Day", remembrance: 'Remembrance Day', carnival: 'Carnival', pride: 'Pride', telescope: 'Perseid meteor shower',
};

// --- Try it ---------------------------------------------------------------------------------------------------
const today = new Date().toISOString().slice(0, 10);
const t = ref({
    place: query.get('place') ?? 'studio', edition: query.get('edition') ?? 'midday', season: query.get('season') ?? '', weather: (query.get('weather') ?? 'clear') as Weather,
    date: query.get('date') ?? today, events: query.get('events') ?? '', heavy: query.has('heavy'), speaker: query.get('speaker') ?? 'americas', topics: query.get('topics') ?? '',
});
const tSeason = computed(() => t.value.season || seasonOf(t.value.date));
const tEvents = computed(() => t.value.events.split(',').map((x) => x.trim()).filter(Boolean));
const tPlace = computed(() => PLACES[t.value.place] ?? PLACES.studio);
const tProps = computed(() => decorationsFor(tPlace.value, { date: t.value.date, edition: t.value.edition, regions: REGIONS, heavy: t.value.heavy, weather: t.value.weather, events: tEvents.value }));
const why = (d: Decoration) => (d.weather ? `the weather is ${t.value.weather}` : d.editions && !d.on && !d.match ? `the ${t.value.edition} edition` : d.match && tEvents.value.some((e) => d.match!.test(e)) ? `today's event "${tEvents.value.find((e) => d.match!.test(e))}"` : `the date, ${t.value.date}`);
// the chooser, for a speaker and topics
const tTopics = computed(() => t.value.topics.split(',').map((x) => x.trim()).filter(Boolean));
const pick = computed(() => {
    const before = misses.length;
    const c = chooseBackdrop({ speaker: t.value.speaker, topics: tTopics.value, heavy: t.value.heavy, localWeather: t.value.weather });
    const missed = misses.length > before;
    if (missed) misses.pop();   // trying things here is not a miss on air
    return { ...c, missed, read: tTopics.value.map((x) => `${x} → ${topicOf(x) ?? 'not known'}`) };
});

// --- the sheets -----------------------------------------------------------------------------------------------
interface Cell { label: string; note?: string; props: { place: string; edition: string; season: string; weather?: Weather; decorations?: Decoration[] } }
const placeCells = computed<Cell[]>(() => Object.values(PLACES).flatMap((p) => EDITIONS.map((e) => ({ label: `${p.label} · ${e}`, note: [p.topics.join(', '), p.desks.length ? `home of: ${p.desks.join(', ')}` : ''].filter(Boolean).join(' · '), props: { place: p.key, edition: e, season: 'summer' } }))));
const weatherCells = computed<Cell[]>(() => Object.values(PLACES).filter((p) => p.setting === 'outdoor' || p.window).flatMap((p) => WEATHERS.filter((w) => w !== 'clear').map((w) => ({ label: `${p.label} · ${w}`, props: { place: p.key, edition: 'midday', season: w === 'snow' ? 'winter' : 'autumn', weather: w } }))));
/** Each prop on a day it is up: the first day of this year its date rule holds, or its sample event, in an edition and weather it allows. */
const calendarCells = computed<Cell[]>(() => {
    const year = new Date().getUTCFullYear();
    const out: Cell[] = [];
    for (const d of DECORATIONS) {
        const edition = d.editions?.[0] ?? 'midday';
        const weather: Weather = d.weather?.[0] ?? 'clear';
        let date: string | null = null;
        if (d.on) for (let i = 0; i < 366 && !date; i++) { const day = new Date(Date.UTC(year, 0, 1 + i)); if (d.on(day.getUTCMonth() + 1, day.getUTCDate(), day.getUTCFullYear())) date = day.toISOString().slice(0, 10); }
        const event = !date && d.match ? SAMPLE_EVENTS[d.key] : undefined;
        if (!date && d.match && !event) continue;
        date ??= `${year}-05-20`;
        const up = decorationsFor(PLACES.studio, { date, edition, regions: d.regions ?? REGIONS, weather, events: event ? [event] : [] });
        out.push({ label: d.label, note: `${event ?? (d.on ? date : d.weather ? `weather: ${weather}` : `${edition} edition`)}${d.regions ? ` · ${d.regions.join(', ')}` : ''} · ${d.kind}${up.length > 1 ? ` · with ${up.filter((x) => x.key !== d.key).map((x) => x.label.toLowerCase()).join(', ')}` : ''}`,
            props: { place: 'studio', edition, season: seasonOf(date), weather, decorations: up } });
    }
    return out;
});
const cells = computed(() => (sheet.value === 'places' ? placeCells.value : sheet.value === 'weather' ? weatherCells.value : sheet.value === 'calendar' ? calendarCells.value : []));
</script>

<template>
    <div class="gallery">
        <header>
            <h1>Backdrops</h1>
            <nav><button v-for="s in SHEETS" :key="s" :class="{ on: sheet === s }" @click="sheet = s">{{ s === 'try' ? 'Try it' : s[0].toUpperCase() + s.slice(1) }}</button></nav>
            <span class="count">{{ Object.keys(PLACES).length }} places · {{ DECORATIONS.length }} props · {{ TOPICS.length }} topics</span>
        </header>

        <section v-if="sheet === 'try'" class="try">
            <div class="frame big"><Backdrop :place="tPlace.key" :edition="t.edition" :season="tSeason" :weather="t.weather" :decorations="tProps" :calm="t.heavy" /></div>
            <div class="panel">
                <label>Place<select v-model="t.place"><option v-for="p in Object.values(PLACES)" :key="p.key" :value="p.key">{{ p.label }}</option></select></label>
                <label>Edition<select v-model="t.edition"><option v-for="e in EDITIONS" :key="e">{{ e }}</option></select></label>
                <label>Weather<select v-model="t.weather"><option v-for="w in WEATHERS" :key="w">{{ w }}</option></select></label>
                <label>Date<input v-model="t.date" type="date" /></label>
                <label>Season<select v-model="t.season"><option value="">from the date ({{ seasonOf(t.date) }})</option><option v-for="s in SEASONS" :key="s">{{ s }}</option></select></label>
                <label>Today's events<input v-model="t.events" placeholder="Diwali, Perseid meteor shower" /></label>
                <label class="check"><input v-model="t.heavy" type="checkbox" /> Heavy news</label>
                <div class="result">
                    <b>Up now</b>
                    <p v-if="!tPlace.slots || !Object.keys(tPlace.slots).length">This place has no slots for props.</p>
                    <p v-else-if="!tProps.length">Nothing.</p>
                    <ul v-else><li v-for="d in tProps" :key="d.key">{{ d.label }} <i>{{ d.kind }}: {{ why(d) }}</i></li></ul>
                </div>
                <hr />
                <label>Speaker<input v-model="t.speaker" placeholder="anchor, world, science…" /></label>
                <label>Story topics<input v-model="t.topics" placeholder="supply, food prices" /></label>
                <div class="result">
                    <b>The chooser picks</b>
                    <p>{{ pick.place.label }} <i>{{ { asked: 'asked for', topic: 'from the topics', desk: "the speaker's home desk", studio: 'the fallback' }[pick.why] }}{{ pick.missed ? ' · this would be recorded as a miss' : '' }}</i></p>
                    <ul v-if="pick.read.length"><li v-for="r in pick.read" :key="r"><i>{{ r }}</i></li></ul>
                    <button class="use" @click="t.place = pick.place.key">Show it</button>
                </div>
            </div>
        </section>

        <section v-else class="grid" :class="sheet">
            <figure v-for="c in cells" :key="c.label + (c.note ?? '')">
                <div class="frame"><Backdrop v-bind="c.props" /></div>
                <figcaption><b>{{ c.label }}</b><span v-if="c.note">{{ c.note }}</span></figcaption>
            </figure>
        </section>
    </div>
</template>

<style scoped>
.gallery { min-height: 100vh; padding: 20px 24px 40px; background: #0d0f16; color: #e8e9ee; font-size: 15px; --accent: #f2994a; }
header { display: flex; align-items: center; gap: 20px; margin-bottom: 18px; flex-wrap: wrap; }
h1 { margin: 0; font-size: 22px; font-weight: 700; }
nav { display: flex; gap: 6px; }
button { padding: 6px 14px; border-radius: 8px; border: 1px solid #2c3142; background: #171a25; color: #c3c6d2; font: inherit; cursor: pointer; }
button.on { background: var(--accent); border-color: var(--accent); color: #111; font-weight: 600; }
.count { margin-left: auto; color: #8a8fa3; }
.frame { position: relative; aspect-ratio: 16 / 9; overflow: hidden; border-radius: 10px; background: #070a16; contain: layout paint; }
.grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
.grid.weather { grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 10px; }
figure { margin: 0; }
figcaption { display: flex; flex-direction: column; gap: 2px; padding: 7px 2px 4px; }
figcaption span { color: #8a8fa3; font-size: 13px; }
.try { display: grid; grid-template-columns: minmax(0, 1fr) 330px; gap: 20px; align-items: start; }
.panel { display: flex; flex-direction: column; gap: 10px; }
label { display: flex; flex-direction: column; gap: 4px; color: #8a8fa3; font-size: 13px; }
label.check { flex-direction: row; align-items: center; gap: 8px; color: #e8e9ee; font-size: 15px; }
select, input:not([type='checkbox']) { padding: 7px 9px; border-radius: 8px; border: 1px solid #2c3142; background: #171a25; color: #e8e9ee; font: inherit; }
.result { padding: 10px 12px; border-radius: 10px; background: #171a25; }
.result p, .result ul { margin: 6px 0 0; padding: 0; list-style: none; }
.result li { margin-top: 4px; }
.result i { display: block; color: #8a8fa3; font-style: normal; font-size: 13px; }
.use { margin-top: 10px; }
hr { width: 100%; border: 0; border-top: 1px solid #2c3142; margin: 4px 0; }
@media (max-width: 1000px) { .try { grid-template-columns: 1fr; } .grid, .grid.weather { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
