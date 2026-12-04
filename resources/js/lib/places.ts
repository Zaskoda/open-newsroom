/** Time-zone and layer helpers for places. Offsets are minutes from UTC (from the server). */
import type { Place } from '@/types/ww';

export const LAYER_LABEL: Record<Place['layer'], string> = { here: 'Here', regular: 'Regulars', favorite: 'Favorites', noticed: 'Noticed' };
export const KIND_LABEL: Record<Place['kind'], string> = { city: 'City', hub: 'Hub', community: 'Community', outdoors: 'Outdoors', region: 'Region' };
export const KIND_ICON: Record<Place['kind'], string> = { city: '🏙️', hub: '🧭', community: '👥', outdoors: '🏔️', region: '🗺️' };

const hrs = (min: number) => {
    const h = Math.abs(min) / 60;
    return Number.isInteger(h) ? `${h} h` : `${h.toFixed(1)} h`;
};

/** "same time as you" / "1 h ahead" / "2 h behind", compared with Here. */
export function relativeTo(place: Place, here: Place | null | undefined): string {
    if (!here || place.id === here.id) return '';
    const d = place.clock.offset - here.clock.offset;
    return d === 0 ? 'same time as you' : d > 0 ? `${hrs(d)} ahead` : `${hrs(d)} behind`;
}

/** Short form for tight spaces: "=", "+1h", "−2h". */
export function relativeShort(place: Place, here: Place | null | undefined): string {
    if (!here || place.id === here.id) return '';
    const d = place.clock.offset - here.clock.offset;
    return d === 0 ? 'same' : `${d > 0 ? '+' : '−'}${hrs(d).replace(' ', '')}`;
}

export const utcLabel = (min: number) => `UTC${min >= 0 ? '+' : '−'}${Math.abs(min) / 60}`;

/** "Mar 8: moves to UTC−6" (+ how it compares with Here afterwards), or '' when it never changes. */
export function nextChange(place: Place, here: Place | null | undefined): string {
    const n = place.clock.next;
    if (!n) return '';
    const when = new Date(n.at).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
    const dir = n.offset > place.clock.offset ? 'forward' : 'back';
    let rel = '';
    if (here && here.id !== place.id) {
        const hereAt = here.clock.next && here.clock.next.at <= n.at ? here.clock.next.offset : here.clock.offset;
        const d = n.offset - hereAt;
        rel = d === 0 ? ', then same time as you' : `, then ${hrs(d)} ${d > 0 ? 'ahead' : 'behind'}`;
    }
    return `${when}: clocks go ${dir} to ${utcLabel(n.offset)}${rel}`;
}

/** The soonest daylight-saving change among a set of places, with every place it affects. */
export function soonestChange(places: Place[]): { at: string; names: string[] } | null {
    const withNext = places.filter((p) => p.clock.next);
    if (!withNext.length) return null;
    const first = withNext.map((p) => p.clock.next!.at).sort()[0];
    const day = first.slice(0, 10);
    return { at: first, names: withNext.filter((p) => p.clock.next!.at.slice(0, 10) === day).map((p) => p.name) };
}

/** Places ordered by their clocks: west to east (earliest local time first), then by name. */
export function byClock<T extends Place>(places: T[]): T[] {
    return [...places].sort((a, b) => a.clock.offset - b.clock.offset || a.name.localeCompare(b.name));
}

/** Places grouped into time-zone columns, west to east: [{ offset, places }]. */
export function zoneColumns<T extends Place>(places: T[]): { offset: number; places: T[] }[] {
    const m = new Map<number, T[]>();
    for (const p of byClock(places)) m.set(p.clock.offset, [...(m.get(p.clock.offset) ?? []), p]);
    return [...m.entries()].map(([offset, places]) => ({ offset, places }));
}
