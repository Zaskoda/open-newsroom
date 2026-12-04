/**
 * Where the sun is overhead right now, and how high it stands anywhere (degrees). Standard
 * low-precision formulas (declination + equation of time): good to a fraction of a degree,
 * which is plenty for a day/night map.
 */
const rad = Math.PI / 180;

export function dayOfYear(d: Date): number {
    return Math.floor((Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate()) - Date.UTC(d.getUTCFullYear(), 0, 0)) / 86_400_000);
}

/** ISO-8601 week number (UTC). */
export function isoWeek(d: Date): number {
    const t = new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate()));
    const day = t.getUTCDay() || 7;
    t.setUTCDate(t.getUTCDate() + 4 - day);
    return Math.ceil(((t.getTime() - Date.UTC(t.getUTCFullYear(), 0, 1)) / 86_400_000 + 1) / 7);
}

/** The point on Earth where the sun is directly overhead: {lat, lon} in degrees. */
export function subsolarPoint(d: Date): { lat: number; lon: number } {
    const n = dayOfYear(d);
    const g = (2 * Math.PI / 365) * (n - 1 + (d.getUTCHours() - 12) / 24);
    // declination and equation of time (NOAA's Fourier approximation)
    const decl = 0.006918 - 0.399912 * Math.cos(g) + 0.070257 * Math.sin(g) - 0.006758 * Math.cos(2 * g)
        + 0.000907 * Math.sin(2 * g) - 0.002697 * Math.cos(3 * g) + 0.00148 * Math.sin(3 * g);
    const eot = 229.18 * (0.000075 + 0.001868 * Math.cos(g) - 0.032077 * Math.sin(g) - 0.014615 * Math.cos(2 * g) - 0.040849 * Math.sin(2 * g));
    const minutes = d.getUTCHours() * 60 + d.getUTCMinutes() + d.getUTCSeconds() / 60;
    let lon = -(minutes + eot - 720) / 4;
    lon = ((lon + 540) % 360) - 180;
    return { lat: decl / rad, lon };
}

/** Sun altitude (degrees) at a place, given the subsolar point. */
export function sunAltitude(lat: number, lon: number, sun: { lat: number; lon: number }): number {
    const s = Math.sin(lat * rad) * Math.sin(sun.lat * rad) + Math.cos(lat * rad) * Math.cos(sun.lat * rad) * Math.cos((lon - sun.lon) * rad);
    return Math.asin(Math.max(-1, Math.min(1, s))) / rad;
}
