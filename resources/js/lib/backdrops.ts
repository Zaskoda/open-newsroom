/**
 * The Broadcast's backdrops: what is behind whoever is speaking. This file is the library's index and its rules;
 * the art is in components/ww/backdrops/.
 *
 * A backdrop is not one picture. It is put together from layers, so a few drawings cover hundreds of situations:
 *
 *   place        the scene: the studio, a lab, a farm, a harbour, a coast…                (PLACES: add here, rarely)
 *   sky          the time of day and the season: outdoors, or through a window        (from the edition and date)
 *   weather      clear, cloud, rain, storm, snow, fog, wind                           (from trusted data only)
 *   decorations  a Christmas tree, roses, pumpkins…: small things in a place's slots  (DECORATIONS: by the calendar)
 *
 * KEEPING IT SMALL. A place earns its slot by covering a whole family of topics, never one story, and it is
 * generic: "a harbour", never a named port (the map and the lower third say where). Before adding a place, look at
 * `misses`: every time the chooser had topics and still fell back, it is recorded there. Draw a new place when the
 * same gap keeps coming back, not when one story would have liked it.
 *
 * WHAT THE INTEGRATION OWES THIS FILE. Stories' own topic labels are not known here. Fill TOPIC_ALIASES with
 * "their label → one of TOPICS" (or pass topics already in this vocabulary); everything else works without it,
 * falling back to each desk's home base and then the studio.
 */

/** The closed vocabulary places are described in. Keep it closed: a chooser can only be as tidy as its words. */
export const TOPICS = ['politics', 'courts', 'conflict', 'diplomacy', 'economy', 'markets', 'trade', 'shipping', 'energy', 'industry', 'technology', 'science',
    'space', 'health', 'environment', 'climate', 'weather', 'sea', 'disaster', 'agriculture', 'food', 'transport', 'crime', 'education', 'culture', 'sports', 'society', 'local'] as const;
export type Topic = (typeof TOPICS)[number];

/** Other words for the same things. The integrating agent extends this from the app's real labels (lower case). */
export const TOPIC_ALIASES: Record<string, Topic> = {
    farming: 'agriculture', farm: 'agriculture', crops: 'agriculture', livestock: 'agriculture', harvest: 'agriculture', 'food prices': 'food', 'food chain': 'food', hunger: 'food',
    ports: 'shipping', port: 'shipping', maritime: 'shipping', 'supply chain': 'trade', tariffs: 'trade', exports: 'trade',
    business: 'economy', finance: 'markets', inflation: 'economy', jobs: 'economy', protest: 'society', protests: 'society', cities: 'society', housing: 'society',
    research: 'science', medicine: 'health', disease: 'health', tech: 'technology', ai: 'technology', crypto: 'markets', bitcoin: 'markets',
    war: 'conflict', military: 'conflict', court: 'courts', justice: 'courts', law: 'courts', elections: 'politics', government: 'politics',
    oil: 'energy', refinery: 'energy', nature: 'environment', oceans: 'sea', ocean: 'sea', coast: 'sea', waves: 'sea', tides: 'sea', beach: 'sea', storms: 'weather', flood: 'disaster', earthquake: 'disaster', crash: 'disaster',
    cybersecurity: 'technology', internet: 'technology', blockchain: 'technology', satellites: 'space', ferry: 'transport', aviation: 'transport',
    sanctions: 'diplomacy', hospital: 'health', strike: 'society',
    // the user's subjects (the Interests page)
    polkadot: 'technology', web3: 'technology', nostr: 'technology', fediverse: 'technology', activitypub: 'technology', 'open source': 'technology', homelab: 'technology',
    'local-first': 'technology', lightning: 'markets', gaming: 'technology', 'retro computing': 'technology', atari: 'technology', 'ham radio': 'technology', radio: 'technology',
    snowboarding: 'sports', outdoors: 'sports',
    // the source categories (System → Sources), so a story's category alone finds a place
    cyber: 'technology', cyber_data: 'technology', cyber_products: 'technology', mesh: 'technology', outages: 'technology', web: 'technology',
    hazards: 'disaster', official: 'politics', planet: 'climate', supply: 'trade', travel: 'transport', attention: 'culture', conflict_data: 'conflict',
    yucatan: 'local', 'yucatán': 'local', merida: 'local', 'mérida': 'local', hometown: 'local', astronomy: 'space', launches: 'space', aurora: 'space', economy_data: 'economy',
};

