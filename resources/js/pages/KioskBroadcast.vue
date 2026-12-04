<script setup lang="ts">
/**
 * The Broadcast kiosk: plays the newest edition (anchor + reporters, each line in their own voice). The words are
 * the programme: they run in the captions band. The picture above is supplemental: each line carries a few visuals
 * (a photo, a map of where it happened, the place, the data) shown in turn AS THE LINE IS SPOKEN: they follow the
 * voice, so they can never run ahead of it, and the next line starts only when the voice has finished.
 * Afterwards it counts down to a replay, and switches to a new edition as soon as one is ready.
 * ?id= plays a past edition. Keys: M mute · → next segment · ← previous · R restart · E editions.
 *
 * Two pages use it. The SCREEN (/screens/broadcast, and /kiosk/broadcast, which the recorder opens): the newest news
 * edition, on a loop, no way out. A SHOW'S PAGE (/shows/{id}/watch, ShowsController::watch): one edition of any show
 * (`show` says which), with a way back to the list (`back`), and two more addresses:
 *   ?from={segment key}  start at that segment (the read view's "Watch from here")
 *   ?then={id}           when this show ends, a two-second title card with the next show's title (`thenShow`), then
 *                        that show (`then`) in the same page: The Grand Tour is /shows/{roundsId}/watch?then={longWayId}.
 *                        With ?record=1 the line numbers carry on across both ("WW-LINE n" counts from the first
 *                        show's first line), "WW-NEXT id t" marks the card, and "WW-END" comes once, after the last.
 * Only the news ends with the small print and the staff; any other show ends at once (a short show with half a minute
 * of credits would be mostly credits).
 *
 * THE SCREEN. Top to bottom: the bar (station, the rundown of segments, a live/replay dot, the clock), the stage, the
 * lower third (who is speaking, what about, where and when), the captions, the ticker. Behind it all is the set
 * (BroadcastSet): one landscape lit by the edition and dressed by the season.
 *
 * On the stage there are two places to stand: the anchor's, on the left, and the guest's, on the right. Nobody is in
 * a box: they stand in front of the set and of the panel, and their shoulders go down behind the lower third. The
 * shot decides who is there, how big, and where the picture goes:
 *
 *   desk       the anchor, large, the picture over her shoulder (the opening, the headlines, the close)
 *   two        a toss: the anchor and the reporter she hands over to, the segment's name on the wall between them
 *   report     a reporter beside the story's picture
 *   presenter  the presenter, larger, beside a board of data (weather, markets, planet vitals, calendar)
 *   full       the picture alone, edge to edge, the reporter a round inset on the lower third: a story's first photo
 *              (or any visual the producer marks `full: true`), and only once that photo has really loaded
 *
 * The Rounds and The Long Way Round (and The Rounds when it plays inside the news) have their own shot, `travel`: no
 * anchor; the picture is a map that travels from place to place (TravelStage, lib/travel.ts), with a webcam, the
 * reading, the days, a list or a card coming and going over it as the line is said; the presenter stands on the
 * right and slides out and back in between two places when the presenter changes (or, for one presenter, the leg).
 * Every place starts and ends on the map, and the player waits between two places while the map travels.
 *
 * Checking a shot: ?line=N starts at line N; &at=0.5 holds it there, half-way through (so the second of two visuals
 * can be looked at); &set=morning|midday|evening and &season=winter|spring|summer|autumn try another set;
 * &place=farm, &weather=rain, &date=2026-12-24 and &events=Diwali try a backdrop, its weather and a day's props.
 */
import { Head, router, usePage, usePoll } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, shallowRef, watch } from 'vue';
import { useIdleCursor } from '@/composables/useIdleCursor';
import { brandOverride, useNewsroom, wordParts } from '@/composables/useNewsroom';
import { useNow } from '@/composables/useNow';
import ReporterFace from '@/components/reporter/reporter-face.vue';
import Backdrop from '@/components/ww/Backdrop.vue';
import BroadcastStage from '@/components/ww/BroadcastStage.vue';
import BroadcastPicture from '@/components/ww/BroadcastVisual.vue';
import EditionGlyph from '@/components/ww/EditionGlyph.vue';
import { chooseBackdrop, decorationsFor, weatherOf, reportMisses } from '@/lib/backdrops';
import type { Weather } from '@/lib/backdrops';
import StudioWide from '@/components/ww/StudioWide.vue';
import TravelStage from '@/components/ww/TravelStage.vue';
import { camUrl, phaseAt, SLIDE_OUT, travelMs, viewOf } from '@/lib/travel';
import type { Phase, Pin, Stop } from '@/lib/travel';
import { bind, captionPages, dressed, followVoice, HEAVY, known, lookOf, moodAt, moodOfText, spokenWeight } from '@/lib/reporters';
import type { FaceHandle, FaceMember, Look, Mood } from '@/lib/reporters';
import { clock } from '@/lib/format';
import type { BroadcastEdition, BroadcastLine, BroadcastSegment, BroadcastVisual, NarrationSettings } from '@/types/ww';

interface EditionRef { id: number; edition: string; date: string; seconds: number }
const { name: newsroomName } = useNewsroom();
const props = defineProps<{ broadcast: BroadcastEdition | null; next: { name: string; at: string }; narrationSettings: NarrationSettings; tz: string;
    pinned: number | null; editions: EditionRef[]; places?: BroadcastEdition[];
    /** the pause control (button and space bar): on a show's web page only, never recording, never on the unattended screen */
    pausable?: boolean;
    /** only on a show's page (/shows/{id}/watch): which show, the list to go back to, and what plays after it (?then=) */
    show?: { key: string; title: string; short: string } | null; back?: string; then?: BroadcastEdition | null; thenShow?: { title: string; short: string } | null;
    /** the page saved as a file (php artisan shows:export): no polling, no reports home, no other editions */
    staticSite?: boolean }>();
// new editions arrive by polling; never while recording (a deploy changes the asset version, and Inertia answers a
// poll with a full reload, which restarted the programme mid-recording)
usePoll(120_000, { only: ['broadcast', 'next', 'narrationSettings', 'editions', 'places'] }, { autoStart: new URLSearchParams(location.search).get('record') !== '1' && !props.staticSite });
const now = useNow();
const cursorIdle = useIdleCursor(3000);
const REPLAY_MIN = 20;
const query = new URLSearchParams(typeof location !== 'undefined' ? location.search : '');
// ?record=1: for the video recorder (recorder/): silent, no buttons or start card, every picture pre-loaded, and each
// line's start logged to the console ("WW-LINE i t"), so the recorder can lay each voice file in at the exact moment
const RECORD = query.get('record') === '1';
const HOLD = query.has('at') ? Math.min(0.999, Math.max(0, Number(query.get('at')) || 0)) : null;   // ?at=: stay on one line, at this point in it
const FROM = query.get('from');   // ?from=: start at this segment (by its key)
// Pause (someone walks in while it plays): only where the page says so (a show's web page, or the screen with ?pause=1),
// never in a recording; an unattended kiosk has no control that could stop it
const PAUSABLE = !!props.pausable && !RECORD;

const ed = ref<BroadcastEdition | null>(props.broadcast);   // the edition on air (a newer one waits until this one ends)
// the news has editions, a voiced clock, the small print and the staff; other shows (The Rounds alone, The Long Way
// Round, On the Hour) have none of these
const isNews = computed(() => (ed.value?.show ?? 'news') === 'news');
// the news set (the desk, the anchor's seat): the news, and a special (shows:special), which is written like one
const deskShow = computed(() => isNews.value || ed.value?.show === 'special');
// ?then=: the show after this one, once (`chained` once it has started; a replay goes back to the first)
const firstEd = ref<BroadcastEdition | null>(props.broadcast);
const chained = ref(false);
const card = ref<string | null>(null);   // the title card between two shows
let lineBase = 0;                        // record mode: the line numbers of the second show carry on from the first's
// Places: after the news (before the anchor's goodbye), a short report from each Regular, when it's on (remembered per
// browser; ?places=0|1 overrides). Never while recording yet: the recorder lays the voice in by the news edition's lines.
const placesOn = ref(RECORD ? false : query.get('places') !== null ? query.get('places') !== '0' : localStorage.getItem('ww-places') !== 'off');
function togglePlaces() { placesOn.value = !placesOn.value; localStorage.setItem('ww-places', placesOn.value ? 'on' : 'off'); }
const placesEd = computed(() => props.places?.find((p) => p.parent_id === ed.value?.id) ?? null);
// The real time, said by the anchor right after the greeting and date (voiced when it plays: see prepareClock).
const clockLine = ref<BroadcastLine | null>(null);
const segs = computed<BroadcastSegment[]>(() => {
    let main = ed.value?.segments ?? [];
    if (clockLine.value && main[0]?.key === 'open' && main[0].lines.length) {
        main = [{ ...main[0], lines: [main[0].lines[0], clockLine.value, ...main[0].lines.slice(1)] }, ...main.slice(1)];
    }
    if (!placesOn.value || !placesEd.value?.segments?.length) return main;
    const at = main.findIndex((s) => s.key === 'close');
    return at < 0 ? [...main, ...placesEd.value.segments] : [...main.slice(0, at), ...placesEd.value.segments, ...main.slice(at)];
});
const flat = computed(() => segs.value.flatMap((s, si) => s.lines.map((l, li) => ({ ...l, si, li }))));
const pos = ref(-1);                     // index in flat; -1 = not started / ended
const ended = ref(false);
const replayAt = ref(0);
const line = computed(() => flat.value[pos.value] ?? null);
const progressInLine = ref(0);   // 0..1 through the current line
const finished = ref(false);     // the last line has been said (a recording rests on the last picture)

