// Shapes of the data the Laravel side sends (see app/Services/DashboardData.php).

export interface Weather {
    current: { temp: number; feels: number; humidity: number; code: number; is_day: boolean;
        wind: number; gust: number; dir: number; precip: number; at: number };
    today: { t: number; max: number; min: number; code: number; sunrise: number; sunset: number;
        wind_max: number; gust_max: number } | null;
}
export interface Place {
    id: number; name: string; region: string | null; country: string | null;
    lat: number; lon: number; timezone: string; is_home: boolean; weather: Weather | null;
    layer: 'here' | 'regular' | 'favorite' | 'noticed'; kind: 'city' | 'hub' | 'community' | 'outdoors' | 'region';
    hub: { id: number; name: string | null } | null;
    clock: { offset: number; next: { at: string; offset: number } | null };
    air: { aqi: number | null; pm25: number | null; uv: number | null } | null;
    webcams: Webcam[];
}
export interface Webcam { name: string; image: string; source: string; distance_km: number | null }
export interface HourRow { t: number; temp: number; rain: number; code: number; wind: number; gust: number; dir: number }
export interface DayRow { t: number; max: number; min: number; code: number; sunrise: number; sunset: number; wind_max: number; gust_max: number;
    rain?: number | null; dir?: number | null; uv?: number | null }
export interface Forecast { current: Weather['current']; hourly: HourRow[]; daily: DayRow[] }

export interface WWEvent {
    id: number; kind: 'earthquake' | 'gdacs' | 'storm' | 'space_alert'; title: string; severity: number;
    magnitude: number | null; lat: number | null; lon: number | null; at: string; url: string | null;
    type: string | null; type_name: string | null; place: string | null; message: string | null;
}
export interface Headline { id: number; title: string; summary: string | null; url: string | null; source: string; at: string;
    original?: string | null; language?: string; translating?: boolean }
export interface Launch {
    id: string; name: string; net: string; status: string | null; status_name: string | null; provider: string | null;
    rocket: string | null; mission: string | null; mission_description: string | null; orbit: string | null;
    pad: string | null; location: string | null; latitude: number | null; longitude: number | null;
    image: string | null; webcast: string | null;
}
export interface Iss { current: { lat: number; lon: number; alt_km: number; speed_kmh: number; visibility: string; at: number };
    track: [number, number, number][] }
export interface Aircraft { lat: number; lon: number; flight: string | null; type: string | null; desc: string | null; alt_ft: number | null }
export interface GlobeData { events: WWEvent[]; launches: Launch[]; iss: Iss | null; aircraft?: Aircraft[] }
export interface Bands {
    updated: string; solar_flux: number; a_index: number; k_index: number; sunspots: number; xray: string;
    solar_wind: number; magnetic_field: number; geomag_field: string; signal_noise: string; aurora: number;
    bands: Record<string, { day: string; night: string }>;
    vhf: { name: string; location: string; status: string }[];
}
export interface SeriesChart { points: [number, number][]; band: [number, number] | null; mean: number | null }
export interface Space {
    kp: { t: string; v: number }[]; bands: Bands | null; alerts: WWEvent[];
    wind?: { speed: SeriesChart; density: SeriesChart; bz: SeriesChart }; kp_forecast?: { t: number; kp: number; scale: string | null }[];
    cmes?: { cmes: { id: string; at: string; speed: number | null; type: string | null; url: string | null }[]; arrivals: { arrival: number; kp: (number | null)[]; url: string | null; glancing: boolean }[] } | null;
    aurora?: { place: string; chance: number }[];
    wspr?: { band: string; spots: number; stations: number; far_km: number; z: number | null }[];
    small?: { close: { name: string; at: number; ld: number; kms: number; size_m: number }[]; fireballs: { at: number; energy_kt: number; lat: number | null; lon: number | null; alt_km: number | null }[] } | null;
}
export interface SummaryItem { content: string; model: string; seconds: number; at: string }
export interface Summaries { world_brief: SummaryItem | null; space_brief: SummaryItem | null; locations_brief: SummaryItem | null }
export interface SourceRow {
    key: string; name: string; category: string; role: string; poll_minutes: number; schedule: string; health: 'ok' | 'stale' | 'failing';
    last_success_at: string | null; last_item_count: number | null; last_error: string | null; consecutive_failures: number;
}
export interface Home { id: number; name: string; timezone: string; forecast: Forecast | null }

export interface Finding { key: string; feed: string; level: 'major' | 'notable' | 'info'; text: string; value: number }
export interface ReportItem { key: string; feed: string; level: 'major' | 'notable' | 'info'; text: string;
    first_seen: string; expires: string; new: boolean }
export interface Report { id: number; content: string; model: string; seconds: number; at: string; since?: string | null;
    quiet: boolean; findings: Finding[]; headline_count: number; items?: ReportItem[] | null }
export interface Situation { latest: Report | null; previous: Report | null }
export interface Quote { symbol: string; name: string; group: string; currency: string | null; price: number;
    prev_close: number | null; change_pct: number | null; month_pct: number | null; spark: number[]; at: number; exchange_tz: string | null }
