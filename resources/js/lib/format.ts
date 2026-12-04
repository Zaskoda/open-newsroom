// Small formatting helpers used across widgets.

export const cToF = (c: number) => Math.round((c * 9) / 5 + 32);

export function temp(c: number | null | undefined): string {
    if (c === null || c === undefined) return '–';
    return `${Math.round(c)}°C / ${cToF(c)}°F`;
}

const COMPASS = ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];
/** Meteorological direction (where the wind comes FROM) → "ENE". */
export const compass = (deg: number) => COMPASS[Math.round(((deg % 360) / 22.5)) % 16];

/** Clock time in a time zone, e.g. "14:05". */
export function clock(date: Date, timeZone: string, seconds = false): string {
    return new Intl.DateTimeFormat('en-GB', { timeZone, hour: '2-digit', minute: '2-digit',
        ...(seconds ? { second: '2-digit' } : {}) }).format(date);
}
export function weekday(date: Date, timeZone: string): string {
    return new Intl.DateTimeFormat('en-US', { timeZone, weekday: 'short' }).format(date);
}
/** Offset vs UTC in hours for a zone at a moment, e.g. -6. */
export function utcOffset(date: Date, timeZone: string): number {
    const local = new Date(date.toLocaleString('en-US', { timeZone }));
    const utc = new Date(date.toLocaleString('en-US', { timeZone: 'UTC' }));
    return Math.round((local.getTime() - utc.getTime()) / 36e5);
}
export function hourInZone(date: Date, timeZone: string): number {
    return Number(new Intl.DateTimeFormat('en-GB', { timeZone, hour: '2-digit', hourCycle: 'h23' }).format(date));
}

/** "3 min ago", "2 h ago", "in 5 h" */
export function relative(iso: string | number, now = Date.now()): string {
    const t = typeof iso === 'number' ? iso * 1000 : Date.parse(iso);
    const s = Math.round((t - now) / 1000);
    const a = Math.abs(s);
    const v = a < 60 ? `${a}s` : a < 3600 ? `${Math.round(a / 60)} min` : a < 172800 ? `${Math.round(a / 3600)} h` : `${Math.round(a / 86400)} d`;
    return s < 0 ? `${v} ago` : `in ${v}`;
}