// --- the travelling map (The Rounds, The Long Way Round): see lib/travel.ts ------------------------------------
// a show is "on the road" when its lines carry stops; the news never is, but The Rounds spliced into it are, line by line
const travelShow = computed(() => !isNews.value && flat.value.some((l) => l.stop));
const travelOn = computed(() => travelShow.value || !!line.value?.stop);
/** the visits: lines in a row with the same stop */
const visits = computed(() => {
    const out: { stop: Stop; first: number; last: number }[] = [];
    flat.value.forEach((l, i) => {
        if (!l.stop) return;
        const v = out[out.length - 1];
        if (v && v.stop.key === l.stop.key && v.last === i - 1) v.last = i;
        else out.push({ stop: l.stop, first: i, last: i });
    });
    return out;
});
const visitOf = (i: number) => visits.value.findIndex((v) => i >= v.first && i <= v.last);
const onRoad = (s?: Stop | null) => !!s && (s.kind === 'place' || s.kind === 'group');
/** every place of the show, in order (each once) */
const pinsOf = (vs: { stop: Stop }[]) => vs.filter((v) => onRoad(v.stop)).flatMap((v) => v.stop.pins);
const uniq = (ps: Pin[]) => ps.filter((p, k) => ps.findIndex((q) => q.lat === p.lat && q.lon === p.lon) === k);
const route = computed(() => uniq(pinsOf(visits.value)));
// between two places: the map already on its way to the next (`leaving`), the presenter out if they change (`stepOut`)
const leaving = ref(false);
const stepOut = ref(false);
const panelAspect = () => (window.innerWidth * 0.67) / Math.max(1, window.innerHeight * 0.57);
/** After line i: how long to wait before the next (ms), and whether the map travels and the presenter steps out. */
function gapAfter(i: number): { ms: number; travel: boolean; out: boolean } {
    const a = flat.value[i], b = flat.value[i + 1];
    if (!a?.stop || !b?.stop || a.stop.key === b.stop.key) return { ms: 600, travel: false, out: false };
    const ms = travelMs(viewOf(a.stop, route.value, panelAspect(), false), viewOf(b.stop, route.value, panelAspect(), false));
    const out = a.speaker !== b.speaker || (!!a.stop.group && !!b.stop.group && a.stop.group !== b.stop.group);
    return { ms: Math.max(600, ms, out ? SLIDE_OUT + 150 : 0), travel: true, out };
}
// the title card between two shows (?then=), when both are on the road: over the map, which travels on to the next show
const thenRoute = computed(() => uniq((props.then?.segments ?? []).flatMap((sg) => sg.lines).filter((l) => onRoad(l.stop)).flatMap((l) => l.stop!.pins)));
const travelCard = computed(() => travelShow.value && !!props.then?.segments?.some((sg) => sg.lines.some((l) => l.stop)));
const stageIndex = computed(() => (leaving.value ? pos.value + 1 : pos.value >= 0 ? pos.value : finished.value ? flat.value.length - 1 : 0));
const stageStop = computed<Stop | null>(() => {
    if (card.value) return { key: 'card', kind: 'overview', eyebrow: 'Next', title: card.value, pins: [] };
    return flat.value[stageIndex.value]?.stop ?? null;
});
const stageRoute = computed(() => (card.value ? thenRoute.value : route.value));
const stageTrail = computed(() => {
    if (card.value) return [];
    const vi = visitOf(stageIndex.value);
    return uniq(pinsOf(visits.value.slice(0, vi < 0 ? visits.value.length : vi + (finished.value ? 1 : 0))));
});
const stageCount = computed(() => {
    const vi = visitOf(stageIndex.value), v = visits.value[vi];
    if (!v || !onRoad(v.stop) || card.value) return { n: 0, of: 0 };
    const road = visits.value.filter((x) => onRoad(x.stop));
    return { n: road.indexOf(v) + 1, of: road.length };
});
const stagePhase = computed<Phase>(() => {
    if (card.value) return 'card';
    if (finished.value) return flat.value.at(-1)?.stop?.title ? 'card' : 'map';
    const l = line.value;
    if (!l?.stop || leaving.value || curtain.value) return 'map';
    const v = visits.value[visitOf(pos.value)];
    const more = pos.value < flat.value.length - 1 || (!!props.then && !chained.value);   // the very end rests on its card
    return phaseAt(l.text, l.seconds, l.cues, progressInLine.value * l.seconds, v?.first === pos.value, v?.last === pos.value && more,
        l.stop.kind === 'overview' || l.stop.kind === 'leg');
});

// --- the captions: every word of the line, a page at a time, in step with the voice ------------------------
// A page is what fits in two lines of the band on THIS screen (measured, so a narrower kiosk gets shorter pages
// instead of a cut-off sentence).
const capMax = ref(130);
function measure() {
    const font = window.innerHeight * 0.041;                                  // .cap-text: 4.1vh
    const width = window.innerWidth * 0.94 - window.innerHeight * 0.07;       // the band, less the page marks
    capMax.value = Math.max(60, Math.floor((width / (font * 0.5)) * 2 * 0.86));
    fitHead();
}
const pages = computed(() => captionPages(line.value?.text ?? '', capMax.value));
const pageIndex = computed(() => {
    // pages turn by how long each takes to SAY, not to read (numbers are short on screen and long aloud)
    const weights = pages.value.map(spokenWeight);
    const total = weights.reduce((n, w) => n + w, 0) || 1;
    let at = 0;
    for (let i = 0; i < pages.value.length; i++) { at += weights[i]; if (progressInLine.value * total < at) return i; }
    return Math.max(0, pages.value.length - 1);
});
const caption = computed(() => pages.value[pageIndex.value] ?? '');

let tick: ReturnType<typeof setInterval> | undefined;
const seg = computed(() => (line.value ? segs.value[line.value.si] : ended.value || finished.value ? segs.value.at(-1) : segs.value[0]) ?? null);
// the line's visuals, shown in turn as it is spoken (older editions: the segment's one visual)
const visuals = computed<BroadcastVisual[]>(() => (line.value?.visuals?.length ? line.value.visuals : seg.value ? [seg.value.visual] : []));
const vIndex = computed(() => Math.min(visuals.value.length - 1, Math.floor(progressInLine.value * visuals.value.length)));
const visual = computed<BroadcastVisual | null>(() => visuals.value[vIndex.value] ?? null);
const chyron = computed(() => line.value?.chyron ?? seg.value?.title ?? '');
const nextLine = computed(() => flat.value[pos.value + 1] ?? null);
const kicker = computed(() => { const [place, ...rest] = (line.value?.kicker ?? '').split(' · '); return place ? { place, when: rest.join(' · ') } : null; });

// --- photos are fetched a line ahead, so a picture is there when its line starts and the full-screen shot is only
// used for a photo that has really arrived (and is wide and large enough to fill the screen) --------------------
const pics = reactive<Record<string, 'loading' | 'ok' | 'small' | 'bad'>>({});
function preload(i: number) {
    for (const l of [flat.value[i], flat.value[i + 1]]) for (const v of l?.visuals ?? []) {
        const url = v.image?.url as string | undefined;
        if (!url || pics[url]) continue;
        pics[url] = 'loading';
        const img = new Image();
        img.referrerPolicy = 'no-referrer';
        img.onload = () => (pics[url] = img.naturalWidth >= 640 && img.naturalWidth / Math.max(1, img.naturalHeight) >= 1.3 ? 'ok' : 'small');
        img.onerror = () => (pics[url] = 'bad');
        img.src = url;
    }
}
const fullNow = ref(false);   // decided when a visual starts, so the shot never changes half-way through a picture
function decideFull() {
    const l = line.value, v = visual.value;
    fullNow.value = !!l && !!v && l.speaker !== 'anchor' && v.type === 'image' && !v.caption && pics[v.image?.url ?? ''] === 'ok'
        && (v.full === true || (vIndex.value === 0 && !!l.story_id && visuals.value.length > 1));
}
watch([pos, vIndex], decideFull);
watch(() => pics[visual.value?.image?.url ?? ''], () => { if (HOLD !== null || (progressInLine.value * visuals.value.length) % 1 < 0.2) decideFull(); });

/** The shot (see the header). The anchor is always on the left; everyone else on the right. */
type Shot = 'desk' | 'two' | 'report' | 'presenter' | 'full' | 'travel';
const shot = computed<Shot>(() => {
    const l = line.value;
    if (travelOn.value) return 'travel';
    if (!l) return 'desk';
    const t = visual.value?.type ?? '';
    if (l.speaker === 'anchor') {
        const toss = (l.gestures ?? []).some(([, g]) => g === 'handOver') || t === 'brand';
        return toss && nextLine.value && nextLine.value.speaker !== 'anchor' ? 'two' : 'desk';
    }
    if (fullNow.value) return 'full';
    return ['weather', 'markets', 'vitals', 'tiles', 'calendar', 'hour', 'hour-item'].includes(t) ? 'presenter' : 'report';
});
// a cut, not a slide, in and out of the full-screen picture
const cutting = ref(false);
let cutTimer: ReturnType<typeof setTimeout> | undefined;
watch(shot, (to, from) => {
    if (to !== 'full' && from !== 'full') return;
    cutting.value = true;
    clearTimeout(cutTimer);
    cutTimer = setTimeout(() => (cutting.value = false), 450);
});

// the rundown in the top bar: the edition's segments, how far through each we are
// short names, so every segment fits the bar whole (the full title on hover)
const SHORT: Record<string, string> = { weather: 'Weather', space: 'Space', conditions: 'Conditions', markets: 'Markets', following: 'Following', 'desk-world': 'World',
    'desk-politics': 'Politics', 'desk-americas': 'Americas', 'desk-science': 'Science', 'desk-tech': 'Tech', 'desk-cyber': 'Cyber', other: 'Other news', numbers: 'Numbers', trends: 'Trending', still: 'Still', places: 'Your places' };
const rundown = computed(() => segs.value.map((s, si) => ({ si, key: s.key, title: s.title, short: SHORT[s.key] ?? s.title, place: s.place }))
    .filter((s) => s.key !== 'open' && s.key !== 'close' && !s.place));
function segProgress(si: number): number {
    const cur = line.value;
    if (ended.value) return 1;
    if (!cur || cur.si < si) return 0;
    if (cur.si > si) return 1;
    if (segs.value[si]?.key === 'places') {   // "Your places" runs through every place's report
        const last = segs.value.findLastIndex((s) => s.place);
        if (cur.si > last) return 1;
        return Math.min(1, (cur.si - si) / Math.max(1, last - si + 1));
    }
    const ls = segs.value[si].lines;
    const total = ls.reduce((n, l) => n + l.seconds, 0) || 1;
    return (ls.slice(0, cur.li).reduce((n, l) => n + l.seconds, 0) + progressInLine.value * cur.seconds) / total;
}

// the ticker: this edition's stories, then the markets (Bitcoin first)
const ticker = computed(() => {
    const segList = ed.value?.segments ?? [];
    const stories = [...new Set(segList.flatMap((sg) => sg.lines.filter((l) => l.story_id && l.chyron).map((l) => l.chyron!)))];
    const q = [...((segList.flatMap((sg) => sg.lines.flatMap((l) => l.visuals ?? [])).find((v) => v.type === 'markets')?.quotes ?? []) as { name: string; price: number; change_pct: number | null }[])];
    const b = q.findIndex((x) => /bitcoin|btc/i.test(x.name));
    if (b > 0) q.unshift(...q.splice(b, 1));
    const quotes = q.map((x) => ({ name: x.name, price: x.price >= 1000 ? Math.round(x.price).toLocaleString('en-US') : x.price.toFixed(2),
        dir: (x.change_pct ?? 0) > 0.004 ? 'up' : (x.change_pct ?? 0) < -0.004 ? 'down' : 'flat',
        change: `${(x.change_pct ?? 0) > 0.004 ? '▲ +' : (x.change_pct ?? 0) < -0.004 ? '▼ −' : '● '}${Math.abs(x.change_pct ?? 0).toFixed(1)}%` }));
    const chars = stories.join('').length + quotes.reduce((n, x) => n + x.name.length + x.price.length + 10, 0) + (stories.length + quotes.length) * 4;
    return { stories, quotes, any: stories.length + quotes.length > 0, seconds: Math.max(30, chars / 7) };
});

// the set changes with the edition (morning sunrise, bright midday, night) and the season (its colours and an accent)
const SEASON = (m: number, south = false) => { const n = south ? (m + 6) % 12 : m; return n === 11 || n <= 1 ? 'winter' : n <= 4 ? 'spring' : n <= 7 ? 'summer' : 'autumn'; };
const setName = computed(() => { const e = query.get('set') ?? ed.value?.edition ?? props.next?.name ?? 'evening'; return e === 'overnight' ? 'evening' : e; });   // overnight: the night set
// a special can be dressed for another day (`dressed`: the tour on a plain spring day, not under the Christmas lights)
const editionDate = computed(() => query.get('date') ?? ed.value?.dressed ?? ed.value?.date ?? new Date().toISOString().slice(0, 10));   // ?date=: try another day's props
// The season follows Here (the place the owner says they are), not a fixed place. In the tropics there are two seasons, wet and
// dry (north: wet May–October; south: November–April): wet looks like summer (lush), dry like spring (never snow or
// autumn leaves). Elsewhere the usual four, flipped south of the equator.
function seasonAt(month: number, lat: number | null | undefined): string {
    if (lat == null) lat = 40;   // no home place yet: a temperate north, where the calendar's seasons hold
    if (Math.abs(lat) < 23.5) {
        const wet = lat >= 0 ? month >= 4 && month <= 9 : month >= 10 || month <= 3;
        return wet ? 'summer' : 'spring';
    }
    return SEASON(month, lat < 0);
}
const hereLat = computed(() => (usePage().props as unknown as { hereLat?: number | null }).hereLat);
const season = computed(() => query.get('season') ?? seasonAt(new Date(editionDate.value).getUTCMonth(), hereLat.value));
const look = computed(() => `set-${setName.value} season-${season.value}`);