export interface Markets {
    quotes: Quote[]; updated: string | null;
    fear_greed: { value: number; label: string; yesterday: number | null; week_ago: number | null; history: number[] } | null;
    bitcoin_network: { fees: { fastestFee: number; halfHourFee: number; hourFee: number; economyFee: number }; height: number;
        mempool_tx: number | null; mempool_vsize_mb: number | null } | null;
}
export interface Trending {
    wikipedia: { date: string; articles: { title: string; views: number; url: string }[] } | null;
    hackernews: { id: number; title: string; url: string; score: number; comments: number; discuss: string }[];
    web?: Record<string, Headline[]>;   // Slashdot, Fark, Blue's News…
}
export interface ServiceTile { name: string; indicator: 'none' | 'minor' | 'major' | 'critical' | 'maintenance' | 'unknown';
    description: string | null; incidents: { title: string; impact: string | null; status: string | null; url: string | null; updated: string | null }[] }
export interface CyberEvent { id: number; title: string; severity: number; at: string; url: string | null; data: Record<string, any> }
export interface Cyber {
    infocon: { status: string; since: string } | null;
    kev: { total?: number; added_7d?: number; recent: CyberEvent[] };
    breaches: CyberEvent[];
    ransomware: { last_24h?: number; by_sector?: Record<string, number>; top_groups?: Record<string, number>; critical: CyberEvent[] };
    internet: CyberEvent[];
    headlines: Headline[];
    products: { id: number; title: string; url: string | null; source: string; at: string | null }[];
}

export interface OddsMarket { provider: 'polymarket' | 'manifold'; id: string; event: string; question: string; option: string | null;
    prob: number; change_24h: number | null; vol24_usd: number; vol24_mana?: number; tag: string; ends: string | null; url: string | null; topics: string[] }
export interface SearchTrend { countries?: string[]; query: string; traffic: number; started: string; sports: boolean; news: { title: string; url: string; source: string }[]; topics: string[] }
export interface Pulse {
    markets: OddsMarket[];
    searches: Record<string, SearchTrend[]>;
    wikipedia: { date: string; spikes: { title: string; views: number; url: string; typical: number; ratio: number; topics: string[] }[] } | null;
    bluesky: {
        posts_last_hour: number; baseline_hours: number; updated: number | null;
        hashtags: BskyRow[]; hashtags_rising: BskyRow[]; links: BskyRow[]; links_rising: BskyRow[];
        topic_counts: Record<string, number>; topic_posts: { text: string; topics: string[]; lang: string; at: string; url: string }[];
    } | null;
    mastodon: { instance: string; tags: { tag: string; url: string; accounts: number }[]; links: { title: string; url: string; source: string; accounts: number }[] } | null;
    topics: string[];
}

export interface Warning { id: string; source: string; country: string | null; event: string; event_en?: string; level: number;
    urgency: string | null; headline: string; area: string; summary: string; starts: string | null; expires: string | null;
    location_id: number | null; place: string | null; url: string; language: string }
export interface OfficialItem { id: number; title: string; url: string | null; source: string; published_at: string | null; topics: string[] }
export interface Official {
    headlines: OfficialItem[];
    travel_changes: { country: string; from: number; to: number; label: string; url: string; at: string }[];
    do_not_travel: string[];
    mexico_level: number | null;
}

export interface NarrationLine { text: string; url: string | null; seconds: number | null; at: string }
export interface NarrationSettings { enabled: boolean; quiet_from: string; quiet_to: string; volume: number; unmute_at?: number }

export interface ClaimMention { at: string; kind: 'news' | 'social'; source: string | null; title: string; url: string | null; resurfaced: boolean; silent_days: number | null }
export interface Claim { id: number; text: string; first_seen: string; last_seen: string; news: number; social: number;
    resurfaced_count: number; last_resurfaced: string | null; mentions: ClaimMention[] }

export interface SkyEvent { date: string; time: string | null; kind: 'moon' | 'season' | 'eclipse' | 'meteor' | 'holiday'; title: string; detail: string | null; at: string }
export interface Sky { today: string; events: SkyEvent[]; holidays_today: SkyEvent[]; holidays_tomorrow: SkyEvent[] }

export interface BskyRow { key: string; authors_1h: number; avg_hour: number; ratio: number | null; title?: string | null; domain?: string }

/** A story: one event's coverage across outlets (Stories service). */
export interface StoryCard {
    id: number; title: string; known: string[]; lead?: string | null; thread: string | null;
    status: 'breaking' | 'developing' | 'steady' | 'fading' | 'unconfirmed'; confirmed: boolean; update: string | null;
    kind: string | null; places: string[]; sources: number; importance: number; first: string | null; last: string | null;
    written: string | null; model: string | null; topics: string[]; countries: string[]; happened: string | null; echo: number; echo_recent: number; image: StoryImage | null; mood?: string;
}
/** A linked image (not stored by the newsroom) and its credit. */
export interface StoryImage { url: string; kind: 'outlet' | 'wikipedia'; alt: string | null; credit: string; credit_url: string | null; licence: string | null; title?: string }

