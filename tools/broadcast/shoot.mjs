// Screenshots of the backdrop library and of the Broadcast on air, for looking at after any change.
//
//   npm i -D playwright-core          (or use the project's own Playwright)
//   BASE=http://localhost:8000 BROADCAST=/kiosk/broadcast GALLERY=/admin/backdrops node tools/shoot.mjs [out-dir] [name…]
//
// It reads tools/scenarios.json, opens each address, waits for pictures and transitions to settle, and saves
// <out-dir>/<name>.png. Name some scenarios to shoot only those. Console errors are printed, never hidden.
// CHROME points at a Chromium if Playwright has not downloaded one (any recent Chrome or Chromium works).
// COOKIE='name=value; other=value' signs the browser in, if the routes need it.
import { chromium } from 'playwright-core';
import fs from 'node:fs';
import path from 'node:path';

const here = path.dirname(new URL(import.meta.url).pathname);
const { gallery, onAir } = JSON.parse(fs.readFileSync(path.join(here, 'scenarios.json'), 'utf8'));
const BASE = process.env.BASE ?? 'http://localhost:8000';
const route = { BROADCAST: process.env.BROADCAST ?? '/kiosk/broadcast', GALLERY: process.env.GALLERY ?? '/admin/backdrops' };
const [out = 'screenshots/backdrops', ...only] = process.argv.slice(2);
fs.mkdirSync(out, { recursive: true });

const jobs = [...gallery, ...onAir].filter((j) => !only.length || only.includes(j.name));
const browser = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : {});
let failed = 0;
// a few at a time: every page is a full animated screen
for (let i = 0; i < jobs.length; i += 4) {
    await Promise.all(jobs.slice(i, i + 4).map(async (job) => {
        const [width, height] = (job.size ?? '1600x900').split('x').map(Number);
        const context = await browser.newContext({ viewport: { width, height } });
        if (process.env.COOKIE) await context.addCookies(process.env.COOKIE.split(';').map((c) => { const [name, ...v] = c.trim().split('='); return { name, value: v.join('='), url: BASE }; }));
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', (e) => errors.push(String(e)));
        page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource|net::ERR/.test(m.text())) errors.push(m.text()); });
        // with a query on the route itself (?id=7), the scenario's own query is joined with &
        const target = job.path.replace(/^(BROADCAST|GALLERY)\??/, (_, k) => route[k] + (route[k].includes('?') ? '&' : '?'));
        await page.goto(BASE + target, { waitUntil: 'load' });
        await page.waitForTimeout(job.wait ?? 3500);
        await page.screenshot({ path: path.join(out, `${job.name}.png`), fullPage: !!job.fullPage });
        if (errors.length) { failed++; console.log(`✗ ${job.name}: ${[...new Set(errors)].slice(0, 4).join(' | ')}`); } else console.log(`✓ ${job.name}  — look for: ${job.look}`);
        await context.close();
    }));
}
await browser.close();
if (failed) { console.log(`${failed} scenario(s) logged errors`); process.exit(1); }