/**
 * Topics that get no location on purpose: a story about a war or a disaster is told from the studio or the desk's
 * home, never in front of a drawing of the event. They are not counted as misses.
 */
export const NO_PLACE: Topic[] = ['conflict', 'disaster'];

export type Weather = 'clear' | 'cloud' | 'rain' | 'storm' | 'snow' | 'fog' | 'wind';
export type SlotName = 'garland' | 'ledge' | 'ledge2' | 'floor' | 'door' | 'shelf' | 'sky' | 'window';

export interface Place {
    key: string; label: string;
    /** what it stands for, most typical first (a story's first topic counts most, and so does a place's) */
    topics: Topic[];
    /** 'indoor': sky and weather are seen through `window`; 'outdoor': they are all around */
    setting: 'indoor' | 'outdoor';
    /** the window, in the art's 1600×900 coordinates: [left, top, right, bottom] */
    window?: [number, number, number, number];
    /** hills and trees (the season's) behind it, or through its window */
    land: boolean;
    /** it is here, where the kiosk is: it shows the local weather. Elsewhere, weather comes only from the line. */
    local: boolean;
    /** the desks (speaker keys) whose home this is, when a story gives no better idea */
    desks: string[];
    /** fine behind heavy news? (every place so far is drawn sober; a fairground would say false) */
    heavy: boolean;
    /** where decorations can go: [x, y of the foot, scale] in the art's coordinates */
    slots: Partial<Record<SlotName, [number, number, number]>>;
    /** which side has the interesting part (the reporter stands on the right, the anchor on the left) */
    focus: 'left' | 'right' | 'both';
}

export const PLACES: Record<string, Place> = {
    studio: { key: 'studio', label: 'The studio', topics: [], setting: 'indoor', window: [70, 110, 1034, 524], land: true, local: true, desks: ['anchor'], heavy: true, focus: 'both',
        slots: { garland: [70, 132, 1], ledge: [556, 524, 1], ledge2: [468, 524, 1], floor: [118, 668, 1], door: [66, 668, 1.12], shelf: [1455, 360, 0.8], sky: [560, 250, 1], window: [552, 122, 1] } },
    lab: { key: 'lab', label: 'A laboratory', topics: ['science', 'health', 'education'], setting: 'indoor', window: [120, 130, 520, 470], land: true, local: true,
        desks: ['science'], heavy: true, focus: 'right', slots: {} },
    tech: { key: 'tech', label: 'A tech room', topics: ['technology'], setting: 'indoor', land: false, local: true, desks: ['tech', 'cyber'], heavy: true, focus: 'right', slots: {} },
    worlddesk: { key: 'worlddesk', label: 'The world desk', topics: [], setting: 'indoor', land: false, local: true, desks: ['world', 'americas', 'politics_world', 'politics_us'], heavy: true, focus: 'right', slots: {} },
    trading: { key: 'trading', label: 'A trading floor', topics: ['markets', 'economy'], setting: 'indoor', land: false, local: true, desks: ['business'], heavy: true, focus: 'right', slots: {} },
    steps: { key: 'steps', label: 'Government and court steps', topics: ['politics', 'courts', 'diplomacy'], setting: 'outdoor', land: false, local: false, desks: [], heavy: true, focus: 'right', slots: {} },
    street: { key: 'street', label: 'A city street', topics: ['society', 'crime', 'culture', 'economy'], setting: 'outdoor', land: false, local: false, desks: [], heavy: true, focus: 'right', slots: {} },
    plaza: { key: 'plaza', label: 'The home-town plaza', topics: ['local'], setting: 'outdoor', land: false, local: true, desks: [], heavy: true, focus: 'right',
        slots: { garland: [60, 300, 1], sky: [640, 190, 1] } },
    farm: { key: 'farm', label: 'A farm', topics: ['agriculture', 'food', 'environment', 'climate'], setting: 'outdoor', land: true, local: false, desks: [], heavy: true, focus: 'right', slots: {} },
    harbour: { key: 'harbour', label: 'A harbour', topics: ['shipping', 'trade', 'energy', 'transport', 'industry'], setting: 'outdoor', land: false, local: false, desks: [], heavy: true, focus: 'right', slots: {} },
    coast: { key: 'coast', label: 'A coast', topics: ['sea', 'weather', 'climate', 'environment'], setting: 'outdoor', land: false, local: false, desks: [], heavy: true, focus: 'right', slots: {} },
    observatory: { key: 'observatory', label: 'An observatory', topics: ['space'], setting: 'outdoor', land: true, local: false, desks: ['space'], heavy: true, focus: 'right', slots: {} },
};

