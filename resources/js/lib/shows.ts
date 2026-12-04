/**
 * The Shows section's shared shapes and labels (ShowsController::rows gives the rows; config/shows.php the titles).
 */
import { writtenBy } from '@/lib/format';

export interface ShowInfo { key: string; title: string; short: string; about: string; when: string }
export interface ShowRef { id: number; show: string; title: string; status?: string; seconds?: number; edition?: string; date?: string }
export interface ShowRow {
    id: number; show: string; title: string; edition: string; date: string; produced: string; created: string; seconds: number; status: string; model: string | null;
    handwritten: boolean; headlines: { title: string; story_id: number | null }[]; presenter: { name: string; role: string } | null; voices: number; places: number;
    children: ShowRef[]; parent: ShowRef | null;
}
export interface TourRow { date: string; seconds: number; first: ShowRow; second: ShowRow; watch: string }

/** 12:34 (minutes:seconds), or h:mm:ss past an hour. */
export function mmss(s: number): string {
    const t = Math.max(0, Math.round(s));
    const h = Math.floor(t / 3600), m = Math.floor((t % 3600) / 60), x = t % 60;
    return h ? `${h}:${String(m).padStart(2, '0')}:${String(x).padStart(2, '0')}` : `${m}:${String(x).padStart(2, '0')}`;
}

/** "Friday 27 November" for a YYYY-MM-DD date (a calendar day, so read at noon UTC). */
export const dayLabel = (d: string) => new Intl.DateTimeFormat('en-GB', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' }).format(new Date(`${d}T12:00:00Z`));

/** The time an edition was made, in the home zone. */
export const timeIn = (iso: string | null | undefined, tz: string) => (iso ? new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: tz }).format(new Date(iso)) : '');

/** The edition's name as a person says it: "Evening edition", "10h" stays as the producer wrote it, capitalised. */
export const editionName = (e: string | null | undefined) => (e ? e[0].toUpperCase() + e.slice(1) : '');

/** Who wrote it: a model, or (when Claude stood in for the analyst) "written by hand". */
export const writer = (r: { model: string | null; handwritten?: boolean }) => (r.handwritten ? 'written by hand' : r.model ? writtenBy(r.model) : 'from the data');

/** Rows grouped by their date, in the order given (newest first). */
export function byDay<T extends { date: string }>(rows: T[]): { date: string; rows: T[] }[] {
    const out: { date: string; rows: T[] }[] = [];
    for (const r of rows) {
        const last = out.at(-1);
        if (last && last.date === r.date) last.rows.push(r);
        else out.push({ date: r.date, rows: [r] });
    }
    return out;
}

export const STATUS: Record<string, string> = { ready: 'bg-series-1/15 text-series-1', producing: 'bg-warning/20 text-warning', failed: 'bg-critical/20 text-critical' };
