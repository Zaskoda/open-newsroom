/**
 * The travelling map that The Rounds and The Long Way Round share (app/Support/Stops.php; components/ww/TravelStage.vue).
 *
 * Each line of those shows has a `stop` (where the map is and what can be shown there) and `cues` (what comes over
 * the map, from which words). Lines in a row with the same stop key are one VISIT. Between visits the map HOPS
 * (zooms out, travels, zooms back in: `between`), during a pause the player makes for it (`travelMs`), and the presenter slides
 * out and back in when the speaker changes or the stop's `group` does (The Long Way Round: a new leg).
 *
 * Everything here is pure and works from the playback clock (seconds into the line), so a recording and a live view
 * show the same picture at the same moment.
 */
import { X, Y } from '@/lib/geo';
import { spokenWeight } from '@/lib/reporters';

export interface Pin { name: string; lat: number; lon: number; temp?: number; code?: number }
export interface Stop {
    key: string; kind: 'place' | 'group' | 'overview' | 'leg'; group?: string; pins: Pin[];
    label?: string; tz?: string; cam?: { image: string; name?: string | null };
    current?: { temp?: number; code?: number; is_day?: boolean; feels?: number; humidity?: number };
    days?: { t: number; max: number; min: number; code: number; rain?: number | null }[]; notes?: string[];
    eyebrow?: string; title?: string; sub?: string; items?: string[];
}
export interface Cue { show: Phase; from?: string | null }
export type Phase = 'map' | 'cam' | 'now' | 'days' | 'notes' | 'list' | 'card';
/** A camera: the centre in map units (x = lon + 180, y = 90 − lat) and the width of the view in degrees of longitude. */
export interface View { x: number; y: number; w: number }

/** Every visit starts and ends on the map: this long at its start (a card comes in sooner) and at its end (seconds). */
export const INTRO = 0.6, INTRO_CARD = 0.25, TAIL = 0.5;
/** The presenter's slide out (ms): the pause between two visits is never shorter when the presenter changes. */
export const SLIDE_OUT = 450;

/**
 * What is over the map `t` seconds into a line. `first`/`last`: the line opens/closes its visit. A cue starts at the
 * words it names (`from`), placed by how long the words before it take to SAY (the captions' own measure).
 */
export function phaseAt(text: string, seconds: number, cues: Cue[] | undefined, t: number, first: boolean, last: boolean, card = false): Phase {
    if (last && t > seconds - Math.min(TAIL, seconds * 0.12)) return 'map';
    const total = spokenWeight(text) || 1;
    const intro = first ? Math.min(card ? INTRO_CARD : INTRO, seconds * 0.15) : 0;
    let phase: Phase = 'map';
    for (const c of cues ?? []) {
        const at = c.from ? text.indexOf(c.from) : 0;
        const start = Math.max(intro, at > 0 ? (spokenWeight(text.slice(0, at)) / total) * seconds : 0);
        if (t >= start) phase = c.show;
    }
    return phase;
}

/** The box round some pins, in map units: [x0, y0, x1, y1]. */
function box(pins: Pin[]): [number, number, number, number] | null {
    if (!pins.length) return null;
    const xs = pins.map((p) => X(p.lon)), ys = pins.map((p) => Y(p.lat));
    return [Math.min(...xs), Math.min(...ys), Math.max(...xs), Math.max(...ys)];
}

/** How wide a place is seen (degrees of longitude): a pin with its region round it. */
export const PLACE_SPAN = 24;

/**
 * Where the camera goes for a stop. `aspect`: the map's width over its height. `aside`: something covers the left
 * of the map (a card, a webcam), so what the stop is about goes in the right part (a pin at three quarters across).
 * `all`: every pin of the show (an overview frames them). Returns null when there is nowhere to go (no coordinates):
 * the camera stays.
 */
