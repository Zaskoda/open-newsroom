/**
 * Moon phase from the date alone (mean synodic month from a known new moon, 2000-01-06 18:14 UTC).
 * Accurate to well under a day: plenty for "waxing crescent, 22 % lit". Same maths as App\Support\Moon.
 */
const SYNODIC = 29.530588853;
const REF_NEW_MOON = Date.UTC(2000, 0, 6, 18, 14) / 86_400_000;
const NAMES: [number, string][] = [
    [1.84566, 'New moon'], [5.53699, 'Waxing crescent'], [9.22831, 'First quarter'], [12.91963, 'Waxing gibbous'],
    [16.61096, 'Full moon'], [20.30228, 'Waning gibbous'], [23.99361, 'Last quarter'], [27.68493, 'Waning crescent'], [SYNODIC, 'New moon'],
];

export interface MoonPhase { age: number; illumination: number; waxing: boolean; name: string; nextFull: Date; nextNew: Date }

export function moonPhase(at: Date = new Date()): MoonPhase {
    const days = at.getTime() / 86_400_000;
    const age = (((days - REF_NEW_MOON) % SYNODIC) + SYNODIC) % SYNODIC;
    const illumination = (1 - Math.cos((2 * Math.PI * age) / SYNODIC)) / 2;
    const half = SYNODIC / 2;
    const toFull = age < half ? half - age : SYNODIC - age + half;
    return {
        age, illumination, waxing: age < half,
        name: NAMES.find(([limit]) => age < limit)![1],
        nextFull: new Date(at.getTime() + toFull * 86_400_000),
        nextNew: new Date(at.getTime() + (SYNODIC - age) * 86_400_000),
    };
}