// --- the backdrop: the place behind whoever is speaking (lib/backdrops.ts chooses; Backdrop.vue draws) ------------
// The anchor's shots are always the studio. A reporter gets the place their line asks for (`place`), or the best
// one for the story's `topics`, or their desk's home, or the studio. The weather here comes from the edition's own
// weather report (a trusted feed); a place elsewhere has only the weather its line's tags give it.
const REGIONS = ['mx', 'us'];   // whose holidays the studio keeps
const localWeather = computed<Weather>(() => {
    const w = (ed.value?.segments ?? []).flatMap((sg) => sg.lines.flatMap((l) => l.visuals ?? [])).find((v) => v.type === 'weather')?.current;
    return w ? weatherOf(w.code, w.gust) : 'clear';
});
const heavy = computed(() => !!line.value && HEAVY.includes(faceMood.value));
// today's events by name: what the edition's own calendar card says is today. (The app's full holiday calendar
// knows more: pass its names for the edition's date here and the holidays that move will find their decorations.)
const todaysEvents = computed<string[]>(() => {
    const today = editionDate.value;
    const items = (ed.value?.segments ?? []).flatMap((sg) => sg.lines.flatMap((l) => l.visuals ?? [])).filter((v) => v.type === 'calendar').flatMap((v) => (v.items ?? []) as { name: string; date: string }[]);
    // the producer puts the full holiday and sky calendars' names for the edition's date on the opening line
    const named = (flat.value[0] as { events?: string[] } | undefined)?.events ?? [];
    return [...named, ...items.filter((c) => c.date === today).map((c) => c.name), ...(query.get('events')?.split(',') ?? [])];
});
const backdrop = computed(() => {
    // a show that has just ended (a recording resting on its last picture) keeps its last place behind it
    const l = (line.value ?? (finished.value && !isNews.value ? flat.value.at(-1) ?? null : null)) as (BroadcastLine & { place?: string; topics?: string[] }) | null;
    const anchors = !l || l.speaker === 'anchor';   // desk, toss, between editions
    const choice = chooseBackdrop({ speaker: anchors ? 'anchor' : l.speaker, place: query.get('place') ?? l?.place, topics: l?.topics, tags: l?.tags, heavy: heavy.value,
        localWeather: (query.get('weather') as Weather | null) ?? localWeather.value });
    return { ...choice, decorations: decorationsFor(choice.place, { date: editionDate.value, edition: setName.value, regions: REGIONS, heavy: heavy.value, weather: choice.weather, events: todaysEvents.value }) };
});
const live = computed(() => !props.pinned && !!ed.value && Date.now() - Date.parse(ed.value.produced) < 3 * 3600_000);

// --- sound: same rules as the Live kiosk (shared mute, admin "unmute every kiosk", quiet hours) -------------
const player = typeof Audio !== 'undefined' ? new Audio() : null;
// the Broadcast's own sound setting (on unless turned off here); the Live kiosk keeps its own
const mutedAt = ref(Number(localStorage.getItem('ww-broadcast-muted') ?? 0));
const muted = computed({
    get: () => mutedAt.value > 0 && mutedAt.value > (props.narrationSettings?.unmute_at ?? 0),
    set: (v: boolean) => { mutedAt.value = v ? Date.now() : 0; localStorage.setItem('ww-broadcast-muted', String(mutedAt.value)); },
});
const soundBlocked = ref(false);
// Quiet hours belong to the Live carousel kiosk, not to the Broadcast: here only the viewer's own mute (and the master
// narration switch) silence it.
const silent = () => RECORD || muted.value || soundBlocked.value || !props.narrationSettings?.enabled;

let timer: ReturnType<typeof setTimeout> | undefined;
let gen = 0;   // each play() is one generation; callbacks from an earlier one do nothing (no double advances)
function stop() { gen++; clearTimeout(timer); clearInterval(tick); if (player) { player.onended = null; player.onerror = null; player.pause(); } }
function play(i: number) {
    stop();
    paused.value = false;
    const my = gen;
    const later = (fn: () => void, ms: number) => { clearTimeout(timer); timer = setTimeout(() => { if (my === gen) fn(); }, ms); };
    if (i >= flat.value.length) return finish();
    if (RECORD) console.log('WW-LINE', lineBase + i, Date.now());
    pos.value = i;
    ended.value = false;
    finished.value = false;
    leaving.value = stepOut.value = false;
    progressInLine.value = HOLD ?? 0;
    preload(i);
    if (HOLD !== null) return;   // checking a shot: stay here
    const l = flat.value[i];
    const started = Date.now();
    clearInterval(tick);
    tick = setInterval(() => {   // silent mode: time-based; with sound: the audio clock
        progressInLine.value = player && !player.paused && player.duration ? player.currentTime / player.duration
            : Math.min(0.999, (Date.now() - started) / 1000 / Math.max(1, l.seconds));
    }, 250);
    // the line is said: a pause, then the next; between two places on the road the map travels in the pause
    const done = () => {
        const g = gapAfter(i);
        if (g.travel) { leaving.value = true; stepOut.value = g.out; }
        later(() => play(i + 1), g.ms);
    };
    if (!player || !l.url || silent()) {
        later(done, l.seconds * 1000);
        return;
    }
    player.src = l.url;
    player.volume = Math.max(0, Math.min(1, props.narrationSettings.volume));
    player.onended = () => { if (my === gen) done(); };                              // next line only once the voice is done
    player.onerror = () => { if (my === gen) later(() => play(i + 1), l.seconds * 1000); };
    player.play().then(() => (everPlayed = true)).catch((e: DOMException) => {
        if (my !== gen || e?.name === 'AbortError') return;                           // superseded by a newer play(): not ours
        if (!everPlayed) {                                                            // the browser wants a click first: wait for it
            darkSet(i);
            awaiting.value = i;
            startTimer = setTimeout(() => { awaiting.value = null; soundBlocked.value = true; withCurtain(i, () => play(i)); }, 60_000);
            return;
        }
        soundBlocked.value = true;
        later(done, l.seconds * 1000);
    });
}
let everPlayed = false;
const awaiting = ref<number | null>(null);    // waiting at the start card, at this line
let startTimer: ReturnType<typeof setTimeout> | undefined;
// The curtain: after Play, 3 s resting on the set in the dark, pulled back; then over 7 s the lights come up and the
// camera eases in; then the anchor speaks. Time to get settled (and the old, choreographed way of opening a show).
const CURTAIN_DARK = 3000, CURTAIN_RISE = 7000;
// a show on the road gets going at once: a moment of dark, the lights up, and the first place
const curtainMs = () => (travelShow.value ? [300, 900] : [CURTAIN_DARK, CURTAIN_RISE]);
const curtain = ref<'' | 'dark' | 'rise'>('');
const post = ref(false);   // the graphics arriving, once the lights are up (they're added "in post", not part of the scene)
let curtainTimer: ReturnType<typeof setTimeout> | undefined;
/** Rest on the set, dark and pulled back, the anchor composed and silent (before Play, and at the curtain's start). */
function darkSet(i: number) {
    stop();
    clearTimeout(curtainTimer);
    pos.value = i;
    ended.value = false;
    progressInLine.value = 0;
    anchorKept.value = 'warm';
    curtain.value = 'dark';
}
/** "It's 7:42 in the evening." for the moment it will be heard (home time), in words a person says. */
function clockText(at: Date): string {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-US', { timeZone: props.tz, hour: 'numeric', minute: '2-digit', hourCycle: 'h23' })
        .formatToParts(at).map((p) => [p.type, p.value]));
    const h = Number(parts.hour) % 24, m = Number(parts.minute);
    if (m === 0 && h === 12) return "It's noon.";
    if (m === 0 && h === 0) return "It's midnight.";
    const h12 = h % 12 || 12;
    const when = h < 5 || h >= 22 ? 'at night' : h < 12 ? 'in the morning' : h < 18 ? 'in the afternoon' : 'in the evening';
    return `It's ${m === 0 ? `${h12} o'clock` : `${h12}:${String(m).padStart(2, '0')}`} ${when}.`;
}
/** Voice the time line for today's edition (never in a recording, nor for another day's edition); skipped on any failure. */
async function prepareClock(startsIn: number) {
    clockLine.value = null;
    const first = ed.value?.segments[0]?.lines[0];
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: props.tz }).format(new Date());
    if (RECORD || !first || ed.value?.date !== today || !isNews.value) return;
    const text = clockText(new Date(Date.now() + startsIn + (first.seconds + 0.6) * 1000));
    try {
        const res = await fetch(`/broadcast/say?${new URLSearchParams({ name: first.name, text })}`);
        if (!res.ok) return;
        const url = URL.createObjectURL(await res.blob());
        const seconds = await new Promise<number>((ok) => { const a = new Audio(url); a.onloadedmetadata = () => ok(a.duration || 2.5); a.onerror = () => ok(2.5); });
        clockLine.value = { ...first, text, url, seconds, mood: 'warm', beats: undefined, gestures: undefined, events: undefined };
    } catch { /* no time line */ }
}
function withCurtain(i: number, go: () => void) {
    darkSet(i);
    const [dark, rise] = curtainMs();
    if (i === 0) void prepareClock(dark + rise);   // already dark and zoomed out if we were waiting for Play: nothing moves until the lights come up
    curtainTimer = setTimeout(() => {
        curtain.value = 'rise';
        curtainTimer = setTimeout(() => { curtain.value = ''; post.value = true; setTimeout(() => (post.value = false), 1200); go(); }, rise);
    }, dark);
}
/** The opening: straight into the curtain if the browser will play sound; otherwise wait, dark, behind the Play card. */
function open(i = 0) {
    const policy = (navigator as unknown as { getAutoplayPolicy?: (t: string) => string }).getAutoplayPolicy?.('mediaelement');
    if (policy === 'allowed' || silent()) {
        withCurtain(i, () => play(i));
        return;
    }
    darkSet(i);
    awaiting.value = i;
    clearTimeout(startTimer);
    startTimer = setTimeout(() => { awaiting.value = null; soundBlocked.value = true; withCurtain(i, () => play(i)); }, 60_000);
}
function startWithSound() { clearTimeout(startTimer); const i = awaiting.value ?? 0; awaiting.value = null; soundBlocked.value = false; muted.value = false; withCurtain(i, () => play(i)); }
function startSilently() { clearTimeout(startTimer); const i = awaiting.value ?? 0; awaiting.value = null; soundBlocked.value = true; withCurtain(i, () => play(i)); }
// --- the outro: the small print (blunt), then the staff (every face, each in its own mood, then all in step), then
// the "replay in…" screen
const NOTICES = [
    'Sponsored by nobody. Nobody asked.',
    'Scraped from the open web, minutes ago.',
    'Written by AI. Checked by more AI.',
    'Read aloud by animals. None of them real.',
    'No journalists were employed in the making of this programme.',
    'The facts are as good as the sources. Some sources aren\'t.',
    'Faces: drawn. Feelings: approximate.',
    'Corrections: next edition, if we notice.',
    'Not for public viewing. You\'re watching anyway.',
];
const OUTRO = { notice: 12_000, credits: 14_000, sync: 6_500, fade: 1_800 };
const outro = ref<'' | 'notice' | 'credits' | 'fade'>('');
type CrewMember = FaceMember & { id: string; slot: string };
const allCrew = computed(() => (usePage().props as unknown as { crew?: CrewMember[] }).crew ?? []);
const crew = computed(() => allCrew.value.filter((p) => p.slot !== 'analyst'));
const writer = computed(() => allCrew.value.find((p) => p.slot === 'analyst'));
const CREDIT_MOODS: Mood[] = ['warm', 'amused', 'excited', 'curious', 'surprised', 'skeptical', 'level'];
const crewMoods = ref<Record<string, Mood>>({});
const inStep = ref(false);
let outroTimers: ReturnType<typeof setTimeout>[] = [];
let moodTick: ReturnType<typeof setInterval> | undefined;
const faceSize = ref(Math.round(window.innerHeight * 0.1));
function runOutro(then: () => void, from: 'notice' | 'credits' = 'notice') {
    outroTimers.forEach(clearTimeout);
    const at = (ms: number, fn: () => void) => outroTimers.push(setTimeout(fn, ms));
    outro.value = 'notice';
    at(from === 'credits' ? 0 : OUTRO.notice, () => {
        outro.value = 'credits';
        inStep.value = false;
        faceSize.value = Math.round(Math.min(window.innerHeight * 0.1, window.innerWidth / 13));
        const pick = () => CREDIT_MOODS[Math.floor(Math.random() * CREDIT_MOODS.length)];
        crewMoods.value = Object.fromEntries(crew.value.map((p) => [p.id, pick()]));
        // each face on its own: a few change every beat
        moodTick = setInterval(() => {
            if (inStep.value) return;
            const next = { ...crewMoods.value };
            for (const k of Object.keys(next)) if (Math.random() < 0.3) next[k] = pick();
            crewMoods.value = next;
        }, 700);
        // then all at once, in step: warm, surprised, amused, warm
        ['warm', 'surprised', 'amused', 'excited', 'warm'].forEach((m, k) => at(OUTRO.sync + k * 1300, () => {
            inStep.value = true;
            crewMoods.value = Object.fromEntries(Object.keys(crewMoods.value).map((id) => [id, m as Mood]));
        }));
        at(OUTRO.credits, () => {
            outro.value = 'fade';
            at(OUTRO.fade, () => { clearInterval(moodTick); outro.value = ''; then(); });
        });
    });
}
function finish() {
    stop();
    pos.value = -1;
    finished.value = true;
    leaving.value = stepOut.value = false;
    if (props.then && !chained.value && props.then.id !== ed.value?.id) { playThen(); return; }
    if (!isNews.value) {   // no small print and no staff after a short show: a breath, then the end
        if (RECORD) { setTimeout(() => console.log('WW-END', Date.now()), 2500); return; }
        endShow();
        return;
    }
    if (RECORD) { runOutro(() => console.log('WW-END', Date.now())); return; }
    runOutro(endShow);
}
/** ?then=: the next show's title for two seconds (over the globe), then its first line, in the same page and the same take. */
function playThen() {
    const next = props.then!;
    lineBase += flat.value.length;
    chained.value = true;
    card.value = props.thenShow?.title ?? next.edition;
    if (RECORD) console.log('WW-NEXT', next.id, Date.now());
    setTimeout(() => { card.value = null; ed.value = next; play(0); }, 2000);
}
function endShow() {
    ended.value = true;
    replayAt.value = Date.now() + REPLAY_MIN * 60_000;
    if (!props.pinned && props.broadcast && props.broadcast.id !== ed.value?.id) startNewest();
}
function startNewest() { ed.value = props.broadcast; soundBlocked.value = false; open(0); }
// a new edition arrives: start it now if we're between replays (otherwise at the end of this one)
watch(() => props.broadcast?.id, (id) => { if (id && !props.pinned && (ended.value || !ed.value)) startNewest(); });
watch(now, () => { if (ended.value && Date.now() >= replayAt.value && ed.value) replay(); });
/** Again from the top (after a ?then= pair, from the first show). */
function replay() {
    if (chained.value) { chained.value = false; lineBase = 0; ed.value = firstEd.value; }
    open(0);
}