export interface StoryFull extends StoryCard {
    items: { id: number; title: string; url: string | null; source: string; source_key: string; at: string | null; wiki: boolean }[];
    articles?: { id: number; title: string; url: string | null; source: string; words: number; from: 'page' | 'feed'; at: string | null; text: string }[];
    terms?: Record<string, number>;
    facts?: { text: string; claimed_by: string | null; tier: 'article' | 'summary' | 'data'; source: string | null; url: string | null; at: string | null }[];
    cards: { summary: string; when: string | null; where: string[]; who: string[]; numbers: string[]; says: string[]; source: string | null; url: string | null; confidence: string | null; model: string | null }[];
    wiki: { text: string; topics: string[]; category: string | null; sources: { name: string; url: string }[]; links: string[]; date: string }[];
    /** What the story covers (Services\Scopes): set by code, the model or by hand; `widened` = the last time it grew. */
    scope?: StoryScope | null;
    entities?: { kind: 'person' | 'org' | 'place'; name: string }[];
    /** Direct links: `reported` false = a bears_on link, our reading of the facts, not reported anywhere. */
    links?: { id: number; title: string; status: string; relation: 'related' | 'bears_on'; note: string | null; reported: boolean }[];
    cluster?: { label: string; holds: string[]; stories: { id: number; title: string; status: string; importance: number }[] } | null;
}
export interface StoryScope {
    event: string | null; who: string[]; where: string[]; from: string | null; until: string | null; includes: string[]; excludes: string[];
    by: string; locked: string[]; updated: string | null; widened: { at: string | null; how: string } | null;
}

/** The Broadcast: one edition, in segments of spoken lines (ProduceBroadcast). */
/** Something shown on screen while a line is spoken (supplemental: never the line's own words again). */
export interface BroadcastVisual { type: string; [k: string]: any }
export interface BroadcastLine { speaker: string; name: string; role: string; text: string; url: string | null; seconds: number; chyron?: string; kicker?: string; visuals?: BroadcastVisual[]; story_id?: number;
    mood?: string; beats?: [number, string][]; gestures?: [number, string][]; tags?: string[]; avatar?: Record<string, unknown> | null;
    topics?: string[]; place?: string; events?: string[];
    /** The Rounds and The Long Way Round: where the travelling map is, and what comes over it (lib/travel.ts) */
    stop?: import('@/lib/travel').Stop; cues?: import('@/lib/travel').Cue[] }
export interface BroadcastSegment {
    key: string; title: string; lines: BroadcastLine[];
    visual: BroadcastVisual;
    place?: boolean;   // a report in the places programme (one of the Regulars)
}
export interface BroadcastEdition { id: number; show?: string; title?: string; brand?: string | null; dressed?: string | null; parent_id?: number | null; edition: string; date: string; seconds: number; model: string | null; produced: string; segments: BroadcastSegment[] }

/** An early-warning watch (app/Watches). */
export interface WatchItem {
    id: number; kind: string; level: 'quiet' | 'heads_up' | 'urgent'; title: string; detail: string | null; why: string | null;
    confidence: 'official' | 'measured' | 'reported' | 'unconfirmed'; official: boolean; url: string | null;
    place: string | null; place_id: number | null; lat: number | null; lon: number | null; since: number; seen: number; ended: number | null;
}
export interface Watches {
    open: WatchItem[]; learning_until: string | null; quiet?: WatchItem[]; ended?: WatchItem[];
    push?: { level: string; on: boolean; server: string; topic: string | null };
}

/** One thing on the map (app/Support/Layers.php). */
export interface MapFeature { id: string; layer: string; lat: number; lon: number; title: string; size: number; at: number | null; url: string | null; detail: string | null }

/** What's around a place (DashboardData::around). */
export interface AroundEvent { title: string; km: number; dir: string; at: number; url: string | null; mag: number | null; kind: string; severity: number; detail: string | null }
export interface Reading { v: number; z: number | null; band: [number, number] | null }
export interface Around {
    profile: { coastal: boolean; sea: { name: string; lat: number; lon: number } | null; airport: string | null; quake_km: number; mesh_km: number };
    ground: AroundEvent[]; nature: AroundEvent[];
    sea?: { name: string; now: { wave_height?: number; wave_period?: number; sea_surface_temperature?: number; wave_direction?: number } | null;
        next: { t: number; waves: number | null; period: number | null; swell: number | null }[]; waves: Reading | null; temp: Reading | null;
        buoy: { name: string; km: number; summary: string | null; url: string | null } | null };
    air?: { aqi: Reading; dust: number; pm2_5: number | null; aod: number | null; cause: string };
    cape: Reading | null; river: Reading | null; watches: WatchItem[]; layers?: Record<string, MapFeature[]>;
}
