// Records each Broadcast edition to a video for a media library such as Jellyfin ("<newsroom> News" in its Shows).
//
// How: Chromium shows /kiosk/broadcast?id=N&record=1 on a virtual screen (Xvfb); ffmpeg records the screen. The
// player in record mode is silent and logs each line's start ("WW-LINE i ms"); afterwards each line's voice file
// is laid in at exactly that moment, and the two are joined into one MP4 with a small .nfo for Jellyfin.
//
//   node record.mjs --loop        check every 5 minutes for new editions and shows (the container's default)
//   node record.mjs --id 8        record one edition now
//   node record.mjs --uid hourly-42   record one show item from /shows.json now (tour-<rounds>-<long> for The Grand Tour)
//   node record.mjs --dry         print what it would record, name and prune, and record nothing
//
// Besides the News, the shows in the registry (config/shows.php) that have a Jellyfin series: GET /shows.json lists
// them (app/Support/Recordings.php). On the Hour → "<newsroom> On the Hour"; The Grand Tour (The Rounds, a two-second
// card, The Long Way Round) → "<newsroom> Places", in one take when the player chains the parts
// (/shows/{id}/watch?record=1&then={id}), else one recording per part joined with ffmpeg. See recordShow below.
//
// By hand: --id N (one news edition), --uid U (one show item), --special N [name] (a special, two sizes: see special()).
// Settings (env): WW_URL (http://web), OUT (/out), SIZE (1280x720), FPS (30), KEEP (30 editions).
import { spawn } from 'node:child_process';
import fs from 'node:fs/promises';
import path from 'node:path';
import * as shows from './shows.mjs';

const DRY = process.argv.includes('--dry');
// Playwright only when recording (a dry run needs none)
const { chromium } = DRY ? { chromium: null } : await import('playwright');

const BASE = process.env.WW_URL ?? 'http://web';
const OUT = process.env.OUT ?? '/out';
const [W, H] = (process.env.SIZE ?? '1280x720').split('x').map(Number);
const FPS = Number(process.env.FPS ?? 30);
const KEEP = Number(process.env.KEEP ?? 30);
const log = (...a) => console.log(new Date().toISOString(), ...a);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

/**
 * The newsroom's name and its News series ("My Newsroom", "My Newsroom News"): NEWSROOM_NAME (and NEWS_SERIES) if set,
 * else asked of the app (/shows.json) until it answers; never guessed, so a recording never lands in the wrong folder.
 */
async function names() {
    if (process.env.NEWSROOM_NAME) return { name: process.env.NEWSROOM_NAME, series: process.env.NEWS_SERIES ?? `${process.env.NEWSROOM_NAME} News` };
    for (let i = 0; ; i++) {
        try {
            const r = await fetch(`${BASE}/shows.json`, { signal: AbortSignal.timeout(10_000) });
            const j = r.ok ? await r.json() : {};
            if (j.name) return { name: j.name, series: j.news_series ?? `${j.name} News` };
        } catch {}
        if (i === 0) log(`waiting for ${BASE}/shows.json to give the newsroom's name`);
        await sleep(15_000);
    }
}
const { name: NAME, series: SERIES } = await names();
const SHOW = path.join(OUT, SERIES);
const DONE = path.join(SHOW, '.recorded.json');
const esc = (s) => String(s).replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[c]);

function run(cmd, args, opts = {}) {
    return new Promise((ok, fail) => {
        const p = spawn(cmd, args, { stdio: ['ignore', 'ignore', 'pipe'], ...opts });
        let err = '';
        p.stderr?.on('data', (d) => (err = (err + d).slice(-3000)));
        p.on('exit', (code) => (code === 0 ? ok() : fail(new Error(`${cmd} exited ${code}: ${err}`))));
    });
}

async function recorded() {
    try { return JSON.parse(await fs.readFile(DONE, 'utf8')); } catch { return []; }
}

/**
 * Jellyfin needs an episode number: without one, two editions of the same day were merged into one episode (as
 * "alternate versions"), which played black. Season = the year; episode = four a day, in order: day of the year × 4
 * + 0 (overnight), 1 (morning), 2 (midday) or 3 (evening). Zero-padded so the names sort.
 */
function episodeOf(date, edition) {
    const d = new Date(`${date}T00:00:00Z`);
    const doy = Math.round((d - Date.UTC(d.getUTCFullYear(), 0, 1)) / 86_400_000);
    // four editions a day since 2026-11-26 (overnight added); the two earlier episodes keep their ×3 numbers, which are lower
    // the order of the day since 2026-11-28 (morning, midday, evening, then the nightly edition, whose key is still
    // `overnight`); before that the overnight edition aired at 02:00 and came first
    return doy * 4 + ({ morning: 0, midday: 1, evening: 2, overnight: 3 }[edition] ?? 3);
}
function nameOf(date, edition) {
    return `${SERIES} - S${date.slice(0, 4)}E${String(episodeOf(date, edition)).padStart(4, '0')} - ${date} ${edition[0].toUpperCase()}${edition.slice(1)} edition`;
}