export function viewOf(stop: Stop | null, all: Pin[], aspect: number, aside: boolean): View | null {
    if (!stop) return null;
    const pins = stop.kind === 'overview' ? all : stop.pins;
    const b = box(pins);
    if (!b) return null;
    const single = stop.kind === 'place' || (b[2] - b[0] < 2 && b[3] - b[1] < 2);
    const min = single ? PLACE_SPAN : stop.kind === 'group' ? 30 : 46;
    const bw = b[2] - b[0], bh = b[3] - b[1];
    // the share of the view the content may use: all of it (with a margin), or the right part
    const room = aside ? (single ? 0.44 : 0.36) : 0.8;
    let w = Math.max(min, bw / room, (bh / 0.62) * aspect);
    w = Math.min(w, 330);
    const cx = (b[0] + b[2]) / 2, cy = (b[1] + b[3]) / 2;
    // aside: a pin at 74% across; several places between about half-way and 87% (their names go to the right of the pins)
    const x = aside ? cx - w * (single ? 0.24 : 0.19) : cx;
    return { x, y: cy, w };
}

/** Distance between two views, in degrees (the zoom counts too). */
const apart = (a: View, b: View) => Math.hypot(a.x - b.x, a.y - b.y) + Math.abs(Math.log2(a.w / b.w)) * 8;

/** How long the map takes to travel from one view to another (ms): short hops quickly, a continent away in two seconds. */
export function travelMs(a: View | null, b: View | null): number {
    if (!a || !b) return 0;
    const d = apart(a, b);
    if (d < 0.5) return 0;
    return Math.round(800 + 1300 * Math.min(1, d / 90));
}

const ease = (t: number) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);   // in and out, no overshoot
const clamp01 = (t: number) => Math.min(1, Math.max(0, t));

/** How wide the view gets at the top of a hop: both places in sight with room round them, and always a little wider
 *  than either end (so even two neighbouring ski areas are a small hop, not a slide). */
export function hopWidth(a: View, b: View, aspect = 2): number {
    const dx = Math.abs(a.x - b.x), dy = Math.abs(a.y - b.y);
    return Math.min(330, Math.max(Math.max(a.w, b.w) * 1.35, dx * 1.5 + 6, dy * 1.5 * aspect + 6));
}

/**
 * The camera `t` (0..1) of the way from `a` to `b`.
 * A HOP (between two stops): zoom out to `hopWidth` over the first ~40%, travel across while high (most of the
 * movement happens in the middle), zoom back in over the last ~40%; each part eased, the zoom on a log scale so it
 * feels even. The same time as before (the player's pauses are unchanged): only the path differs.
 * A SHIFT (`hop` false: the same stop, something came or went over the map): a plain eased move.
 */
export function between(a: View, b: View, t: number, hop = true, aspect = 2): View {
    t = clamp01(t);
    if (!hop) {
        const e = ease(t);
        return { x: a.x + (b.x - a.x) * e, y: a.y + (b.y - a.y) * e, w: a.w + (b.w - a.w) * e };
    }
    const peak = hopWidth(a, b, aspect);
    const lw = (w0: number, w1: number, k: number) => Math.exp(Math.log(w0) + (Math.log(w1) - Math.log(w0)) * ease(clamp01(k)));
    const w = t < 0.5 ? lw(a.w, peak, t / 0.4) : lw(peak, b.w, (t - 0.6) / 0.4);
    const m = ease(clamp01((t - 0.15) / 0.7));
    return { x: a.x + (b.x - a.x) * m, y: a.y + (b.y - a.y) * m, w };
}

/** Is there a picture for this phase at this stop? (The player falls back to the map, or the reading, when not.) */
export function canShow(stop: Stop | null, phase: Phase, camOk: boolean): Phase {
    if (!stop) return 'map';
    switch (phase) {
        case 'cam': return stop.cam && camOk ? 'cam' : stop.current?.temp != null ? 'now' : 'map';
        case 'now': return stop.current?.temp != null ? 'now' : 'map';
        case 'days': return stop.days?.length ? 'days' : canShow(stop, 'cam', camOk);
        case 'notes': return stop.notes?.length ? 'notes' : 'map';
        case 'list': return stop.pins.length ? 'list' : 'map';
        case 'card': return stop.title ? 'card' : 'map';
        default: return 'map';
    }
}

/** A webcam's address with a cache-breaker fixed when the page loaded (so the recorder's pre-load is the same file). */
const CAM_T = Math.floor(Date.now() / 60_000);
export const camUrl = (image: string) => `${image}${image.includes('?') ? '&' : '?'}t=${CAM_T}`;
