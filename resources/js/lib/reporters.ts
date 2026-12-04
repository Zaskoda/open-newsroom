/**
 * The newsroom's glue around the reporter faces (components/reporter, kept exactly as the kit ships it, so new
 * animals and clothes drop straight in).
 *
 * - Every face always has a mood: there is no neutral one. Broadcast lines carry theirs (moods that change
 *   sentence by sentence, from the producer); elsewhere the page chooses one from what it shows.
 * - A member's face is their saved avatar (Cast page), or the kit's lookFor(name, desk) when they have none.
 */
import type { Ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { ANIMALS } from '@/components/reporter/animals.js';
import { dressFor, lookFor } from '@/components/reporter/cast.js';

export interface Look { animal: string; variant: string | null; outfit: string; outfitColor?: string | null; accent?: string | null; hat?: string | null; hatColor?: string | null; extras: string[] }
export interface FaceMember { key: string; name: string; role: string; avatars: Look[] }
export interface FaceHandle { play: (name: string) => boolean; setVoice: (level: number | null) => void }
export type Mood = 'level' | 'warm' | 'amused' | 'excited' | 'curious' | 'surprised' | 'concerned' | 'skeptical' | 'stern' | 'grave' | 'urgent';

/** Each cast member's desk, for the kit's default clothes (DESK_OUTFITS). */
export const DESK: Record<string, string> = { anchor: 'politics', world: 'world', americas: 'world', business: 'finance', science: 'science', politics_world: 'politics', politics_us: 'politics',
    trends: 'culture', weather: 'weather', sports: 'sport', analyst: 'tech' };

/** The moods where light gestures (ear flicks, a glance) would make light of the news. */
export const HEAVY: Mood[] = ['grave', 'stern', 'concerned', 'urgent'];

export const known = (look: Look | null | undefined): look is Look => !!look && look.animal in ANIMALS;

/** A member's face: a saved avatar that this build can draw (a random one of several if `pick`), or the kit's default. */
export function lookOf(member: { key: string; name: string; avatars?: Look[] } | null | undefined, pick = false): Look {
    const saved = (member?.avatars ?? []).filter(known);
    if (saved.length) return saved[pick ? Math.floor(Math.random() * saved.length) : 0];
    return lookFor(member?.name ?? 'Newsroom', DESK[member?.key ?? ''] ?? undefined) as Look;
}

/** The face of a member by key (anchor, analyst…), from the pages' shared `faces`. */
export function faceOf(key: string): { member: FaceMember | null; look: Look } {
    const faces = (usePage().props as unknown as { faces?: Record<string, FaceMember> }).faces ?? {};
    const member = faces[key] ?? null;
    return { member, look: lookOf(member) };
}

/**
 * A look as props for the kit's <reporter-face> (its wrapper types colours and hats as strings with a null default,
 * which TypeScript reads as "string"; the kit itself treats null as "none"). Use: v-bind="bind(look)".
 */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
export const bind = (look: Look): any => look;

/** Dressed for the story: the kit's dressFor (live → headset, rain → raincoat, cold → winter coat). */
export const dressed = (look: Look, tags: string[] = []): Look => dressFor(look, tags) as Look;

/** The mood at a point in a line from its beats ([[fraction, mood]…]); before the first, the line's own. */
export function moodAt(beats: [number, string][] | undefined, base: string, p: number): Mood {
    let m = base;
    for (const [at, mood] of beats ?? []) if (p >= at) m = mood;
    return m as Mood;
}

/** A rough mood for any text (Ask answers, narration lines), with the same words as the producer's Moods.php. */
const WORDS: [Mood, RegExp][] = [
    ['grave', /\b(kill(s|ed|ing)?|dead|deaths?|died|massacre|genocide|victims?|casualt|murder|famine|war\b|bomb|airstrikes?|hostages?|wounded|injured)/i],
    ['urgent', /\b(breaking|evacuat|emergency|developing)/i],
    ['stern', /\b(convicted|guilty|charged|court|ruling|ruled|jury|fraud|corruption|arrested|sanction|investigat|accused|illegal)/i],
    ['concerned', /\b(warnings?|alert|risk|threat|fears?|worr|shortage|outbreak|disease|inflation|flood|drought|heat ?wave|bleaching|storm|crisis|toxic|danger|unhealthy|offline|failed)/i],
    ['skeptical', /\b(claims?|alleg|unproven|disputed|denie[sd]|bets?|odds|rumou?r|unverified)/i],
    ['surprised', /\b(unexpected|surpris|upset|stunn|twist|sudden)/i],
    ['excited', /\b(record|wins?|won|victory|breakthrough|launch|historic|crowned|milestone|approved|rescued)/i],
    ['curious', /\b(scien|study|research|discover|telescope|asteroid|satellite|space|planet|aurora|solar|why|how)/i],
    ['warm', /\b(community|families|volunteer|help|recover|holiday|thanksgiving|christmas|festival|welcome|celebrat)/i],
];
export function moodOfText(text: string | null | undefined, fallback: Mood): Mood {
    for (const [mood, re] of WORDS) if (re.test(text ?? '')) return mood;
    return fallback;
}

/**
 * Drive a face's mouth from real speech: reads the loudness of an <audio> element through Web Audio and feeds
 * setVoice(0..1) every frame while it plays. Falls back silently (the made-up voice) where Web Audio isn't
 * allowed. Returns a stop function.
 */
export function followVoice(audio: HTMLAudioElement, face: Ref<FaceHandle | null>): () => void {
    let ctx: AudioContext | null = null;
    let analyser: AnalyserNode | null = null;
    let raf = 0;
    try {
        ctx = new AudioContext();
        const src = ctx.createMediaElementSource(audio);
        analyser = ctx.createAnalyser();
        analyser.fftSize = 512;
        src.connect(analyser);
        analyser.connect(ctx.destination);
    } catch {
        return () => {};
    }
    const buf = new Uint8Array(analyser.fftSize);
    let level = 0;
    const tick = () => {
        raf = requestAnimationFrame(tick);
        if (!face.value || audio.paused) return;
        analyser!.getByteTimeDomainData(buf);
        let sum = 0;
        for (let i = 0; i < buf.length; i++) { const v = (buf[i] - 128) / 128; sum += v * v; }
        level = Math.max(Math.sqrt(sum / buf.length) * 4, level * 0.82);   // quick attack, gentle release
        face.value.setVoice(Math.min(1, level));
    };
    audio.addEventListener('play', () => { void ctx?.resume(); });
    raf = requestAnimationFrame(tick);
    return () => { cancelAnimationFrame(raf); face.value?.setVoice(null); void ctx?.close(); };
}

/**
 * Split a spoken line into caption pages of at most `max` characters, so every word of it is shown and nothing is
 * ever cut off with "…". Pages break at sentence ends where they can; a sentence longer than a page breaks at a
 * clause (a comma, a colon, a dash) and only then between words. A full stop inside a number ("2.46", "1.26.0") or
 * after an initial or a title ("U.S.", "Dr.") is not a sentence end.
 */
/**
 * How long a piece of caption takes to SAY, in characters of ordinary prose. The captions turn their pages by how far
 * the voice is through the line; weighting pages by their written length made number-heavy lines (the planet's vitals:
 * "1.499°C", "29.11°C", "+3.02 ppm") run far ahead of the voice, because seven characters on screen are five words aloud.
 */
export function spokenWeight(text: string): number {
    let w = text.length;
    w += (text.match(/\d/g)?.length ?? 0) * 4;             // a digit is a word: "nine", "ninety"
    w += (text.match(/\d\.\d/g)?.length ?? 0) * 5;         // "point"
    w += (text.match(/°\s?[CF]\b/g)?.length ?? 0) * 13;     // "degrees Celsius"
    w += (text.match(/°(?!\s?[CF]\b)/g)?.length ?? 0) * 7;  // "degrees"
    w += (text.match(/%/g)?.length ?? 0) * 7;               // "percent"
    w += (text.match(/[$€£]/g)?.length ?? 0) * 7;           // "dollars"
    w += (text.match(/\d\s?[–-]\s?\d/g)?.length ?? 0) * 2; // "to" in a range
    w += (text.match(/\b(?:ppm|km\/h|mph|kt|AQI|CO2|UTC)\b/g)?.length ?? 0) * 10;   // spelled out or said in full
    w += (text.match(/[.,;:!?]/g)?.length ?? 0) * 2;        // the pause at a mark
    return w;
}

export function captionPages(text: string, max = 170): string[] {
    const sentences: string[] = [];
    let cur = '';
    for (const word of text.trim().split(/\s+/).filter(Boolean)) {
        cur += (cur ? ' ' : '') + word;
        const ends = /[.!?]+["”’')\]]*$/.test(word) && !/^(?:[A-Za-z]\.)+$|^(?:Mr|Mrs|Ms|Dr|St|Sr|Jr|Gen|Col|Lt|Sen|Rep|Gov|Prof|vs|No|approx|est)\.$/i.test(word);
        if (ends) { sentences.push(cur); cur = ''; }
    }
    if (cur) sentences.push(cur);

    const pieces: string[] = [];
    for (let s of sentences) {
        while (s.length > max) {
            const head = s.slice(0, max + 1);
            let at = Math.max(head.lastIndexOf(', '), head.lastIndexOf('; '), head.lastIndexOf(': '), head.lastIndexOf(' — '), head.lastIndexOf(' – ')) + 1;
            if (at < max * 0.45) at = head.lastIndexOf(' ');     // no clause break in the second half: between words
            if (at <= 0) at = max;                              // one enormous word
            pieces.push(s.slice(0, at).trim());
            s = s.slice(at).trim();
        }
        if (s) pieces.push(s);
    }

    const out: string[] = [];
    for (const p of pieces) {
        if (out.length && out[out.length - 1].length + 1 + p.length <= max) out[out.length - 1] += ' ' + p;
        else out.push(p);
    }
    return out;
}