// --- decorations: by the calendar --------------------------------------------------------------------------
export interface Decoration {
    key: string; label: string; slot: SlotName;
    /**
     * 'festive': put up for a day on the calendar. At most two are up at once (three in December).
     * 'signal': says something true about now (it is raining, it is morning, there is a meteor shower tonight).
     *           Signals are data, not celebration: they are never capped and they stay up during heavy news.
     */
    kind: 'festive' | 'signal';
    /** which drawing (BackdropDecor); `variant`, `colors` and `count` are what that drawing takes */
    art: 'tree' | 'flowers' | 'pumpkins' | 'marigolds' | 'bunting' | 'lights' | 'fireworks' | 'lanterns' | 'candles' | 'bowl' | 'hanging' | 'umbrella' | 'coffee' | 'telescope';
    variant?: string; colors?: string[]; count?: number;
    /** where it is kept: 'mx', 'us', or everywhere when absent */
    regions?: string[];
    /** up on this day of the fixed calendar (the edition's date) */
    on?: (month: number, day: number, year: number) => boolean;
    /** or up when today's events (the app's own calendar: holidays that move, sky events) include a name like this */
    match?: RegExp;
    /** or up in this weather, here */
    weather?: Weather[];
    /** only in these editions ('evening' for things that need a dark sky, 'morning' for the coffee) */
    editions?: string[];
    /** stays up during heavy news (a tree does, as in any real newsroom in December; fireworks do not) */
    quiet: boolean;
    /** when two want the same slot, or the cap is reached, the higher wins */
    priority: number;
}
const between = (m: number, d: number, from: [number, number], to: [number, number]) => {
    const [x, a, b] = [m * 100 + d, from[0] * 100 + from[1], to[0] * 100 + to[1]];
    return a <= b ? x >= a && x <= b : x >= a || x <= b;   // a range may run over the new year
};
/** The day of the month of the nth weekday (0 = Sunday) of a month (1–12). */
export const nthWeekday = (year: number, month: number, weekday: number, n: number) => {
    const first = new Date(Date.UTC(year, month - 1, 1)).getUTCDay();
    return 1 + ((weekday - first + 7) % 7) + (n - 1) * 7;
};
/** The peak nights of the year's dependable meteor showers [month, day]: the telescope comes out the night before, of and after. */
export const METEORS: [number, number][] = [[1, 3], [4, 22], [5, 6], [8, 12], [10, 21], [11, 17], [12, 14], [12, 22]];
export const DECORATIONS: Decoration[] = [
    { key: 'christmas-tree', label: 'Christmas tree', slot: 'floor', kind: 'festive', art: 'tree', on: (m, d) => between(m, d, [12, 1], [1, 6]), quiet: true, priority: 5 },
    { key: 'christmas-lights', label: 'Christmas lights', slot: 'garland', kind: 'festive', art: 'lights', on: (m, d) => between(m, d, [12, 1], [1, 6]), quiet: true, priority: 5 },
    { key: 'new-year', label: 'New Year fireworks', slot: 'sky', kind: 'festive', art: 'fireworks', editions: ['evening'], on: (m, d) => between(m, d, [12, 31], [1, 1]), quiet: false, priority: 6 },
    { key: 'valentine', label: 'Roses', slot: 'ledge', kind: 'festive', art: 'flowers', colors: ['#c92f45'], on: (m, d) => between(m, d, [2, 12], [2, 14]), quiet: true, priority: 5 },
    { key: 'independence-us', label: 'Fourth of July bunting', slot: 'garland', kind: 'festive', art: 'bunting', colors: ['#d94a4a', '#f4f1ea', '#3f6fd1'], regions: ['us'], on: (m, d) => m === 7 && d === 4, quiet: true, priority: 5 },
    { key: 'independence-us-sky', label: 'Fourth of July fireworks', slot: 'sky', kind: 'festive', art: 'fireworks', regions: ['us'], editions: ['evening'], on: (m, d) => m === 7 && d === 4, quiet: false, priority: 5 },
    { key: 'independence-mx', label: 'Independence Day bunting', slot: 'garland', kind: 'festive', art: 'bunting', colors: ['#2f9e5b', '#f4f1ea', '#d94a4a'], regions: ['mx'], on: (m, d) => between(m, d, [9, 15], [9, 16]), quiet: true, priority: 5 },
    { key: 'independence-mx-sky', label: 'Independence Day fireworks', slot: 'sky', kind: 'festive', art: 'fireworks', regions: ['mx'], editions: ['evening'], on: (m, d) => between(m, d, [9, 15], [9, 16]), quiet: false, priority: 5 },
    { key: 'halloween', label: 'Pumpkins', slot: 'ledge', kind: 'festive', art: 'pumpkins', on: (m, d) => between(m, d, [10, 24], [10, 31]), quiet: true, priority: 4 },
    { key: 'day-of-the-dead', label: 'Marigolds and a candle', slot: 'ledge', kind: 'festive', art: 'marigolds', regions: ['mx'], on: (m, d) => between(m, d, [10, 31], [11, 2]), quiet: true, priority: 6 },
    { key: 'day-of-the-dead-paper', label: 'Papel picado', slot: 'garland', kind: 'festive', art: 'bunting', colors: ['#f08a2c', '#e0499a', '#8a5bd6', '#f2c230'], regions: ['mx'], on: (m, d) => between(m, d, [10, 31], [11, 2]), quiet: true, priority: 6 },
    { key: 'thanksgiving', label: 'Harvest pumpkins', slot: 'ledge', kind: 'festive', art: 'pumpkins', regions: ['us'], on: (m, d, y) => { const t = nthWeekday(y, 11, 4, 4); return m === 11 && d >= t - 3 && d <= t; }, quiet: true, priority: 4 },
    // --- holidays that move: matched by name against today's events from the app's calendar --------------------
    { key: 'lunar-new-year', label: 'Red lanterns', slot: 'garland', kind: 'festive', art: 'lanterns', colors: ['#d63a2f', '#e8b230'], match: /lunar new year|chinese new year|spring festival|tet\b|seollal/i, quiet: true, priority: 6 },
    { key: 'mid-autumn', label: 'Mid-Autumn lanterns', slot: 'garland', kind: 'festive', art: 'lanterns', colors: ['#f08a2c', '#e8b230', '#e0499a'], match: /mid-autumn|moon festival|chuseok/i, quiet: true, priority: 6 },
    { key: 'ramadan-eid', label: 'Lanterns for Ramadan and Eid', slot: 'garland', kind: 'festive', art: 'lanterns', variant: 'fanous', colors: ['#2f9e8f', '#e8b230', '#8a5bd6'], match: /ramadan|\beid\b/i, quiet: true, priority: 6 },
    { key: 'vesak', label: 'Vesak lanterns', slot: 'garland', kind: 'festive', art: 'lanterns', colors: ['#f4d06f', '#f2a7b8', '#9ad0e6', '#f4f1ea'], match: /vesak|buddha/i, quiet: true, priority: 6 },
    { key: 'festival-of-lights', label: 'A row of small lights', slot: 'ledge', kind: 'festive', art: 'candles', count: 5, match: /diwali|deepavali|hanukkah|advent|kwanzaa|lucia|candlemas|loy krathong/i, quiet: true, priority: 6 },
    { key: 'easter', label: 'A bowl of eggs', slot: 'ledge', kind: 'festive', art: 'bowl', variant: 'eggs', match: /easter|pascua/i, quiet: true, priority: 6 },
    { key: 'nowruz', label: 'A bowl of sprouts', slot: 'ledge', kind: 'festive', art: 'bowl', variant: 'sprouts', match: /nowruz|norooz/i, quiet: true, priority: 6 },
    { key: 'harvest', label: 'A bowl of fruit', slot: 'ledge', kind: 'festive', art: 'bowl', variant: 'fruit', match: /harvest|sukkot|pongal|onam|lammas/i, quiet: true, priority: 5 },
    { key: 'mothers-day', label: 'Pink flowers', slot: 'ledge', kind: 'festive', art: 'flowers', colors: ['#ee7fa6'], match: /mother/i, quiet: true, priority: 5 },
    { key: 'remembrance', label: 'Poppies', slot: 'ledge', kind: 'festive', art: 'flowers', variant: 'poppy', colors: ['#d23b2f'], match: /remembrance|armistice|anzac/i, quiet: true, priority: 6 },
    { key: 'carnival', label: 'Carnival bunting', slot: 'garland', kind: 'festive', art: 'bunting', colors: ['#8a5bd6', '#2f9e5b', '#e8b230'], match: /carnival|carnaval|mardi gras/i, quiet: true, priority: 5 },
    { key: 'pride', label: 'Rainbow bunting', slot: 'garland', kind: 'festive', art: 'bunting', colors: ['#e25555', '#f08a2c', '#f2c230', '#2f9e5b', '#3f6fd1', '#8a5bd6'], match: /\bpride\b/i, quiet: true, priority: 5 },
    // --- something hung in the window ----------------------------------------------------------------------------
    { key: 'christmas-star', label: 'A star in the window', slot: 'window', kind: 'festive', art: 'hanging', variant: 'star', on: (m, d) => between(m, d, [12, 1], [1, 6]), quiet: true, priority: 4 },
    { key: 'valentine-heart', label: 'A heart in the window', slot: 'window', kind: 'festive', art: 'hanging', variant: 'heart', on: (m, d) => between(m, d, [2, 12], [2, 14]), quiet: true, priority: 4 },
    { key: 'st-patrick', label: 'A shamrock in the window', slot: 'window', kind: 'festive', art: 'hanging', variant: 'shamrock', on: (m, d) => m === 3 && d === 17, quiet: true, priority: 4 },
    // --- signals: true things about now ----------------------------------------------------------------------------
    { key: 'umbrella', label: 'A wet umbrella on the stand', slot: 'door', kind: 'signal', art: 'umbrella', weather: ['rain', 'storm'], quiet: true, priority: 9 },
    { key: 'coffee', label: 'A cup of coffee', slot: 'ledge2', kind: 'signal', art: 'coffee', editions: ['morning'], quiet: true, priority: 9 },
    { key: 'telescope', label: 'A telescope at the window', slot: 'ledge2', kind: 'signal', art: 'telescope', editions: ['evening'], match: /meteor|eclipse|comet|supermoon|conjunction|aurora/i,
        on: (m, d) => METEORS.some(([mm, dd]) => mm === m && Math.abs(dd - d) <= 1), quiet: true, priority: 9 },
];