/** An edition's name for people: the key, except that `overnight` is the nightly edition (Broadcast::named). */
const named = (e) => (e === 'overnight' ? 'nightly' : e);

/** Where notices go (a webhook taking {source, level, title, …}: NOTIFY_URL; ARCHON_URL's message API still works). */
const NOTIFY = process.env.NOTIFY_URL ?? (process.env.ARCHON_URL ? `${process.env.ARCHON_URL}/api/message` : null);

/** Send a notice: never in the way of the recording. */
async function notify(m) {
    if (!NOTIFY) return;
    try {
        await fetch(NOTIFY, { method: 'POST', signal: AbortSignal.timeout(2000),
            headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${process.env.NOTIFY_TOKEN ?? process.env.ARCHON_TOKEN ?? ''}` },
            body: JSON.stringify({ source: 'recorder', ...m }) });
    } catch {}
}

async function record(ed) {
    await notify({ kind: 'condition', key: 'recording', level: 'ambient', icon: 'tv', title: `Recording the ${named(ed.edition)} edition`, ttl: 1800 });
    try {
        return await recordIt(ed);
    } finally {
        await notify({ kind: 'condition', key: 'recording', clear: true });
    }
}

async function recordIt(ed) {
    const name = nameOf(ed.date, ed.edition);
    const dir = path.join(SHOW, `Season ${ed.date.slice(0, 4)}`);
    const tmp = await fs.mkdtemp('/tmp/rec-');
    await fs.mkdir(dir, { recursive: true });
    log(`recording edition ${ed.id} (${ed.edition}, ${ed.date}, ${ed.seconds}s) at ${W}x${H}`);

    // 1. the virtual screen and the browser
    // a fresh screen number each time (a container restart can leave an old one's lock behind), and wait until it's up
    const n = 100 + Math.floor(Math.random() * 400);
    const display = `:${n}`;
    await fs.rm(`/tmp/.X${n}-lock`, { force: true });
    const xvfb = spawn('Xvfb', [display, '-screen', '0', `${W}x${H}x24`, '-nolisten', 'tcp'], { stdio: 'ignore' });
    for (let i = 0; i < 40; i++) {
        if (await fs.access(`/tmp/.X11-unix/X${n}`).then(() => true, () => false)) break;
        await sleep(250);
    }
    await sleep(500);
    // Chrome's own first window, in kiosk mode (pages Playwright opens itself keep the tab and address bars)
    const profile = await fs.mkdtemp('/tmp/rec-profile-');
    const browser = await chromium.launchPersistentContext(profile, { headless: false, viewport: null, env: { ...process.env, DISPLAY: display },
        args: ['--kiosk', `--window-size=${W},${H}`, '--window-position=0,0', '--no-first-run', '--no-sandbox', '--hide-scrollbars',
            '--disable-infobars', '--autoplay-policy=no-user-gesture-required', '--force-device-scale-factor=1', '--test-type'] });
    let ffmpeg;
    try {
        const page = browser.pages()[0] ?? await browser.newPage();
        const lines = [];
        let ready = null, end = null;
        page.on('console', (m) => {
            const [tag, a, b] = m.text().split(' ');
            if (tag === 'WW-READY') ready = Number(a);
            if (tag === 'WW-LINE') lines[Number(a)] = Number(b);
            if (tag === 'WW-END') end = Number(a);
        });
        // 2. start recording the screen as soon as the page is on it; the player starts once every picture is loaded
        ffmpeg = spawn('ffmpeg', ['-y', '-loglevel', 'error', '-f', 'x11grab', '-video_size', `${W}x${H}`, '-framerate', String(FPS),
            '-draw_mouse', '0', '-i', display, '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '18', '-pix_fmt', 'yuv420p',
            path.join(tmp, 'screen.mkv')], { stdio: ['pipe', 'ignore', 'inherit'], env: { ...process.env, DISPLAY: display } });
        const t0 = Date.now() + 150;   // ffmpeg's first frame, roughly
        await page.goto(`${BASE}/kiosk/broadcast?id=${ed.id}&record=1`, { waitUntil: 'load', timeout: 60_000 });
        const limit = Date.now() + (ed.seconds + 180) * 1000;
        while (end === null && Date.now() < limit) await sleep(500);
        if (end === null) throw new Error(`the player never finished (ready ${ready}, ${lines.filter(Boolean).length} lines)`);
        await sleep(2500);   // a moment on the last picture
        ffmpeg.stdin.write('q');
        await new Promise((r) => ffmpeg.on('exit', r));
        ffmpeg = null;

        // the video starts at the curtain (WW-READY: pictures loaded, the dark set), not while the page loads
        const start = ready ?? t0;
        const skip = String(Math.max(0, (start - t0) / 1000));

        // 3. the voice: each line's file at the moment that line started on screen
        const files = [];
        for (const [i, url] of ed.audio.entries()) {
            if (!url || lines[i] === undefined) continue;
            const f = path.join(tmp, `${String(i).padStart(2, '0')}.mp3`);
            const res = await fetch(new URL(url, BASE));
            if (!res.ok) continue;
            await fs.writeFile(f, Buffer.from(await res.arrayBuffer()));
            files.push({ f, ms: Math.max(0, lines[i] - start) });
        }
        const inputs = files.flatMap((x) => ['-i', x.f]);
        const filter = files.map((x, k) => `[${k + 1}:a]adelay=${x.ms}|${x.ms}[a${k}]`).join(';')
            + `;${files.map((_, k) => `[a${k}]`).join('')}amix=inputs=${files.length}:normalize=0:dropout_transition=0,`
            // loudness like TV (ATSC A/85: -24 LUFS, peaks 2 dB under full scale), so an episode sits level with the films and
            // shows around it in Jellyfin (the browser's own volume setting doesn't apply to a video)
            + `loudnorm=I=-24:TP=-2:LRA=11[voice]`;
        const out = path.join(dir, `${name}.mp4`);
        await run('ffmpeg', ['-y', '-loglevel', 'error', '-ss', skip, '-i', path.join(tmp, 'screen.mkv'), ...inputs, '-filter_complex', filter,
            '-map', '0:v', '-map', '[voice]', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-pix_fmt', 'yuv420p',
            '-profile:v', 'high', '-level', '4.0', '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', out]);
        // artwork: the episode's thumbnail is the anchor's opening, just after the lights come up; the show's
        // backdrop and poster follow the newest edition
        const thumb = path.join(dir, `${name}-thumb.jpg`);
        await run('ffmpeg', ['-y', '-loglevel', 'error', '-ss', '12', '-i', out, '-frames:v', '1', '-q:v', '3', thumb]);
        await fs.copyFile(thumb, path.join(SHOW, 'backdrop.jpg'));
        // the poster: the scene alone, lights up and the graphics not yet in (the curtain ends at 10 s)
        const scene = path.join(tmp, 'scene.jpg');
        await run('ffmpeg', ['-y', '-loglevel', 'error', '-ss', '9.6', '-i', out, '-frames:v', '1', '-q:v', '2', scene]);
        await poster(browser, scene, ed);

        // 4. what Jellyfin shows for it
        const day = new Date(`${ed.date}T12:00:00Z`).toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', timeZone: 'UTC' });
        await fs.writeFile(path.join(dir, `${name}.nfo`), `<?xml version="1.0" encoding="utf-8"?>
<episodedetails>
  <title>${esc(`${day}: the ${named(ed.edition)} edition`)}</title>
  <showtitle>${esc(SERIES)}</showtitle>
  <season>${ed.date.slice(0, 4)}</season>
  <episode>${episodeOf(ed.date, ed.edition)}</episode>
  <aired>${ed.date}</aired>
  <plot>${esc(ed.stories.length ? 'In this edition: ' + ed.stories.join('; ') + '.' : `The ${NAME} news programme.`)}</plot>
</episodedetails>
`);
        log(`saved ${out}`);
        await notify({ source: 'recorder', level: 'notice', icon: 'check', title: `The ${named(ed.edition)} edition is in Jellyfin` });
    } finally {
        if (ffmpeg) ffmpeg.kill('SIGKILL');
        await browser.close().catch(() => {});
        xvfb.kill();
        await fs.rm(tmp, { recursive: true, force: true });
        await fs.rm(profile, { recursive: true, force: true });
    }
}

/** The show's poster (2:3): the newest opening shot, cropped tall, under the programme's name. */
async function poster(browser, thumb, ed) {
    const img = (await fs.readFile(thumb)).toString('base64');
    const page = await browser.newPage();
    try {
        await page.setViewportSize({ width: 1000, height: 1500 });
        await page.setContent(`<html><body style="margin:0;width:1000px;height:1500px;overflow:hidden;background:#070a16;font-family:Inter,system-ui,sans-serif">
<div style="position:absolute;inset:0;background:url(data:image/jpeg;base64,${img}) 6% 50%/auto 100% no-repeat"></div>
<div style="position:absolute;inset:0;background:linear-gradient(180deg,rgba(7,10,22,.92) 0%,rgba(7,10,22,.15) 30%,rgba(7,10,22,.1) 55%,rgba(7,10,22,.95) 82%)"></div>
<div style="position:absolute;top:70px;left:0;right:0;text-align:center;color:#f0efec">
  <div style="font-size:118px;font-weight:800;letter-spacing:-2px">${shows.esc(shows.wordParts(NAME)[0])}<span style="color:#f59e0b">${shows.esc(shows.wordParts(NAME)[1])}</span></div>
  <div style="font-size:44px;font-weight:700;letter-spacing:18px;margin-top:6px;opacity:.85">NEWS</div></div>
<div style="position:absolute;bottom:80px;left:0;right:0;text-align:center;color:#f0efec;font-size:40px;font-weight:600;letter-spacing:4px;opacity:.9">
  MORNING · MIDDAY · EVENING</div></body></html>`);
        await page.screenshot({ path: path.join(SHOW, 'poster.jpg'), type: 'jpeg', quality: 88 });
    } catch (e) {
        log(`poster failed: ${e.message}`);
    } finally {
        await page.close();
    }
}

/** Files named before episode numbers existed ("<series> - DATE - Edition edition.*") get their number. */
async function renameOld() {
    for (const season of await fs.readdir(SHOW).catch(() => [])) {
        if (!season.startsWith('Season ')) continue;
        for (const f of await fs.readdir(path.join(SHOW, season))) {
            const m = f.startsWith(`${SERIES} - `) && f.slice(SERIES.length).match(/^ - (\d{4}-\d{2}-\d{2}) - (Morning|Midday|Evening) edition\.(mp4|nfo)$/);
            if (!m) continue;
            const name = nameOf(m[1], m[2].toLowerCase());
            let body = m[3] === 'nfo' ? await fs.readFile(path.join(SHOW, season, f), 'utf8') : null;
            if (body && !body.includes('<episode>')) {
                body = body.replace('<aired>', `<season>${m[1].slice(0, 4)}</season>\n  <episode>${episodeOf(m[1], m[2].toLowerCase())}</episode>\n  <aired>`);
            }
            if (body) await fs.writeFile(path.join(SHOW, season, f), body);
            await fs.rename(path.join(SHOW, season, f), path.join(SHOW, season, `${name}.${m[3]}`));
            log(`renamed ${f} → ${name}.${m[3]}`);
        }
    }
}

async function showFiles() {
    await renameOld();
    // every episode has a thumbnail (older ones get one from the first minute)
    for (const season of await fs.readdir(SHOW).catch(() => [])) {
        if (!season.startsWith('Season ')) continue;
        for (const f of await fs.readdir(path.join(SHOW, season))) {
            const t = path.join(SHOW, season, f.replace(/\.mp4$/, '-thumb.jpg'));
            if (f.endsWith('.mp4') && !(await fs.access(t).then(() => true, () => false))) {
                await run('ffmpeg', ['-y', '-loglevel', 'error', '-ss', '20', '-i', path.join(SHOW, season, f), '-frames:v', '1', '-q:v', '3', t]).catch(() => {});
            }
        }
    }
    await fs.mkdir(SHOW, { recursive: true });
    const nfo = path.join(SHOW, 'tvshow.nfo');
    await fs.access(nfo).catch(() => fs.writeFile(nfo, `<?xml version="1.0" encoding="utf-8"?>
<tvshow>
  <title>${esc(SERIES)}</title>
  <plot>${esc(`The ${NAME} news programme, read by its animal reporters. Recorded automatically.`)}</plot>
  <genre>News</genre>
</tvshow>
`));
}

/** Keep the newest KEEP editions. */
async function prune() {
    const all = [];
    for (const season of await fs.readdir(SHOW).catch(() => [])) {
        if (!season.startsWith('Season ')) continue;
        for (const f of await fs.readdir(path.join(SHOW, season))) if (f.endsWith('.mp4')) all.push(path.join(SHOW, season, f));
    }
    all.sort();   // Season YYYY / …SYYYYE0000…: sorts in broadcast order
    for (const f of all.slice(0, Math.max(0, all.length - KEEP))) {
        await fs.rm(f, { force: true });
        await fs.rm(f.replace(/\.mp4$/, '.nfo'), { force: true });
        await fs.rm(f.replace(/\.mp4$/, '-thumb.jpg'), { force: true });
        log(`pruned ${f}`);
    }
}

async function once(onlyId = null) {
    await showFiles();
    const eds = await (await fetch(`${BASE}/broadcasts.json`)).json();
    const done = new Set(await recorded());
    // newest first is what matters; record at most the 3 newest not yet recorded (no long backfill), oldest of those first
    const todo = onlyId ? eds.filter((e) => e.id === onlyId) : eds.filter((e) => !done.has(e.id)).slice(0, 3).reverse();
    for (const ed of todo) {
        try {
            await record(ed);
            done.add(ed.id);
            await fs.writeFile(DONE, JSON.stringify([...done].slice(-200)));
        } catch (e) {
            log(`edition ${ed.id} failed: ${e.message}`);
            await notify({ source: 'recorder', level: 'important', icon: 'cross', expression: 'worried', title: `Recording the ${named(ed.edition)} edition failed`, text: String(e.message).slice(0, 200) });
        }
    }
    await prune();
}

// ---------------------------------------------------------------------------------------------------------------
// The other shows (config/shows.php via /shows.json): On the Hour and The Grand Tour. The News above is unchanged.

async function doneOf(series) {
    try { return new Set(JSON.parse(await fs.readFile(path.join(OUT, series, '.recorded.json'), 'utf8'))); } catch { return new Set(); }
}

/** A virtual screen and a kiosk-mode Chromium on it, for the length of fn. */
async function withScreen(fn) {
    const n = 100 + Math.floor(Math.random() * 400);
    const display = `:${n}`;
    await fs.rm(`/tmp/.X${n}-lock`, { force: true });
    const xvfb = spawn('Xvfb', [display, '-screen', '0', `${W}x${H}x24`, '-nolisten', 'tcp'], { stdio: 'ignore' });
    for (let i = 0; i < 40; i++) {
        if (await fs.access(`/tmp/.X11-unix/X${n}`).then(() => true, () => false)) break;
        await sleep(250);
    }
    await sleep(500);
    const profile = await fs.mkdtemp('/tmp/rec-profile-');
    const browser = await chromium.launchPersistentContext(profile, { headless: false, viewport: null, env: { ...process.env, DISPLAY: display },
        args: ['--kiosk', `--window-size=${W},${H}`, '--window-position=0,0', '--no-first-run', '--no-sandbox', '--hide-scrollbars',
            '--disable-infobars', '--autoplay-policy=no-user-gesture-required', '--force-device-scale-factor=1', '--test-type'] });
    try {
        return await fn(browser, display);
    } finally {
        await browser.close().catch(() => {});
        xvfb.kill();
        await fs.rm(profile, { recursive: true, force: true });
    }
}

/** Play one page in record mode and record the screen until the player says WW-END: {screen, lines, ready, end, t0}. */
async function shoot(browser, display, url, seconds, tmp, tag) {
    const page = browser.pages()[0] ?? await browser.newPage();
    const lines = [];
    let ready = null, end = null;
    const listen = (m) => {
        const [t, a, b] = m.text().split(' ');
        if (t === 'WW-READY') ready ??= Number(a);
        if (t === 'WW-LINE') lines[Number(a)] = Number(b);
        if (t === 'WW-END') end = Number(a);
    };
    page.on('console', listen);
    const screen = path.join(tmp, `${tag}.mkv`);
    let ffmpeg = spawn('ffmpeg', ['-y', '-loglevel', 'error', '-f', 'x11grab', '-video_size', `${W}x${H}`, '-framerate', String(FPS),
        '-draw_mouse', '0', '-i', display, '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '18', '-pix_fmt', 'yuv420p', screen],
        { stdio: ['pipe', 'ignore', 'inherit'], env: { ...process.env, DISPLAY: display } });
    const t0 = Date.now() + 150;
    try {
        await page.goto(`${BASE}${url}`, { waitUntil: 'load', timeout: 60_000 });
        const limit = Date.now() + (seconds + 180) * 1000;
        while (end === null && Date.now() < limit) await sleep(500);
        await sleep(2500);   // a moment on the last picture
        ffmpeg.stdin.write('q');
        await new Promise((r) => ffmpeg.on('exit', r));
        ffmpeg = null;
    } finally {
        if (ffmpeg) ffmpeg.kill('SIGKILL');
        page.off('console', listen);
    }
    return { screen, lines, ready, end, t0 };
}

/** The screen recording with each line's voice laid in where it started, levelled to -24 LUFS: one MP4. */
async function mix(shot, audio, tmp, out) {
    const start = shot.ready ?? shot.t0;
    const skip = String(Math.max(0, (start - shot.t0) / 1000));
    const files = [];
    const vdir = await fs.mkdtemp(path.join(tmp, 'voice-'));
    for (const [i, url] of audio.entries()) {
        if (!url || shot.lines[i] === undefined) continue;
        const f = path.join(vdir, `${String(i).padStart(3, '0')}.mp3`);
        const res = await fetch(new URL(url, BASE));
        if (!res.ok) continue;
        await fs.writeFile(f, Buffer.from(await res.arrayBuffer()));
        files.push({ f, ms: Math.max(0, shot.lines[i] - start) });
    }
    const inputs = files.flatMap((x) => ['-i', x.f]);
    // no voice at all (the studio was down): a silent track, so the parts still join
    const filter = files.length
        ? files.map((x, k) => `[${k + 1}:a]adelay=${x.ms}|${x.ms}[a${k}]`).join(';')
            + `;${files.map((_, k) => `[a${k}]`).join('')}amix=inputs=${files.length}:normalize=0:dropout_transition=0,loudnorm=I=-24:TP=-2:LRA=11,aresample=48000,aformat=channel_layouts=stereo[voice]`
        : 'anullsrc=r=48000:cl=stereo[voice]';
    await run('ffmpeg', ['-y', '-loglevel', 'error', '-ss', skip, '-i', shot.screen, ...inputs, '-filter_complex', filter,
        '-map', '0:v', '-map', '[voice]', ...(files.length ? [] : ['-shortest']), '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-pix_fmt', 'yuv420p',
        '-profile:v', 'high', '-level', '4.0', '-c:a', 'aac', '-b:a', '128k', '-ar', '48000', '-movflags', '+faststart', out]);
}

/** The two-second card between parts ("The Long Way Round" over the dark globe colours), as a clip. */
async function card(browser, c, tmp) {
    const png = path.join(tmp, 'card.png');
    const page = await browser.newPage();
    try {
        await page.setViewportSize({ width: W, height: H });
        await page.setContent(`<html><body style="margin:0;width:${W}px;height:${H}px;display:flex;align-items:center;justify-content:center;
background:radial-gradient(circle at 50% 60%,#1d3b5c 0%,#0b1a2e 45%,#070a16 75%);font-family:Inter,system-ui,sans-serif;color:#f0efec">
<div style="text-align:center"><div style="font-size:30px;letter-spacing:10px;opacity:.7">${shows.esc(NAME.toUpperCase())}</div>
<div style="font-size:84px;font-weight:800;margin-top:12px">${shows.esc(c.title)}</div></div></body></html>`);
        await page.screenshot({ path: png });
    } finally {
        await page.close();
    }
    const out = path.join(tmp, 'card.mp4');
    await run('ffmpeg', ['-y', '-loglevel', 'error', '-loop', '1', '-framerate', String(FPS), '-t', String(c.seconds ?? 2), '-i', png,
        '-f', 'lavfi', '-t', String(c.seconds ?? 2), '-i', 'anullsrc=r=48000:cl=stereo', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23',
        '-pix_fmt', 'yuv420p', '-profile:v', 'high', '-level', '4.0', '-c:a', 'aac', '-b:a', '128k', '-ar', '48000', out]);
    return out;
}

/** The series' poster (2:3): an episode's picture, cropped tall, under the newsroom's name and the series' word. */
async function seriesPoster(browser, scene, series, file) {
    const img = (await fs.readFile(scene)).toString('base64');
    const page = await browser.newPage();
    try {
        await page.setViewportSize({ width: 1000, height: 1500 });
        await page.setContent(`<html><body style="margin:0;width:1000px;height:1500px;overflow:hidden;background:#070a16;font-family:Inter,system-ui,sans-serif">
<div style="position:absolute;inset:0;background:url(data:image/jpeg;base64,${img}) 50% 50%/auto 100% no-repeat"></div>
<div style="position:absolute;inset:0;background:linear-gradient(180deg,rgba(7,10,22,.92) 0%,rgba(7,10,22,.15) 30%,rgba(7,10,22,.1) 55%,rgba(7,10,22,.95) 82%)"></div>
<div style="position:absolute;top:70px;left:0;right:0;text-align:center;color:#f0efec">
  <div style="font-size:118px;font-weight:800;letter-spacing:-2px">World<span style="color:#f59e0b">Watch</span></div>
  <div style="font-size:44px;font-weight:700;letter-spacing:14px;margin-top:6px;opacity:.85">${shows.esc(shows.posterWord(series, NAME))}</div></div></body></html>`);
        await page.screenshot({ path: file, type: 'jpeg', quality: 88 });
    } catch (e) {
        log(`poster failed: ${e.message}`);
    } finally {
        await page.close();
    }
}

/**
 * Record one show item. One take first (the player plays every part, the card between); if the player did not get
 * through every part, one recording per part, joined with the card by ffmpeg.
 */
async function recordShow(item) {
    const f = shows.filesOf(OUT, item);
    await notify({ kind: 'condition', key: 'recording', level: 'ambient', icon: 'tv', title: `Recording ${item.series}: ${item.title}`, ttl: Math.max(600, item.seconds * 3) });
    const tmp = await fs.mkdtemp('/tmp/rec-');
    try {
        await fs.mkdir(f.dir, { recursive: true });
        log(`recording ${item.uid} (${item.series}, ${item.seconds}s) → ${f.mp4}`);
        await withScreen(async (browser, display) => {
            const shot = await shoot(browser, display, item.watch, item.seconds + 10 * item.parts.length, tmp, 'take');
            if (shows.takeComplete(item, shot.lines, shot.end)) {
                await mix(shot, item.audio, tmp, f.mp4);
            } else {
                if (item.parts.length < 2) {
                    throw new Error(`the player never finished (ready ${shot.ready}, ${shot.lines.filter(Boolean).length} lines)`);
                }
                log(`${item.uid}: the one take did not play every part; recording the parts one by one`);
                const clips = [];
                for (const [k, p] of item.parts.entries()) {
                    const s = await shoot(browser, display, p.watch, p.seconds, tmp, `part${k}`);
                    if (s.end === null) throw new Error(`part ${p.id} never finished (${s.lines.filter(Boolean).length} lines)`);
                    const clip = path.join(tmp, `part${k}.mp4`);
                    await mix(s, p.audio, tmp, clip);
                    if (k > 0 && item.card) clips.push(await card(browser, item.card, tmp));
                    clips.push(clip);
                }
                const ins = clips.flatMap((c) => ['-i', c]);
                await run('ffmpeg', ['-y', '-loglevel', 'error', ...ins, '-filter_complex',
                    `${clips.map((_, k) => `[${k}:v][${k}:a]`).join('')}concat=n=${clips.length}:v=1:a=1[v][a]`, '-map', '[v]', '-map', '[a]',
                    '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-pix_fmt', 'yuv420p', '-profile:v', 'high', '-level', '4.0',
                    '-c:a', 'aac', '-b:a', '128k', '-ar', '48000', '-movflags', '+faststart', f.mp4]);
            }
            // artwork: the episode's thumb; the series' backdrop and poster follow the newest episode
            await run('ffmpeg', ['-y', '-loglevel', 'error', '-ss', String(shows.thumbAt(item.seconds)), '-i', f.mp4, '-frames:v', '1', '-q:v', '3', f.thumb]);
            await fs.copyFile(f.thumb, path.join(f.show, 'backdrop.jpg'));
            await seriesPoster(browser, f.thumb, item.series, path.join(f.show, 'poster.jpg'));
        });
        await fs.writeFile(f.nfo, shows.episodeNfo(item));
        await fs.access(path.join(f.show, 'tvshow.nfo')).catch(() => fs.writeFile(path.join(f.show, 'tvshow.nfo'), shows.tvshowNfo(item.series, NAME)));
        log(`saved ${f.mp4}`);
        // The Grand Tour gets a banner; the hourly ones stay quiet (24 a day)
        await notify({ source: 'recorder', level: item.show === 'hourly' ? 'ambient' : 'notice', icon: 'check', title: `${item.title} is in Jellyfin` });
    } finally {
        await notify({ kind: 'condition', key: 'recording', clear: true });
        await fs.rm(tmp, { recursive: true, force: true });
    }
}

/** Keep the newest `keep` episodes of a series. */
async function pruneSeries(series, keep, dry = false) {
    const show = path.join(OUT, series);
    const all = [];
    for (const season of await fs.readdir(show).catch(() => [])) {
        if (!season.startsWith('Season ')) continue;
        for (const f of await fs.readdir(path.join(show, season))) if (f.endsWith('.mp4')) all.push(path.join(show, season, f));
    }
    for (const f of shows.pruneList(all, keep)) {
        if (dry) { log(`would prune ${f}`); continue; }
        for (const x of [f, f.replace(/\.mp4$/, '.nfo'), f.replace(/\.mp4$/, '-thumb.jpg')]) await fs.rm(x, { force: true });
        log(`pruned ${f}`);
    }
}

async function onceShows(only = null) {
    // by hand, another edition's Grand Tour can be asked for: TOUR_EDITION=morning node record.mjs --uid tour-<rounds>-<long>
    const res = await fetch(`${BASE}/shows.json${process.env.TOUR_EDITION ? `?tour_edition=${encodeURIComponent(process.env.TOUR_EDITION)}` : ''}`);
    if (!res.ok) return log(`/shows.json: ${res.status}`);   // an older app without the shows: nothing to do
    const { items } = await res.json();
    const done = new Map();
    for (const s of new Set(items.map((i) => i.series))) done.set(s, await doneOf(s));
    for (const item of shows.todo(items, (s) => done.get(s), { only })) {
        if (DRY) {
            const f = shows.filesOf(OUT, item);
            log(`would record ${item.uid}: ${BASE}${item.watch} (${item.seconds}s, ${item.audio.length} lines, ${item.parts.length} part(s)` +
                `${item.parts.length > 1 ? `; fallback: ${item.parts.map((p) => p.watch).join(' + ')} with a ${item.card?.seconds ?? 2}s card` : ''}) → ${f.mp4}`);
            continue;
        }
        try {
            await recordShow(item);
            done.get(item.series).add(item.uid);
            await fs.writeFile(path.join(OUT, item.series, '.recorded.json'), JSON.stringify([...done.get(item.series)].slice(-300)));
        } catch (e) {
            log(`${item.uid} failed: ${e.message}`);
            await notify({ source: 'recorder', level: 'important', icon: 'cross', expression: 'worried', title: `Recording ${item.title} failed`, text: String(e.message).slice(0, 200) });
        }
    }
    const keep = new Map(items.map((i) => [i.series, i.keep]));
    for (const [series, k] of keep) await pruneSeries(series, k, DRY);
}

/** --dry for the News: what the loop would record next. */
async function dryNews() {
    const eds = await (await fetch(`${BASE}/broadcasts.json`)).json();
    const done = new Set(await recorded());
    for (const ed of eds.filter((e) => !done.has(e.id)).slice(0, 3).reverse()) {
        log(`would record edition ${ed.id}: ${BASE}/kiosk/broadcast?id=${ed.id}&record=1 → ${path.join(SHOW, `Season ${ed.date.slice(0, 4)}`, nameOf(ed.date, ed.edition))}.mp4`);
    }
}

/**
 * A special (php artisan shows:special), by hand: node record.mjs --special <id> [name]. Two files in OUT/Specials:
 * <name>.mp4 at full quality, and <name>-small.mp4 for the web (the README's tour: smaller picture rate and bitrate,
 * aimed under 8 MB a minute and a half).
 */
async function special(id, name) {
    const [ed] = await (await fetch(`${BASE}/broadcasts.json?id=${id}`)).json();
    if (!ed) throw new Error(`no ready broadcast ${id}`);
    const dir = path.join(OUT, 'Specials');
    await fs.mkdir(dir, { recursive: true });
    const full = path.join(dir, `${name}.mp4`), small = path.join(dir, `${name}-small.mp4`);
    const tmp = await fs.mkdtemp('/tmp/rec-');
    try {
        log(`recording special ${id} (${ed.seconds}s) → ${full}`);
        await withScreen(async (browser, display) => {
            const shot = await shoot(browser, display, `/shows/${id}/watch?record=1`, ed.seconds, tmp, 'special');
            if (shot.end === null) throw new Error(`the player never finished (${shot.lines.filter(Boolean).length} lines)`);
            await mix(shot, ed.audio, tmp, full);
        });
        await run('ffmpeg', ['-y', '-loglevel', 'error', '-i', full, '-c:v', 'libx264', '-preset', 'slow', '-crf', '30', '-r', '24', '-pix_fmt', 'yuv420p',
            '-profile:v', 'high', '-level', '4.0', '-c:a', 'aac', '-b:a', '80k', '-ac', '1', '-movflags', '+faststart', small]);
        await run('ffmpeg', ['-y', '-loglevel', 'error', '-ss', '14', '-i', full, '-frames:v', '1', '-q:v', '2', path.join(dir, `${name}-poster.jpg`)]);
        for (const f of [full, small]) log(`saved ${f}: ${((await fs.stat(f)).size / 1048576).toFixed(1)} MB`);
    } finally {
        await fs.rm(tmp, { recursive: true, force: true });
    }
}

const args = process.argv.slice(2);
if (DRY) {
    log(`dry run: ${BASE} → ${OUT}`);
    await dryNews().catch((e) => log('news:', e.message));
    await onceShows().catch((e) => log('shows:', e.message));
} else if (args[0] === '--id') {
    await once(Number(args[1]));
} else if (args[0] === '--special') {
    await special(Number(args[1]), args[2] ?? `special-${args[1]}`);
} else if (args[0] === '--uid') {
    await onceShows(args[1]);
} else {
    for (const f of await fs.readdir('/tmp').catch(() => [])) if (/^\.X\d+-lock$/.test(f)) await fs.rm(`/tmp/${f}`, { force: true });
    log(`recorder up: ${BASE} → ${OUT}, ${W}x${H} at ${FPS} fps, keeping ${KEEP} news editions; other shows from /shows.json`);
    for (;;) {
        await once().catch((e) => log('check failed:', e.message));
        await onceShows().catch((e) => log('shows check failed:', e.message));
        await sleep(5 * 60_000);
    }
}