/** "T-2d 04:11:09" style countdown. */
export function countdown(iso: string, now = Date.now()): string {
    let s = Math.round((Date.parse(iso) - now) / 1000);
    const sign = s < 0 ? 'T+' : 'T-';
    s = Math.abs(s);
    const d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${sign}${d ? d + 'd ' : ''}${pad(h)}:${pad(m)}:${pad(sec)}`;
}

/** WMO weather codes (Open-Meteo) → label + glyph. */
export function weatherLabel(code: number, isDay = true): { label: string; icon: string } {
    const map: Record<number, [string, string, string?]> = {
        0: ['Clear', '☀️', '🌙'], 1: ['Mostly clear', '🌤️', '🌙'], 2: ['Partly cloudy', '⛅', '☁️'], 3: ['Overcast', '☁️'],
        45: ['Fog', '🌫️'], 48: ['Freezing fog', '🌫️'], 51: ['Light drizzle', '🌦️'], 53: ['Drizzle', '🌦️'], 55: ['Heavy drizzle', '🌧️'],
        61: ['Light rain', '🌦️'], 63: ['Rain', '🌧️'], 65: ['Heavy rain', '🌧️'], 66: ['Freezing rain', '🌧️'], 67: ['Freezing rain', '🌧️'],
        71: ['Light snow', '🌨️'], 73: ['Snow', '🌨️'], 75: ['Heavy snow', '❄️'], 77: ['Snow grains', '🌨️'],
        80: ['Showers', '🌦️'], 81: ['Showers', '🌧️'], 82: ['Violent showers', '⛈️'], 85: ['Snow showers', '🌨️'], 86: ['Snow showers', '❄️'],
        95: ['Thunderstorm', '⛈️'], 96: ['Thunderstorm, hail', '⛈️'], 99: ['Thunderstorm, hail', '⛈️'],
    };
    const [label, day, night] = map[code] ?? ['—', '·'];
    return { label, icon: !isDay && night ? night : day };
}

/** Severity 0–3 → status role + label. Colour is never used alone: always show the label/icon too. */
export const SEVERITY = [
    { role: 'good', label: 'Info', icon: '●' },
    { role: 'warning', label: 'Minor', icon: '▲' },
    { role: 'serious', label: 'Moderate', icon: '◆' },
    { role: 'critical', label: 'Major', icon: '■' },
] as const;
export const statusColor = (role: string) => `var(--color-${role})`;

/** Situation checks run at :05, :15, :25 … — the next one after `now`. */
export function nextCheck(now: Date): Date {
    const t = new Date(now);
    t.setSeconds(0, 0);
    t.setMinutes(t.getMinutes() + ((15 - (t.getMinutes() % 10)) % 10 || 10));
    return t;
}

// ---------------------------------------------------------------------------------------
// Colour scales. Colour is never the only cue: every caller also shows a sign, arrow or label.

/** Market direction → colour (green up, red down, grey flat). Direction, not good/bad. */
export const trendColor = (p: number | null | undefined) =>
    p === null || p === undefined || Math.abs(p) < 0.005 ? 'var(--color-ink-3)' : p > 0 ? 'var(--color-up)' : 'var(--color-down)';

/** Colour for a series by its overall change (first → last value). */
export const seriesTrendColor = (v: number[]) => (v.length > 1 ? trendColor(v[v.length - 1] - v[0]) : 'var(--color-series-1)');

/** NOAA planetary K-index levels (the same colours NOAA uses on its Kp chart). */
export function kpLevel(kp: number): { color: string; label: string } {
    if (kp >= 7) return { color: 'var(--color-critical)', label: 'severe storm' };
    if (kp >= 5) return { color: 'var(--color-serious)', label: 'storm' };
    if (kp >= 4) return { color: 'var(--color-warning)', label: 'active' };
    return { color: 'var(--color-good)', label: 'quiet' };
}

/** US EPA Air Quality Index categories. */
export function aqiLevel(aqi: number): { color: string; label: string } {
    if (aqi > 300) return { color: '#b0305c', label: 'hazardous' };
    if (aqi > 200) return { color: '#9085e9', label: 'very unhealthy' };
    if (aqi > 150) return { color: 'var(--color-critical)', label: 'unhealthy' };
    if (aqi > 100) return { color: 'var(--color-serious)', label: 'unhealthy for sensitive groups' };
    if (aqi > 50) return { color: 'var(--color-warning)', label: 'moderate' };
    return { color: 'var(--color-good)', label: 'good' };
}

/** WHO UV index categories. */
export function uvLevel(uv: number): { color: string; label: string } {
    if (uv >= 11) return { color: '#9085e9', label: 'extreme' };
    if (uv >= 8) return { color: 'var(--color-critical)', label: 'very high' };
    if (uv >= 6) return { color: 'var(--color-serious)', label: 'high' };
    if (uv >= 3) return { color: 'var(--color-warning)', label: 'moderate' };
    return { color: 'var(--color-good)', label: 'low' };
}

/** Crypto Fear & Greed: red (extreme fear) → green (extreme greed). */
export function fearGreedColor(v: number): string {
    if (v < 25) return 'var(--color-critical)';
    if (v < 45) return 'var(--color-serious)';
    if (v <= 55) return 'var(--color-warning)';
    return 'var(--color-up)';
}

/** Kiteboarding wind: rideable 12–25 kt (green), too strong (amber), too light (grey). */
export function kiteState(wind: number, gust: number): { color: string; label: string } {
    if (wind >= 12 && wind <= 25 && gust <= 30) return { color: 'var(--color-good)', label: 'rideable' };
    if (wind > 25 || gust > 30) return { color: 'var(--color-warning)', label: 'too strong' };
    return { color: 'var(--color-ink-3)', label: 'too light' };
}

/** SANS InfoCON threat level. */
export const infoconColor = (s: string | null | undefined) =>
    ({ green: 'var(--color-good)', yellow: 'var(--color-warning)', orange: 'var(--color-serious)', red: 'var(--color-critical)' })[s ?? ''] ?? 'var(--color-ink-3)';

/** Official warning level (CAP severity) → colour + word. Always shown with the word, never colour alone. */
export function warningLevel(level: number): { color: string; label: string } {
    return [
        { color: '#8a94a6', label: 'Minor' },
        { color: '#8a94a6', label: 'Minor' },
        { color: '#e8c547', label: 'Moderate' },
        { color: '#f08c3a', label: 'Severe' },
        { color: '#e66767', label: 'Extreme' },
    ][Math.max(0, Math.min(4, level))];
}

/** US travel advisory level 1–4 → colour (State Dept's own scheme: blue, yellow, orange, red). */
export function travelLevelColor(level: number): string {
    return ['#8a94a6', '#5b8def', '#e8c547', '#f08c3a', '#e66767'][Math.max(0, Math.min(4, level))];
}

/** "qwen9b" → "local qwen9b"; "claude-opus-5-5" → "Claude Opus 5.5". */
export function writtenBy(model: string | null | undefined): string {
    if (!model) return 'the analyst';
    const m = model.match(/^claude-(\w+)-(\d+)(?:-(\d+))?$/);
    return m ? `Claude ${m[1][0].toUpperCase()}${m[1].slice(1)} ${m[2]}${m[3] ? '.' + m[3] : ''}` : `local ${model}`;
}

/** "Happened" date of an event, relative when close: "today", "yesterday", "Mon Nov 23". YYYY-MM-DD in. */
export function happenedLabel(date: string | null | undefined): string {
    if (!date) return '';
    const d = new Date(date + 'T12:00:00');
    const days = Math.round((new Date(new Date().toDateString()).getTime() - new Date(d.toDateString()).getTime()) / 86_400_000);
    if (days <= 0) return 'today';
    if (days === 1) return 'yesterday';
    return d.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
}

/** "happened Mon Nov 23" for a one-day event, "since Mon Nov 23" when reports continued on later days. */
export function eventLabel(happened: string | null | undefined, last: string | null | undefined): string {
    if (!happened) return '';
    const multiDay = !!last && Date.parse(last) - Date.parse(happened + 'T23:59:59Z') > 86_400_000;
    return `${multiDay ? 'since' : 'happened'} ${happenedLabel(happened)}`;
}