export interface DecorationAsk {
    date: string | Date; edition: string;
    /** whose holidays are kept ('mx', 'us') */
    regions?: string[];
    heavy?: boolean;
    /** the weather here, now */
    weather?: Weather;
    /** the names of today's events from the app's own calendar (holidays that move, sky events) */
    events?: string[];
}
/** The most festive things up at once (signals are not counted). */
export const festiveCap = (month: number) => (month === 12 ? 3 : 2);

/** What is up: one per slot the place has, by priority; festive things capped, signals always. */
export function decorationsFor(place: Place, ask: DecorationAsk): Decoration[] {
    const at = typeof ask.date === 'string' ? new Date(ask.date.length <= 10 ? `${ask.date}T12:00:00Z` : ask.date) : ask.date;
    const [y, m, d] = [at.getUTCFullYear(), at.getUTCMonth() + 1, at.getUTCDate()];
    const regions = ask.regions ?? [];
    const events = ask.events ?? [];
    const taken = new Set<SlotName>();
    let festive = 0;
    return [...DECORATIONS].sort((a, b) => b.priority - a.priority).filter((x) => {
        if (!place.slots[x.slot] || taken.has(x.slot)) return false;
        if (x.regions && !x.regions.some((r) => regions.includes(r))) return false;
        if (x.editions && !x.editions.includes(ask.edition)) return false;
        if (ask.heavy && !x.quiet) return false;
        // the reasons to be up: a weather signal needs its weather; otherwise the fixed calendar or a named event
        if (x.weather && !(ask.weather && x.weather.includes(ask.weather))) return false;
        const reasons = !!x.on || !!x.match;
        if (reasons && !(x.on?.(m, d, y) || (x.match && events.some((e) => x.match!.test(e))))) return false;
        if (x.kind === 'festive' && festive >= festiveCap(m)) return false;
        if (x.kind === 'festive') festive++;
        taken.add(x.slot);
        return true;
    });
}

