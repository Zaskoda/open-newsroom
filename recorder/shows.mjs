// The recorder's pure parts for the shows besides the News (record.mjs records; this decides what and how it is named).
// Items come from GET /shows.json (app/Support/Recordings.php): uid, series, keep, season, episode, name, title, plot,
// date, seconds, watch, audio, parts [{id, watch, seconds, audio}], card ({title, seconds} between parts, or null).
// Tested by `node --test recorder/shows.test.mjs`.
import path from 'node:path';

export const esc = (s) => String(s).replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[c]);

/** What to record now: the newest items not yet recorded (at most `max`, no long backfill), oldest of those first. */
export function todo(items, done, { only = null, max = 3 } = {}) {
    if (only) return items.filter((i) => i.uid === only);
    const bySeries = new Map();
    for (const i of items) {
        if (done(i.series).has(i.uid)) continue;
        const list = bySeries.get(i.series) ?? [];
        if (list.length < max) list.push(i);
        bySeries.set(i.series, list);
    }
    return [...bySeries.values()].flatMap((l) => l.reverse());
}

/** Where an item's files go: OUT/<series>/Season <year>/<name>.mp4 (+ .nfo, -thumb.jpg). */
export function filesOf(out, item) {
    const show = path.join(out, item.series);
    const dir = path.join(show, `Season ${item.season}`);
    return { show, dir, mp4: path.join(dir, `${item.name}.mp4`), nfo: path.join(dir, `${item.name}.nfo`), thumb: path.join(dir, `${item.name}-thumb.jpg`) };
}

export function episodeNfo(item) {
    return `<?xml version="1.0" encoding="utf-8"?>
<episodedetails>
  <title>${esc(item.title)}</title>
  <showtitle>${esc(item.series)}</showtitle>
  <season>${esc(item.season)}</season>
  <episode>${Number(item.episode)}</episode>
  <aired>${esc(item.date)}</aired>
  <plot>${esc(item.plot || item.title)}</plot>
</episodedetails>
`;
}

/** What each series is, by the words after the newsroom's name ("My Newsroom Places" → Places). */
const ABOUT = {
    News: 'The news programme, read by its animal reporters. Recorded automatically.',
    Places: 'The Grand Tour: The Rounds (your regular places) and then The Long Way Round (everywhere else), one video a day, read by the animal reporters. Recorded automatically.',
    'On the Hour': 'On the Hour: only what changed in the last hour, in under ninety seconds. No episode when nothing changed. Recorded automatically.',
};

/** A series' name without the newsroom's in front ("My Newsroom On the Hour" → "On the Hour"). */
const bare = (series, name) => (name && series.startsWith(name) ? series.slice(name.length).trim() : series);

export function tvshowNfo(series, name = '') {
    return `<?xml version="1.0" encoding="utf-8"?>
<tvshow>
  <title>${esc(series)}</title>
  <plot>${esc(ABOUT[bare(series, name)] ?? `A ${name || 'newsroom'} show, recorded automatically.`)}</plot>
  <genre>News</genre>
</tvshow>
`;
}

/** The word under the newsroom's name on a series poster. */
export function posterWord(series, name = '') {
    return bare(series, name).toUpperCase() || 'NEWS';
}

/** The newsroom's name in two parts, the second in the accent colour (as the app's wordmark: "World|Watch", "Open |Newsroom"). */
export function wordParts(name) {
    const sp = name.indexOf(' ');
    if (sp > 0) return [name.slice(0, sp + 1), name.slice(sp + 1)];
    const m = name.match(/^([A-Z][a-z0-9]+)([A-Z].*)$/);
    return m ? [m[1], m[2]] : [name, ''];
}

/** Files to delete so only the newest `keep` episodes stay (names sort in broadcast order: S<year>E<zero-padded>). */
export function pruneList(mp4s, keep) {
    const all = [...mp4s].sort();
    return all.slice(0, Math.max(0, all.length - keep));
}

/**
 * Did the one take play every part? The player logged WW-END, and lines of the last part started (indexes count
 * through the whole take). Otherwise the recorder falls back to one recording per part, joined.
 */
export function takeComplete(item, lines, end) {
    if (end === null || end === undefined) return false;
    const firstOfLast = item.parts.slice(0, -1).reduce((n, p) => n + p.audio.length, 0);
    const logged = lines.map((v, i) => (v !== undefined && v !== null ? i : -1)).filter((i) => i >= 0);
    if (!logged.length) return false;
    return item.parts.length < 2 || logged.some((i) => i >= firstOfLast);
}

/** The thumbnail's moment: a few seconds in for a short show (the clock), past the curtain for a long one. */
export function thumbAt(seconds) {
    return seconds < 120 ? 3 : 12;
}