const endedTitles = computed(() => {
    const list = ed.value?.segments ?? [];
    const fromLines = [...new Set(list.flatMap((s) => s.lines.filter((l) => l.story_id && l.chyron).map((l) => l.chyron!)))];
    return fromLines.length ? fromLines : list.filter((x) => x.visual.type === 'story').map((x) => x.title);
});
const segStart = (si: number) => flat.value.findIndex((l) => l.si === si);
/** ?from=key: the first line of that segment (0 when there is no such segment). */
const fromLine = () => { const si = FROM ? segs.value.findIndex((s) => s.key === FROM) : -1; return si < 0 ? 0 : Math.max(0, segStart(si)); };

// --- pause, and jumping by the rundown (not meant to be interactive, but someone walks in) ---------------------
const paused = ref(false);
const inProgramme = () => PAUSABLE && !!ed.value && pos.value >= 0 && !ended.value && !curtain.value && awaiting.value === null && !outro.value;
function pause() {
    if (!inProgramme() || paused.value) return;
    paused.value = true;
    clearTimeout(timer);       // no advance while paused; the voice's own onended stays armed for when it resumes
    clearInterval(tick);
    player?.pause();
}
/** Carry on: the line that was playing again from its beginning (backing up a little), or the next one if it had ended. */
function resume() {
    if (!paused.value) return;
    paused.value = false;
    const l = flat.value[pos.value];
    play(l?.url && !silent() && player?.ended ? pos.value + 1 : pos.value);
}
const togglePause = () => (paused.value ? resume() : pause());
/** Jump to a segment from the rundown (its first line). */
function jumpTo(si: number) {
    if (!ed.value || awaiting.value !== null || RECORD) return;
    clearTimeout(curtainTimer);
    curtain.value = '';
    const i = segStart(si);
    if (i >= 0) play(i);
}
// the rundown follows the programme: the current segment is always in view
const rundownEl = ref<HTMLElement | null>(null);
// (only the bar scrolls: scrollIntoView would shift the whole screen sideways)
function showCurrent(smooth = true) {
    const nav = rundownEl.value, on = nav?.querySelector<HTMLElement>('.run.on');
    if (!nav || !on) return;
    const n = nav.getBoundingClientRect(), r = on.getBoundingClientRect();
    nav.scrollTo({ left: Math.max(0, nav.scrollLeft + (r.left - n.left) - (n.width - r.width) / 2), behavior: smooth ? 'smooth' : 'auto' });
}
watch(() => line.value?.si, () => { nextTick(() => showCurrent()); setTimeout(() => showCurrent(false), 900); }, { immediate: true });   // again once the bar has settled
function toggleSound() {
    // while the curtain is down (or the Play card waits) only the setting changes: the curtain starts the anchor on time
    const waiting = curtain.value !== '' || awaiting.value !== null;
    if (soundBlocked.value) { soundBlocked.value = false; muted.value = false; if (!waiting) play(Math.max(0, pos.value)); return; }
    muted.value = !muted.value;
    if (waiting) return;
    play(Math.max(0, pos.value));
}
const onKey = (e: KeyboardEvent) => {
    if (e.key === 'm' || e.key === 'M') toggleSound();
    else if (e.key === 'r' || e.key === 'R') play(0);
    else if (e.key === 'e' || e.key === 'E') showEditions.value = !showEditions.value;
    else if (e.key === 'Escape') showEditions.value = false;
    else if (PAUSABLE && (e.key === ' ' || e.key === 'p' || e.key === 'P')) { e.preventDefault(); togglePause(); }
    else if (e.key === 'ArrowRight' && line.value) play(segStart(line.value.si + 1) < 0 ? flat.value.length : segStart(line.value.si + 1));
    else if (e.key === 'ArrowLeft' && line.value) play(Math.max(0, segStart(Math.max(0, line.value.si - (line.value.li === 0 ? 1 : 0)))));
};

// --- the faces -----------------------------------------------------------------------------------------
// Two places: the anchor's (left) and the guest's (right: whoever else is speaking, or is about to during a toss).
// A look is the avatar this edition picked for the role (or the saved/default one), dressed for the line (live →
// headset, rain → raincoat…). A mood is the line's beats as the voice goes: never neutral; between lines, and while
// waiting, a face keeps the mood it had or takes the one it is about to speak in. Gestures fire as the voice
// reaches them; the mouth follows the real voice.
type Line = BroadcastLine & { si: number; li: number };
const faces = computed(() => (usePage().props as unknown as { faces?: Record<string, FaceMember> }).faces ?? {});
// An edition keeps the face each person had when it was made, unless their faces have been changed on the cast page
// since: then their current face (a face still in their list is kept, so rotating faces stay as the edition picked them).
const sameLook = (x: Look, y: Look) => x.animal === y.animal && (x.variant ?? null) === (y.variant ?? null) && x.outfit === y.outfit
    && (x.accent ?? null) === (y.accent ?? null) && (x.outfitColor ?? null) === (y.outfitColor ?? null) && (x.hat ?? null) === (y.hat ?? null)
    && JSON.stringify(x.extras ?? []) === JSON.stringify(y.extras ?? []);
const lookFor = (l: Pick<Line, 'speaker' | 'name' | 'avatar' | 'tags'>): Look => {
    const stored = known(l.avatar as unknown as Look | undefined) ? (l.avatar as unknown as Look) : null;
    const now = ((usePage().props as unknown as { crew?: { name: string; avatars: Look[] }[] }).crew ?? []).find((p) => p.name === l.name)?.avatars ?? [];
    const current = now.filter((x) => known(x));
    const base = stored && (!current.length || current.some((x) => sameLook(x, stored))) ? stored
        : current[0] ?? stored ?? lookOf(faces.value[l.speaker] ?? { key: l.speaker, name: l.name, avatars: [] });
    return dressed(base, l.tags ?? []);
};
const speaking = computed<'anchor' | 'guest' | null>(() => (!line.value || curtain.value || awaiting.value !== null ? null : line.value.speaker === 'anchor' ? 'anchor' : 'guest'));

const lastMood = ref<Mood>('warm');
const faceMood = computed<Mood>(() => {
    const l = line.value;
    if (!l) return lastMood.value;
    return moodAt(l.beats, l.mood ?? moodOfText(l.text, 'level'), progressInLine.value);
});
watch(faceMood, (m) => (lastMood.value = m));

// the anchor
const anchorLook = computed<Look>(() => {
    const l = line.value?.speaker === 'anchor' ? line.value : null;
    const any = l ?? flat.value.find((x) => x.speaker === 'anchor');
    return any ? lookFor({ ...any, tags: l?.tags ?? [] }) : lookOf(faces.value.anchor);
});
const anchorKept = ref<Mood>('warm');
watch(faceMood, (m) => { if (speaking.value === 'anchor') anchorKept.value = m; }, { immediate: true });
const anchorMood = computed<Mood>(() => (speaking.value === 'anchor' ? faceMood.value : anchorKept.value));
// only the news has an anchor: never on screen in another show, nor in The Rounds inside the news (each place has its host)
const anchorOn = computed(() => deskShow.value && !travelOn.value && (!line.value || shot.value === 'desk' || shot.value === 'two'));

// the guest: the reporter speaking, or the one about to (a toss); they stay as they were while they leave
const guestLine = computed<Line | null>(() => (speaking.value === 'guest' ? line.value : shot.value === 'two' ? nextLine.value : null));
const guestKept = shallowRef<Line | null>(null);
watch(guestLine, (g) => { if (g) guestKept.value = g; }, { immediate: true });
const guest = computed(() => {
    const g = guestLine.value ?? guestKept.value;
    if (!g) return null;
    const mood: Mood = speaking.value === 'guest' ? faceMood.value : guestLine.value ? ((g.mood ?? moodOfText(g.text, 'level')) as Mood) : lastMood.value;
    return { speaker: g.speaker, name: g.name, role: g.role, look: lookFor(g), mood };
});
// on the road the presenter steps out between two places when the presenter changes (or the leg does), and back in
const guestOn = computed(() => !!guestLine.value && !(travelOn.value && stepOut.value));