// --- weather: from data, never from a headline ----------------------------------------------------------------
/** A WMO code (Open-Meteo) as backdrop weather. */
export function weatherOf(code: number | null | undefined, gust?: number | null): Weather {
    if (code === null || code === undefined) return 'clear';
    if (code >= 95) return 'storm';
    if ((code >= 71 && code <= 77) || code === 85 || code === 86) return 'snow';
    if ((code >= 51 && code <= 67) || (code >= 80 && code <= 82)) return 'rain';
    if (code === 45 || code === 48) return 'fog';
    if (code === 3) return 'cloud';
    return (gust ?? 0) >= 50 ? 'wind' : code === 2 ? 'cloud' : 'clear';
}

// --- choosing --------------------------------------------------------------------------------------------------
export interface BackdropAsk {
    /** the speaker's key (anchor, science, weather…) */
    speaker: string;
    /** the producer's own choice for this line, if it made one: it wins */
    place?: string | null;
    /** the story's topics, most important first: this vocabulary, or anything TOPIC_ALIASES knows */
    topics?: string[] | null;
    /** the line's tags (rain, cold): the only weather a place that is not here can have */
    tags?: string[] | null;
    heavy?: boolean;
    /** the weather here, now (weatherOf the feed's code) */
    localWeather?: Weather;
}
export interface BackdropChoice { place: Place; weather: Weather; why: 'asked' | 'topic' | 'desk' | 'studio' }