// one handle to whoever is speaking: gestures and the voice go to them
const anchorFace = ref<FaceHandle | null>(null);
const guestFace = ref<FaceHandle | null>(null);
const reporter = computed<FaceHandle | null>(() => (speaking.value === 'anchor' ? anchorFace.value : speaking.value === 'guest' ? guestFace.value : null));
watch(reporter, (_, was) => was?.setVoice(null));
let fired = new Set<number>();
watch(pos, () => (fired = new Set()));
watch(progressInLine, (p) => {
    (line.value?.gestures ?? []).forEach(([at, name], k) => {
        if (p >= at && !fired.has(k)) { fired.add(k); reporter.value?.play(name); }
    });
});
watch(vIndex, (i, was) => { if (i !== was && i > 0 && !HEAVY.includes(faceMood.value)) reporter.value?.play('glance'); });

// --- the lower third's headline: as large as fits on one line, or two lines smaller -----------------------
const headEl = ref<HTMLElement | null>(null);
const HEAD_SIZES = [4.7, 4.1, 3.6, 3.2, 2.85];   // vh
function fitHead() {
    const el = headEl.value;
    if (!el) return;
    const text = el.firstElementChild as HTMLElement | null;
    if (!text) return;
    for (const s of HEAD_SIZES) { el.style.fontSize = `${s}vh`; if (text.offsetHeight <= el.clientHeight + 1 && text.scrollWidth <= el.clientWidth + 1) break; }
}
watch([chyron, shot, () => line.value?.name], () => nextTick(fitHead), { flush: 'post' });

let stopVoice = () => {};
// topics no place fits are tallied on the server, to decide which place to draw next (DESIGN-GUIDE: the miss log)
reportMisses((m) => { if (!RECORD && !props.staticSite) void fetch('/broadcast/misses', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(m) }).catch(() => {}); });
/** Record mode: every picture of the edition loaded before the first frame. */
function preloadAll(): Promise<void> {
    const urls = [...flat.value.flatMap((l) => (l.visuals ?? []).map((v) => v.image?.url).filter(Boolean)) as string[],
        ...flat.value.flatMap((l) => (l.stop?.cam?.image ? [camUrl(l.stop.cam.image)] : []))];
    return Promise.all(urls.map((u) => new Promise<void>((ok) => { const im = new Image(); im.referrerPolicy = 'no-referrer'; im.onload = im.onerror = () => ok(); im.src = u; })))
        .then(() => new Promise((ok) => setTimeout(ok, 1500)));
}
onMounted(() => {
    window.addEventListener('keydown', onKey);
    window.addEventListener('resize', measure);
    measure();
    if (RECORD) {   // load every picture first, then go (the recorder is already filming)
        if (ed.value) preloadAll().then(() => { console.log('WW-READY', Date.now()); const i = fromLine(); withCurtain(i, () => play(i)); });
        nextTick(fitHead);
        return;
    }
    if (player) stopVoice = followVoice(player, reporter);
    if (query.get('outro')) { runOutro(endShow, query.get('outro') === 'credits' ? 'credits' : 'notice'); return; }   // ?outro=1|credits: check the outro
    if (ed.value) {
        const at = Number(query.get('line')) || 0;   // ?line=N: start at line N (for checking a shot), no curtain
        if (at || HOLD !== null) play(at);
        else open(fromLine());
    }
    nextTick(fitHead);
});
onUnmounted(() => { clearTimeout(curtainTimer); outroTimers.forEach(clearTimeout); clearInterval(moodTick); window.removeEventListener('keydown', onKey); window.removeEventListener('resize', measure); clearTimeout(cutTimer); stop(); stopVoice(); });

// --- past editions ---------------------------------------------------------------------------------
const showEditions = ref(false);
// on a show's page another edition is another show page; on the screen (either address) it stays on the screen
const watchEdition = (id: number | null) => {
    stop();
    if (props.back) router.visit(id ? `/shows/${id}/watch` : props.back);
    else router.visit(id ? `${location.pathname}?id=${id}` : location.pathname);
};
const editionLabel = (e: EditionRef) => `${new Intl.DateTimeFormat('en-US', { weekday: 'short', month: 'short', day: 'numeric', timeZone: 'UTC' }).format(new Date(e.date + 'T12:00:00Z'))} · ${e.edition} · ${Math.round(e.seconds / 60)} min`;

// --- display helpers ----------------------------------------------------------------------------
const EDITION = (e?: string) => (e ? e[0].toUpperCase() + e.slice(1) + ' edition' : '');
// the show's name, for shows that are not the news (from config/shows.php via the page; the second show of a ?then= pair by its own)
const showTitle = computed(() => (chained.value && props.thenShow ? props.thenShow.short : props.show?.short) ?? newsroomName.value);
const countdown = (ms: number) => { const s = Math.max(0, Math.round(ms / 1000)); return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`; };
const untilNext = computed(() => {
    const m = Math.max(0, Math.round((Date.parse(props.next.at) - now.value.getTime()) / 60_000));
    return m >= 60 ? `${Math.floor(m / 60)} h ${m % 60} min` : `${m} min`;
});
const soundLabel = computed(() => (soundBlocked.value ? '🔇 Click for sound' : muted.value ? '🔇 Sound off · click to turn on' :  '🔊 Sound on · click to turn off'));
const speakerColor: Record<string, string> = { anchor: '#3987e5', world: '#e66767', americas: '#2dd4bf', business: '#e8c547', science: '#a78bfa', tech: '#818cf8', cyber: '#38bdf8',
    space: '#c084fc', politics_world: '#f59e0b', politics_us: '#ef4444', trends: '#f472b6', weather: '#34d399', sports: '#f08c3a' };
// field reporters (following a story) are amber, like their press vests; place hosts are the weather desk's green
const colorOf = (speaker?: string) => speakerColor[speaker ?? ''] ?? (speaker?.startsWith('field:') ? '#e8a33d' : speaker?.startsWith('host:') ? '#34d399' : speaker?.startsWith('data:') ? '#38bdf8' : '#9aa4b8');
// a special's own brand, on every wordmark of the page while it plays (the bug, the cards, the set)
watch(() => ed.value?.brand ?? null, (b) => { brandOverride.value = b; }, { immediate: true });
onUnmounted(() => { brandOverride.value = null; });
const bugMark = computed(() => wordParts(newsroomName.value));
</script>

<template>
    <Head :title="show && !isNews ? show.title : 'Broadcast'" />
    <div :class="[{ 'cursor-none': cursorIdle, cutting, 'is-heavy': HEAVY.includes(faceMood) }, curtain && 'curtain', post && 'post', look, `shot-${ed && !ended ? shot : 'idle'}`]" class="tv">
        <div class="set" :class="curtain && `curtain-${curtain}`">
        <!-- the studio around the set: seen in the opening's wide shot (components/ww/StudioWide.vue) -->
        <StudioWide v-if="deskShow" layer="back" />
        <Backdrop :place="backdrop.place.key" :weather="backdrop.weather" :decorations="backdrop.decorations" :edition="setName" :season="season" :calm="heavy" />
        <div class="desk" />
        <StudioWide v-if="deskShow" layer="front" class="studio-front" />

        <!-- the bar: the station, the rundown, the live dot and the clock -->
        <header class="top">
            <div class="bug">{{ bugMark[0] }}<span>{{ bugMark[1] }}</span></div>
            <div class="edition"><EditionGlyph v-if="isNews" :edition="ed?.edition ?? next.name" /> {{ seg?.place && !ended ? seg.title : !isNews ? showTitle : ed ? EDITION(ed.edition).replace(/ edition$/i, '') : 'Broadcast' }}</div>
            <nav v-if="ed && rundown.length" ref="rundownEl" class="rundown" aria-label="Rundown">
                <div v-for="s in rundown" :key="s.si" class="run" :title="RECORD ? undefined : `Jump to ${s.title}`" @click="jumpTo(s.si)" :class="{ on: line?.si === s.si || (s.key === 'places' && !!seg?.place), done: segProgress(s.si) >= 1 }">
                    <span>{{ s.short }}</span>
                    <i><u :style="{ width: `${segProgress(s.si) * 100}%` }" /></i>
                </div>
            </nav>
            <div class="top-right">
                <span v-if="ed && !ended" class="onair" :class="{ live }" :title="live ? 'Live' : 'Replay'"><i /></span>
                <span class="clock">{{ clock(now, tz) }}</span>
            </div>
        </header>

        <!-- no edition / between editions -->
        <div v-if="!ed" class="idle">
            <div class="idle-eyebrow">{{ newsroomName }} Broadcast</div>
            <div class="idle-title">No edition yet</div>
            <div class="idle-sub">The {{ next.name }} edition is at {{ clock(new Date(next.at), tz) }}.</div>
        </div>
        <!-- ?then=: the next show's title, over the globe, for two seconds -->
        <div v-else-if="card && !travelCard" class="between">
            <BroadcastStage><BroadcastPicture :visual="{ type: 'leg', title: card, eyebrow: 'Next' }" :next="next" :tz="tz" /></BroadcastStage>
        </div>
        <div v-else-if="ended" class="idle">
            <div class="idle-eyebrow">That was {{ isNews ? `the ${EDITION(ed.edition).toLowerCase()}` : showTitle }}</div>
            <a v-if="back && !RECORD" :href="back" class="idle-back">← Back to the list of {{ showTitle }}</a>
            <div class="idle-title">Replay in <b>{{ countdown(replayAt - now.getTime()) }}</b></div>
            <div class="idle-sub"><EditionGlyph :edition="next.name" /> Next: the {{ next.name }} edition at {{ clock(new Date(next.at), tz) }} · in {{ untilNext }}</div>
            <ol class="idle-list"><li v-for="(t, i) in endedTitles.slice(0, 8)" :key="t"><b>{{ i + 1 }}</b>{{ t }}</li></ol>
        </div>

        <template v-else>
            <!-- the picture: over the anchor's shoulder, beside a reporter or a presenter, or the whole screen -->
            <div class="panel" :class="`panel-${shot}`">
                <!-- on the road: the travelling map, one for the whole show (never remounted, so it can travel) -->
                <TravelStage v-if="shot === 'travel'" :stop="stageStop" :phase="stagePhase" :route="stageRoute" :trail="stageTrail"
                    :n="stageCount.n" :of="stageCount.of" :cam-url="camUrl" />
                <transition v-else name="pic">
                    <BroadcastStage v-if="visual && shot !== 'two'" :key="`${pos}-${vIndex}`">
                        <BroadcastPicture :visual="visual" :edition="ed.edition" :seg-title="seg?.title" :next="next" :tz="tz" :index="vIndex" :count="visuals.length" :full="shot === 'full'" />
                    </BroadcastStage>
                </transition>
                <!-- which of the line's pictures this is, and how far the line has got -->
                <div v-if="visuals.length > 1 && shot !== 'two' && shot !== 'travel'" class="steps">
                    <i v-for="(_, k) in visuals" :key="k"><u :style="{ width: `${Math.min(1, Math.max(0, progressInLine * visuals.length - k)) * 100}%` }" /></i>
                </div>
            </div>

            <!-- a toss: the segment's name on the wall between them -->
            <transition name="wall">
                <!-- the running order of the part (the stories by their short titles): the next one lit, the ones told dimmed -->
                <div v-if="shot === 'two' && visual?.type === 'rundown'" class="wall wall-run">
                    <div class="wall-eyebrow">{{ visual.heading ?? seg?.title }}</div>
                    <ol class="run-list">
                        <li v-for="(t, k) in ((visual.items ?? []) as string[]).slice(0, 7)" :key="k" :class="{ now: k === visual.at, past: k < (visual.at ?? 0) }"><b>{{ k + 1 }}</b><span>{{ t }}</span><em v-if="(visual.marks as (string | null)[] | undefined)?.[k]" class="run-mark">{{ (visual.marks as string[])[k] }}</em></li>
                    </ol>
                </div>
                <div v-else-if="shot === 'two'" class="wall">
                    <div class="wall-eyebrow">Coming up</div>
                    <div class="wall-title">{{ seg?.title }}</div>
                </div>
            </transition>

            <!-- the anchor's place (left) -->
            <div class="slot anchor" :class="{ off: !anchorOn, waiting: speaking !== 'anchor' }">
                <div class="halo" />
                <div class="figure">
                    <ReporterFace ref="anchorFace" v-bind="bind(anchorLook)" :mood="anchorMood" :speaking="speaking === 'anchor'" size="62vh" framing="bust" :label="flat.find((l) => l.speaker === 'anchor')?.name" />
                </div>
            </div>
            <!-- the guest's place (right): the reporter speaking, or waiting to -->
            <div class="slot guest" :class="{ off: !guestOn, waiting: speaking !== 'guest' }">
                <div class="halo" />
                <div class="disc" :style="{ background: colorOf(guest?.speaker) }" />
                <transition :name="shot === 'travel' ? 'cut' : 'swap'">
                    <div v-if="guest" :key="guest.speaker" class="figure">
                        <ReporterFace ref="guestFace" v-bind="bind(guest.look)" :mood="guest.mood" :speaking="speaking === 'guest'" size="58vh" framing="bust" :label="guest.name" />
                    </div>
                </transition>
            </div>
            <transition name="wall">
                <div v-if="shot === 'two' && guest" class="plate"><b>{{ guest.name }}</b><span>{{ guest.role }}</span></div>
            </transition>

            <!-- the lower third: who is speaking, what about, where and when -->
            <div v-if="line" class="l3" :class="{ urgent: faceMood === 'urgent' }">
                <transition name="tab">
                    <div v-if="kicker" :key="line.kicker" class="l3-tab">
                        <svg v-if="!/^(Unusual|Following)\b/.test(kicker.place)" viewBox="0 0 24 24" aria-hidden="true"><path d="M12,2 a7.5,7.5 0 0 0 -7.5,7.5 c0,5.6 7.5,12.5 7.5,12.5 s7.5,-6.9 7.5,-12.5 A7.5,7.5 0 0 0 12,2 Z m0,10.3 a2.9,2.9 0 1 1 0,-5.8 a2.9,2.9 0 0 1 0,5.8 Z" fill="currentColor" /></svg>
                        <b>{{ kicker.place }}</b><span v-if="kicker.when">{{ kicker.when }}</span>
                    </div>
                </transition>
                <div class="l3-bar">
                    <div :key="line.speaker" class="l3-who" :style="{ background: colorOf(line.speaker) }">
                        <div class="l3-name">{{ line.name }}</div>
                        <div class="l3-role">{{ line.role }}</div>
                    </div>
                    <div class="l3-head"><div ref="headEl" :key="chyron" class="l3-title"><span>{{ chyron }}</span></div></div>
                </div>
            </div>

            <!-- the words: the programme itself -->
            <div v-if="line" class="cap">
                <p :key="`${pos}-${pageIndex}`" class="cap-text">{{ caption }}</p>
                <div v-if="pages.length > 1" class="cap-pages" :aria-label="`Part ${pageIndex + 1} of ${pages.length}`"><i v-for="(_, k) in pages" :key="k" :class="{ on: k === pageIndex, done: k < pageIndex }" /></div>
            </div>
        </template>

        <!-- the ticker: this edition's stories, then the markets -->
        <div v-if="ticker.any" class="ticker">
            <div class="tk-tag"><EditionGlyph :edition="ed?.edition" /> {{ ed?.edition ?? newsroomName }}</div>
            <div class="tk-window">
                <div class="tk-crawl" :style="{ animationDuration: `${ticker.seconds}s` }">
                    <template v-for="copy in 2" :key="copy">
                        <span v-if="ticker.stories.length" class="tk-label">Headlines</span>
                        <span v-for="t in ticker.stories" :key="`${copy}-${t}`" class="tk-item">{{ t }}</span>
                        <span v-if="ticker.quotes.length" class="tk-label">Markets</span>
                        <span v-for="q in ticker.quotes" :key="`${copy}-${q.name}`" class="tk-item tk-quote">{{ q.name }} <b>{{ q.price }}</b> <em :class="q.dir">{{ q.change }}</em></span>
                    </template>
                </div>
            </div>
        </div>

        </div>

        <div v-if="paused" class="paused-card" @click="resume"><div><b>⏸ Paused</b><span>Click, or press the space bar, to carry on from the start of this line</span></div></div>

        <!-- the browser wants a click before it plays sound: wait here (an unattended kiosk goes on silently after a minute) -->
        <div v-if="awaiting !== null" class="absolute inset-0 z-[60] grid place-items-center bg-black/70 backdrop-blur-sm">
            <div class="text-center">
                <button class="t-h1 rounded-2xl bg-series-1 px-[5vh] py-[2.5vh] font-semibold text-black shadow-2xl" @click="startWithSound">▶ Watch with sound</button>
                <div><button class="t-m mt-[3vh] text-ink-3 underline" @click="startSilently">or watch with captions only</button></div>
                <div class="t-s mt-[2vh] text-ink-3">Starting silently in a minute if nobody's here.</div>
            </div>
        </div>

        <!-- past editions (E, or the button) -->
        <div v-if="!RECORD && (showEditions || (ended && !cursorIdle))" class="absolute inset-y-[10vh] right-[3vh] z-50 w-[52vh] overflow-auto rounded-xl border border-line bg-black/90 p-[2vh] backdrop-blur">
            <div class="t-l mb-[1.5vh] font-semibold">Editions</div>
            <button v-for="e in editions" :key="e.id" class="t-m block w-full rounded-lg px-[1.5vh] py-[0.8vh] text-left hover:bg-white/10"
                :class="e.id === ed?.id ? 'text-series-1' : 'text-ink-2'" @click="watchEdition(e.id)">{{ e.id === ed?.id ? '▶ ' : '' }}{{ editionLabel(e) }}</button>
            <button v-if="pinned" class="t-m mt-[1vh] block w-full rounded-lg px-[1.5vh] py-[0.8vh] text-left text-series-1 hover:bg-white/10" @click="watchEdition(null)">↻ Back to the newest, live</button>
        </div>
        <div v-if="!cursorIdle && !RECORD" class="absolute right-[3vw] bottom-[7vh] z-50 flex gap-[1vh]">
            <a v-if="back" :href="back" class="t-s rounded-lg border border-line bg-surface/90 px-[1.5vh] py-[0.8vh] text-ink-2 hover:border-ink-3" title="The list of this show's editions">← Shows</a>
            <button v-if="!ended" class="t-s rounded-lg border border-line bg-surface/90 px-[1.5vh] py-[0.8vh] text-ink-2 hover:border-ink-3" @click="showEditions = !showEditions">☰ Editions (E)</button>
            <button v-if="PAUSABLE && ed && !ended" class="t-s rounded-lg border border-line bg-surface/90 px-[1.5vh] py-[0.8vh] text-ink-2 hover:border-ink-3" title="Space bar" @click="togglePause">{{ paused ? '▶ Resume' : '⏸ Pause' }}</button>
            <button v-if="isNews" class="t-s rounded-lg border border-line bg-surface/90 px-[1.5vh] py-[0.8vh] text-ink-2 hover:border-ink-3" :title="placesEd ? `${placesEd.segments.length - 1} places after the news` : 'No places report for this edition yet'" @click="togglePlaces">⌖ Places: {{ placesOn ? 'on' : 'off' }}</button>
            <button class="t-s rounded-lg border border-line bg-surface/90 px-[1.5vh] py-[0.8vh] text-ink-2 hover:border-ink-3" @click="toggleSound">{{ soundLabel }}</button>
        </div>
        <!-- the outro: the small print, then the staff -->
        <transition name="outro">
            <div v-if="outro === 'notice'" key="notice" class="outro outro-notice">
                <div class="outro-eyebrow">The small print</div>
                <p v-for="(n, k) in NOTICES" :key="n" :style="{ animationDelay: `${0.35 + k * 0.75}s` }">{{ n }}</p>
            </div>
            <div v-else-if="outro === 'credits' || outro === 'fade'" key="credits" class="outro outro-credits" :class="{ out: outro === 'fade' }">
                <div class="outro-eyebrow">{{ newsroomName }} News · the staff</div>
                <div class="crew">
                    <figure v-for="(p, k) in crew" :key="p.id" :style="{ animationDelay: `${k * 0.035}s` }">
                        <ReporterFace v-bind="bind(lookOf(p))" :mood="crewMoods[p.id] ?? 'warm'" :size="faceSize" :label="p.name" />
                        <figcaption>{{ p.name }}<small>{{ p.role }}</small></figcaption>
                    </figure>
                </div>
                <div class="outro-foot">{{ writer ? `Written by ${writer.name} (an AI)` : 'Written by an AI' }} · produced on two small computers at home · nobody was paid</div>
            </div>
        </transition>
    </div>
</template>

<style scoped>
/* ---- the screen. Heights and type are in vh, widths and left/right in vw, so it fills any wide screen. ---- */
.tv { position: relative; width: 100vw; height: 100vh; overflow: hidden; user-select: none; color: var(--color-ink, #f0efec); background: #070a16;
    --accent: #f2994a; --paper: #f3f6fa; --paper-ink: #0c1422; --paper-sub: rgba(12, 20, 34, 0.62); --panel: #0a1428; --ease: cubic-bezier(0.2, 0.7, 0.2, 1); }
/* the edition sets the light: the lower third is paper by day and dark glass at night (a wall screen in a dark room) */
.set-morning { --paper: #fbf2e4; --paper-ink: #1d1712; --paper-sub: rgba(29, 23, 18, 0.62); --panel: #171228; }
.set-midday { --paper: #f3f6fa; --paper-ink: #0c1422; --paper-sub: rgba(12, 20, 34, 0.62); --panel: #0a1428; }
.set-evening { --paper: #131931; --paper-ink: #eef1f8; --paper-sub: rgba(238, 241, 248, 0.66); --panel: #080b1c; }
/* the season sets the accent */
.season-winter { --accent: #8fd3ff; }
.season-spring { --accent: #7ee08a; }
.season-summer { --accent: #ffc857; }
.season-autumn { --accent: #f2994a; }

/* the desk: the dark the lower third, the captions and the ticker stand on, whatever the set is doing behind */
.desk { position: absolute; inset: 58vh 0 0 0; z-index: 1; background: linear-gradient(to bottom, rgba(5, 7, 16, 0) 0%, rgba(5, 7, 16, 0.8) 34%, rgba(5, 7, 16, 0.96) 56%, #05070f 100%); }

/* ---- the bar ---- */
.top { position: absolute; inset: 0 0 auto 0; z-index: 45; height: 8vh; display: flex; align-items: center; gap: 2vh; padding: 0 3vw;
    background: linear-gradient(to bottom, rgba(4, 6, 14, 0.9) 0%, rgba(4, 6, 14, 0.7) 62%, rgba(4, 6, 14, 0) 100%); height: 9.4vh; padding-bottom: 1.4vh; }
.bug { flex: none; font-size: 3.7vh; font-weight: 700; letter-spacing: -0.03em; }
.bug span { color: var(--color-series-1, #3987e5); }
.edition { flex: none; display: flex; align-items: center; gap: 0.9vh; padding: 0.5vh 1.5vh 0.5vh 1.1vh; border-radius: 99px; background: rgba(255, 255, 255, 0.1); color: var(--accent);
    font-size: 2.3vh; font-weight: 600; white-space: nowrap; }
/* every segment fits (titles shorten with an ellipsis; the one playing shows in full), so the last ("Your places") is
   always in sight, not only once the rundown scrolls to it */
.rundown { flex: 1 1 0; min-width: 0; display: flex; align-items: center; gap: 1.6vh; margin-left: 0.6vh; overflow: hidden; }
.run { flex: 0 1 auto; min-width: 4.5vh; display: flex; flex-direction: column; gap: 0.6vh; font-size: 1.9vh; font-weight: 500; color: rgba(255, 255, 255, 0.5); transition: color 0.4s; }
.run span { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.run i { display: block; height: 0.45vh; border-radius: 99px; background: rgba(255, 255, 255, 0.16); overflow: hidden; }
.run u { display: block; height: 100%; border-radius: 99px; background: rgba(255, 255, 255, 0.5); transition: width 0.4s linear; }
.run.on { flex-shrink: 0; }
.run { cursor: pointer; }
.run:hover span { color: #fff; }
.rundown { scroll-behavior: smooth; }
/* paused: a card over the programme (the picture and the face stay where they were) */
.paused-card { position: absolute; inset: 0; z-index: 70; display: grid; place-items: center; background: rgba(4, 6, 14, 0.45); cursor: pointer; }
.paused-card div { display: flex; flex-direction: column; align-items: center; gap: 1.6vh; padding: 3.4vh 5vh; border-radius: 2vh; background: rgba(8, 11, 22, 0.88);
    box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.12), 0 2vh 6vh rgba(0, 0, 0, 0.5); }
.paused-card b { font-size: 5vh; font-weight: 700; letter-spacing: 0.04em; }
.paused-card span { font-size: 2.2vh; opacity: 0.7; }
.run.on { color: #fff; }
.run.on u { background: var(--accent); }
.top-right { flex: none; margin-left: auto; display: flex; align-items: center; gap: 1.8vh; }
.onair { display: flex; align-items: center; }   /* live: a pulsing red dot beside the clock; a replay: a grey one */
.onair i { width: 1.5vh; height: 1.5vh; border-radius: 50%; background: rgba(255, 255, 255, 0.35); }
.onair.live i { background: var(--color-critical, #e03b3b); box-shadow: 0 0 1.2vh var(--color-critical, #e03b3b); animation: pulse 1.6s ease-in-out infinite; }
@keyframes pulse { 50% { opacity: 0.35; } }
.clock { font-size: 3.7vh; font-weight: 500; font-variant-numeric: tabular-nums; }

/* ---- the picture's panel: one box that moves between the shots ---- */
.panel { position: absolute; z-index: 10; overflow: hidden; border-radius: 2.2vh; background: var(--panel); box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.1), 0 2.5vh 6vh rgba(0, 0, 0, 0.5);
    transition: left 0.7s var(--ease), top 0.7s var(--ease), width 0.7s var(--ease), height 0.7s var(--ease), opacity 0.4s ease, border-radius 0.7s; }
.panel-desk { left: 37vw; top: 10vh; width: 60vw; height: 56.5vh; }
.panel-report { left: 3vw; top: 10vh; width: 70vw; height: 56.5vh; --safe-r: 2vw; }
.panel-presenter { left: 3vw; top: 10vh; width: 65vw; height: 56.5vh; --safe-r: 2vw; }
.panel-two { left: 3vw; top: 10vh; width: 70vw; height: 56.5vh; opacity: 0; }
.panel-full { left: 0; top: 0; width: 100vw; height: 82vh; border-radius: 0; box-shadow: none; }
/* on the road: the map on the left, the presenter on the right; it slides in from the left as the show starts */
.panel-travel { left: 3vw; top: 10vh; width: 67vw; height: 57vh; }
.post .panel.panel-travel { animation: travel-in 0.6s cubic-bezier(0.2, 0.8, 0.2, 1) both; }
@keyframes travel-in { from { opacity: 0; transform: translateX(-8vw); } }
.cutting .panel { transition: none; }
.pic-enter-active { transition: opacity 0.5s ease; }
.pic-leave-active { transition: opacity 0.5s ease; position: absolute; inset: 0; }
.pic-enter-from, .pic-leave-to { opacity: 0; }
.steps { position: absolute; inset: 1.8vh auto auto 2vh; display: flex; gap: 0.7vh; z-index: 2; }
.steps i { display: block; width: 4.2vh; height: 0.55vh; border-radius: 99px; background: rgba(255, 255, 255, 0.3); overflow: hidden; box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.18); }
.steps u { display: block; height: 100%; background: #fff; transition: width 0.3s linear; }
.panel-full .steps { inset: 10vh auto auto 3vw; }
.panel-full :deep(.credit) { top: 12.2vh; }

/* ---- a toss ---- */
.wall { position: absolute; z-index: 5; inset: 12.5vh 28vw auto 28vw; text-align: center; }
.wall-eyebrow { font-size: 2.6vh; font-weight: 700; letter-spacing: 0.2em; text-transform: uppercase; color: var(--accent); text-shadow: 0 0.2vh 1.6vh rgba(4, 6, 14, 0.8); }
.wall-title { margin-top: 2vh; font-size: 7.4vh; font-weight: 700; letter-spacing: -0.025em; line-height: 1.12; text-wrap: balance; text-shadow: 0 0.4vh 3vh rgba(4, 6, 14, 0.65); }
.wall-run { inset: 11vh 27vw auto 27vw; text-align: left; }
.wall-run .wall-eyebrow { text-align: center; }
.run-list { margin: 2.2vh 0 0; padding: 1.6vh 2.4vh; list-style: none; display: flex; flex-direction: column; gap: 0.9vh; border-radius: 1.6vh;
    background: rgba(6, 9, 20, 0.72); box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.1), 0 2vh 5vh rgba(0, 0, 0, 0.35); }
.run-list li { display: flex; align-items: baseline; gap: 1.6vh; padding: 0.7vh 1.2vh; border-radius: 1vh; font-size: 3.1vh; font-weight: 600; line-height: 1.2;
    color: rgba(255, 255, 255, 0.86); transition: opacity 0.4s, background 0.4s; }
.run-list li b { flex: none; width: 3vh; text-align: right; font-variant-numeric: tabular-nums; color: var(--accent); }
.run-list li span { min-width: 0; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.run-list li .run-mark { flex: none; margin-left: auto; padding: 0.2vh 0.9vh; border-radius: 0.8vh; font-size: 1.7vh; font-style: normal; font-weight: 700; letter-spacing: 0.08em;
    text-transform: uppercase; color: #e8a33d; background: rgba(232, 163, 61, 0.16); }   /* a followed story: its field reporter's amber */
.run-list li.now .run-mark { color: #0b0d12; background: rgba(11, 13, 18, 0.18); }
.run-list li.past { opacity: 0.38; }
.run-list li.past span { text-decoration: line-through; text-decoration-color: rgba(255, 255, 255, 0.35); }
.run-list li.now { background: var(--accent); color: #0b0d12; }
.run-list li.now b { color: #0b0d12; }
.wall-enter-active, .wall-leave-active { transition: opacity 0.45s ease, transform 0.6s var(--ease); }
.wall-enter-from, .wall-leave-to { opacity: 0; transform: translateY(1.5vh); }
.plate { position: absolute; z-index: 25; left: 74vw; top: 64.6vh; transform: translateX(-50%); display: flex; align-items: baseline; gap: 1.4vh; padding: 0.5vh 2vh 0.7vh; border-radius: 1vh;
    background: rgba(5, 7, 16, 0.82); box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.12); white-space: nowrap; }
.plate b { font-size: 2.9vh; font-weight: 700; }
.plate span { font-size: 2.1vh; color: var(--color-ink-2, #c3c2b7); }
.plate.wall-enter-from, .plate.wall-leave-to { transform: translateX(-50%) translateY(1.5vh); }

/* ---- the faces. A slot is a point: where the middle of the head goes (--x, --y) and how big (--s). ---- */
.slot { position: absolute; z-index: 20; left: var(--x); top: var(--y); width: 0; height: 0; transform: scale(var(--s)); opacity: 1;
    transition: left 0.75s var(--ease), top 0.75s var(--ease), transform 0.75s var(--ease), opacity 0.45s ease; }
.figure { position: absolute; left: calc(var(--w) * -0.5); top: calc(var(--w) * -0.506); width: var(--w); height: calc(var(--w) * 1.1);
    clip-path: inset(-70% -70% 0% -70% round 0%); transition: clip-path 0.5s var(--ease), filter 0.5s ease; }
.halo { position: absolute; left: calc(var(--w) * -0.75); top: calc(var(--w) * -0.62); width: calc(var(--w) * 1.5); height: calc(var(--w) * 1.5); border-radius: 50%;
    background: radial-gradient(closest-side, rgba(5, 7, 16, 0.5) 0%, rgba(5, 7, 16, 0.28) 55%, rgba(5, 7, 16, 0) 100%); transition: opacity 0.4s; }
.disc { position: absolute; left: calc(var(--w) * -0.3); top: calc(var(--w) * -0.3); width: calc(var(--w) * 0.6); height: calc(var(--w) * 0.6); border-radius: 50%; opacity: 0;
    box-shadow: 0 0 0 calc(var(--w) * 0.014) var(--paper), 0 calc(var(--w) * 0.02) calc(var(--w) * 0.08) rgba(0, 0, 0, 0.5); }
.slot.waiting .figure { filter: brightness(0.84) saturate(0.9); }
.slot.off { opacity: 0; pointer-events: none; }
.anchor { --w: 62vh; --x: 21vw; --y: 39.2vh; --s: 1; }
.anchor.off { --x: 2vw; }
.guest { --w: 58vh; --x: 81.5vw; --y: 41.5vh; --s: 1; }
.guest.off { --x: 99vw; }
.shot-two .anchor { --x: 26vw; --y: 43vh; --s: 0.9; }
.shot-two .guest { --x: 74vw; --y: 45vh; --s: 0.9; }
.shot-report .guest { --x: 84vw; --y: 46.4vh; --s: 0.86; }
.shot-presenter .guest { --x: 81.5vw; --y: 41.5vh; --s: 1; }
/* on the road the presenter slides right off the screen and back (quick, eased, no bounce) */
.shot-travel .guest { --x: 84.5vw; --y: 46.4vh; --s: 0.86; transition: left 0.5s cubic-bezier(0.2, 0.8, 0.2, 1), top 0.5s var(--ease), transform 0.5s var(--ease), opacity 0.3s ease; }
.shot-travel .guest.off { --x: 118vw; opacity: 1; transition: left 0.42s cubic-bezier(0.55, 0, 0.8, 0.25), opacity 0.3s ease; }
/* the full-screen picture: the reporter is a round inset on the lower third, over everything */
.shot-full .guest { z-index: 40; --x: calc(3vw + 7.4vh); --y: 75.2vh; --s: 0.385; }
.shot-full .guest .figure { clip-path: inset(18.7% 20% 26.7% 20% round 50%); }
.shot-full .guest .halo { opacity: 0; }
.shot-full .guest .disc { opacity: 1; }
.cutting .slot, .cutting .figure { transition: none; }
.cutting .guest { animation: cut 0.4s ease both; }
@keyframes cut { from { opacity: 0; } to { opacity: 1; } }
.swap-enter-active, .swap-leave-active { transition: opacity 0.4s ease; }
.swap-enter-from, .swap-leave-to { opacity: 0; }

/* ---- the lower third ---- */
.l3 { position: absolute; z-index: 30; inset: 70.5vh 3vw auto 3vw; }
.l3-bar { display: flex; align-items: stretch; height: 9.6vh; border-radius: 1.3vh; overflow: hidden; background: var(--paper); color: var(--paper-ink);
    box-shadow: 0 1.6vh 4vh rgba(0, 0, 0, 0.5), inset 0 -0.5vh 0 var(--accent); }
.set-evening .l3-bar { box-shadow: 0 1.6vh 4vh rgba(0, 0, 0, 0.5), inset 0 0 0 1px rgba(255, 255, 255, 0.14), inset 0 -0.5vh 0 var(--accent); }
.l3-who { flex: none; display: flex; flex-direction: column; justify-content: center; padding: 0 4.6vh 0.3vh 2.4vh; color: #0b0d12; clip-path: polygon(0 0, 100% 0, calc(100% - 2.4vh) 100%, 0 100%);
    animation: who 0.5s var(--ease) both; }
@keyframes who { from { transform: translateX(-12%); opacity: 0; } }
.l3-name { font-size: 3.3vh; font-weight: 700; letter-spacing: -0.01em; line-height: 1.1; white-space: nowrap; }
.l3-role { margin-top: 0.3vh; font-size: 2.15vh; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; white-space: nowrap; opacity: 0.72; }
.l3-head { flex: 1 1 0; min-width: 0; display: flex; align-items: center; padding: 0 2.6vh 0.5vh 1.2vh; }
.l3-title { display: flex; align-items: center; width: 100%; height: 7.7vh; overflow: hidden; font-size: 4.1vh; font-weight: 700; letter-spacing: -0.015em; line-height: 1.12; text-wrap: balance; animation: head 0.45s var(--ease) both; }
@keyframes head { from { transform: translateY(35%); opacity: 0; } }
.l3-tab { position: absolute; left: 0; bottom: 100%; display: flex; align-items: center; gap: 1vh; height: 3.9vh; padding: 0 1.8vh 0 1.2vh; border-radius: 0.9vh 0.9vh 0 0;
    background: rgba(5, 7, 16, 0.9); box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.1); font-size: 2.2vh; white-space: nowrap; }
.l3-tab svg { width: 2.2vh; height: 2.2vh; color: var(--accent); }
.l3-tab b { font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; }
.l3-tab span { color: var(--color-ink-2, #c3c2b7); }
.l3-tab span::before { content: '·'; margin-right: 1vh; color: var(--color-ink-3, #8a897f); }
.tab-enter-active, .tab-leave-active { transition: opacity 0.35s ease, transform 0.45s var(--ease); }
.tab-enter-from, .tab-leave-to { opacity: 0; transform: translateY(60%); }
/* urgent: a red rule along the top of the bar (a mark, not a word: the mood is the reporter's, the facts are in the text) */
.l3.urgent .l3-bar { box-shadow: 0 1.6vh 4vh rgba(0, 0, 0, 0.5), inset 0 0.6vh 0 var(--color-critical, #d03b3b), inset 0 -0.5vh 0 var(--accent); }
.shot-full .l3-who { padding-left: 16.6vh; }
.shot-full .top { background: linear-gradient(to bottom, rgba(4, 6, 14, 0.88) 0%, rgba(4, 6, 14, 0.62) 62%, rgba(4, 6, 14, 0) 100%); height: 10vh; padding-bottom: 2vh; }
.shot-full .l3-tab { left: 15.6vh; }

/* ---- the captions ---- */
.cap { position: absolute; z-index: 30; inset: 81.6vh 3vw auto 3vw; height: 11.4vh; display: flex; align-items: flex-start; gap: 2vh; }
.cap-text { flex: 1 1 0; min-width: 0; margin: 0; font-size: 4.1vh; font-weight: 500; line-height: 1.32; color: #fff; text-wrap: pretty; text-shadow: 0 0.2vh 0.8vh rgba(0, 0, 0, 0.6); animation: cap 0.3s ease both; }
@keyframes cap { from { opacity: 0; transform: translateY(0.6vh); } }
.cap-pages { flex: none; display: flex; gap: 0.7vh; padding-top: 2.1vh; }
.cap-pages i { width: 1vh; height: 1vh; border-radius: 50%; background: rgba(255, 255, 255, 0.22); }
.cap-pages i.done { background: rgba(255, 255, 255, 0.5); }
.cap-pages i.on { background: var(--accent); }

/* ---- the ticker ---- */
.ticker { position: absolute; inset: auto 0 0 0; z-index: 35; height: 6vh; display: flex; align-items: stretch; background: #03050c; border-top: 1px solid rgba(255, 255, 255, 0.1); }
.tk-tag { flex: none; z-index: 1; display: flex; align-items: center; gap: 1vh; padding: 0 3.4vh 0 3vw; background: var(--accent); color: #0b0d12; font-size: 2.3vh; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase;
    clip-path: polygon(0 0, 100% 0, calc(100% - 1.6vh) 100%, 0 100%); }
.tk-window { flex: 1 1 0; min-width: 0; overflow: hidden; display: flex; align-items: center; margin-left: -0.6vh;
    mask-image: linear-gradient(to right, transparent 0, #000 3vh, #000 calc(100% - 6vh), transparent 100%); -webkit-mask-image: linear-gradient(to right, transparent 0, #000 3vh, #000 calc(100% - 6vh), transparent 100%); }
.tk-crawl { display: inline-flex; align-items: center; white-space: nowrap; animation: crawl linear infinite; will-change: transform; }
@keyframes crawl { from { transform: translateX(0); } to { transform: translateX(-50%); } }
.tk-label { margin: 0 2.4vh 0 4vh; padding: 0.25vh 1.2vh; border-radius: 0.6vh; background: rgba(255, 255, 255, 0.13); color: var(--accent); font-size: 1.95vh; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; }
.tk-item { font-size: 2.7vh; font-weight: 500; color: var(--color-ink-2, #c3c2b7); }
.tk-item + .tk-item::before { content: ''; display: inline-block; width: 0.8vh; height: 0.8vh; margin: 0 2.6vh 0.35vh; border-radius: 0.15vh; background: var(--accent); transform: rotate(45deg); opacity: 0.8; }
.tk-quote b { font-weight: 600; color: #fff; font-variant-numeric: tabular-nums; }
.tk-quote em { font-style: normal; font-weight: 600; font-variant-numeric: tabular-nums; }
.tk-quote em.up { color: #3ecf4a; }
.tk-quote em.down { color: var(--color-down, #e66767); }

/* ---- between editions ---- */
.idle { position: absolute; z-index: 12; inset: 13vh 3vw 9vh 3vw; display: flex; flex-direction: column; justify-content: center; gap: 1.6vh; max-width: 70vw; }
.idle-eyebrow { font-size: 2.6vh; font-weight: 700; letter-spacing: 0.18em; text-transform: uppercase; color: var(--accent); }
.idle-title { font-size: 9vh; font-weight: 700; letter-spacing: -0.03em; line-height: 1; }
.idle-title b { font-variant-numeric: tabular-nums; font-weight: 700; color: var(--accent); }
.idle-sub { font-size: 3.4vh; color: var(--color-ink-2, #c3c2b7); }
.idle-back { align-self: flex-start; font-size: 2.4vh; color: var(--color-ink-2, #c3c2b7); text-decoration: underline; text-underline-offset: 0.4vh; }
/* the title card between two shows (?then=): the whole screen below the bar */
.between { position: absolute; z-index: 40; inset: 8vh 0 0 0; background: #0b1020; }
.idle-list { margin: 2.4vh 0 0; padding: 0; list-style: none; display: grid; gap: 1vh; font-size: 3vh; color: var(--color-ink, #f0efec); }
.idle-list li { display: flex; gap: 1.8vh; align-items: baseline; }
.idle-list b { flex: none; width: 2.4vh; color: var(--accent); font-variant-numeric: tabular-nums; }
.shot-idle .desk { inset: 0; background: linear-gradient(to right, rgba(5, 7, 16, 0.86) 0%, rgba(5, 7, 16, 0.6) 55%, rgba(5, 7, 16, 0.15) 100%); }

.tv .t-s { font-size: 2.3vh; }
.tv .t-m { font-size: 2.9vh; }
.tv .t-l { font-size: 3.6vh; }
.tv .t-h1 { font-size: 5.8vh; }

@media (prefers-reduced-motion: reduce) {
    .slot, .figure, .panel { transition-duration: 0.01s; }
    .l3-who, .l3-title, .cap-text, .onair i { animation: none; }
}
/* the curtain (see withCurtain): the set dark and pulled back, at rest; then lights up and the camera moves in.
   Only the rise animates: arriving at the dark set is a cut, never a zoom out. */
.set { position: absolute; inset: 0; transform-origin: 50% 58%; }
.set.curtain-dark { filter: brightness(0.16) saturate(0.5); transform: scale(0.72); }   /* far enough back to see the studio: the rig, the desk, the cameras */
/* around the pulled-back set: black, not the screen's blue */
.tv.curtain { background: #000; }
/* depth: as the camera moves in, the backdrop (far) grows less than the anchor and the desk (near): it starts a little
   larger inside the set and settles to its size with the rise (backdrop 0.95 → 1, the near things 0.9 → 1) */
.set.curtain-dark > .set { scale: 1.055; }
.set.curtain-rise > .set { scale: 1; transition: scale 7s cubic-bezier(0.45, 0, 0.25, 1); }
.set.curtain-rise { filter: brightness(1) saturate(1); transform: scale(1);
    transition: filter 7s cubic-bezier(0.45, 0, 0.25, 1), transform 7s cubic-bezier(0.45, 0, 0.25, 1); }
/* the studio's foreground (the desk, the floor, the cameras) is there for the wide shot and dissolves as the camera
   arrives; the rig's lamps and the ON AIR sign come on as the lights rise */
.studio-front { opacity: 0; transform: translateY(5vh) scale(1.04); transform-origin: 50% 100%; transition: opacity 1.3s ease, transform 1.6s ease; }
.curtain .studio-front { opacity: 1; transform: none; transition: none; }
.curtain-dark :deep(.beam), .curtain-dark :deep(.glass), .curtain-dark :deep(.onair .lit) { opacity: 0; }
.curtain-rise :deep(.beam), .curtain-rise :deep(.glass), .curtain-rise :deep(.onair .lit) { opacity: 1; transition: opacity 1.6s ease 0.4s; }
/* while the curtain is down only the scene is there (the set, the desk, the anchor); the graphics (bar, picture,
   lower third, captions, ticker) come in once the lights are up */
.curtain .top, .curtain .panel, .curtain .wall, .curtain .plate, .curtain .l3, .curtain .cap, .curtain .steps, .curtain .ticker { opacity: 0 !important; }
.post .top, .post .panel, .post .l3, .post .cap, .post .ticker { animation: post-in 0.9s ease both; }
@keyframes post-in { from { opacity: 0; } }
/* the outro */
.outro { position: absolute; inset: 0; z-index: 90; display: flex; flex-direction: column; align-items: center; justify-content: center; background: #05070f; color: #f0efec; }
.outro-eyebrow { font-size: 2.4vh; font-weight: 700; letter-spacing: 0.24em; text-transform: uppercase; color: var(--accent, #f59e0b); margin-bottom: 3.5vh; }
.outro-notice p { margin: 0.9vh 0; font-size: 3.6vh; font-weight: 600; letter-spacing: -0.01em; opacity: 0; animation: notice 0.6s ease forwards; }
@keyframes notice { from { opacity: 0; transform: translateY(1vh); } to { opacity: 0.92; transform: none; } }
.outro-credits { justify-content: center; transition: opacity 1.8s ease; }
.outro-credits.out { opacity: 0; }
.crew { display: flex; flex-wrap: wrap; justify-content: center; gap: 2.4vh 0.9vw; max-width: 96vw; }
.crew figure { margin: 0; width: 7.6vw; display: flex; flex-direction: column; align-items: center; opacity: 0; animation: notice 0.5s ease forwards; }
.crew figcaption { margin-top: 0.4vh; font-size: 1.5vh; font-weight: 600; text-align: center; white-space: nowrap; }
.crew small { display: block; font-size: 1.2vh; font-weight: 500; opacity: 0.6; }
.outro-foot { margin-top: 4vh; font-size: 1.9vh; opacity: 0.7; }
.outro-enter-active, .outro-leave-active { transition: opacity 0.9s ease; }
.outro-enter-from, .outro-leave-to { opacity: 0; }
</style>