/** Times the chooser had topics and found no place for them: the list to read before drawing a new place. */
export const misses: { topics: string[]; speaker: string; fell: string }[] = [];
let onMiss: ((m: (typeof misses)[number]) => void) | null = null;
/** Have misses reported somewhere durable (a log, an endpoint) as well as kept in `misses`. */
export const reportMisses = (fn: typeof onMiss) => (onMiss = fn);

export const topicOf = (label: string): Topic | null => {
    const k = label.trim().toLowerCase();
    return (TOPICS as readonly string[]).includes(k) ? (k as Topic) : (TOPIC_ALIASES[k] ?? null);
};

export function chooseBackdrop(ask: BackdropAsk): BackdropChoice {
    const weatherAt = (p: Place): Weather => {
        if (p.local) return ask.localWeather ?? 'clear';
        const tags = ask.tags ?? [];
        return tags.includes('storm') ? 'storm' : tags.includes('rain') ? 'rain' : tags.includes('snow') || tags.includes('cold') ? 'snow' : tags.includes('fog') ? 'fog' : tags.includes('wind') ? 'wind' : 'clear';
    };
    const done = (place: Place, why: BackdropChoice['why']): BackdropChoice => ({ place, weather: weatherAt(place), why });
    const usable = (p: Place) => !ask.heavy || p.heavy;

    if (ask.place && PLACES[ask.place] && usable(PLACES[ask.place])) return done(PLACES[ask.place], 'asked');
    if (ask.speaker === 'anchor') return done(PLACES.studio, 'studio');

    // the best place for the story's topics: earlier topics (the story's, and the place's) count more
    const topics = (ask.topics ?? []).map(topicOf).filter((t): t is Topic => !!t);
    const sober = topics.length > 0 && NO_PLACE.includes(topics[0]);   // led by a war or a disaster: no location
    let best: Place | null = null;
    let score = 0;
    for (const p of Object.values(PLACES)) {
        if (!usable(p) || sober) continue;
        const s = topics.reduce((n, t, i) => { const at = p.topics.indexOf(t); return at < 0 ? n : n + (1 / (i + 1)) * (1 / (at + 2) + 0.5); }, 0);
        if (s > score) { best = p; score = s; }
    }
    if (best) return done(best, 'topic');

    const home = Object.values(PLACES).find((p) => p.desks.includes(ask.speaker) && usable(p));
    const fell = home ?? PLACES.studio;
    if ((ask.topics ?? []).length && !sober) {
        const miss = { topics: [...(ask.topics ?? [])], speaker: ask.speaker, fell: fell.key };
        misses.push(miss);
        if (misses.length > 200) misses.shift();
        onMiss?.(miss);
    }
    return done(fell, home ? 'desk' : 'studio');
}
