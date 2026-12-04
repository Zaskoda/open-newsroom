// node --test recorder/shows.test.mjs   (the recorder's pure parts; record.mjs itself needs Chromium, Xvfb and ffmpeg)
import test from 'node:test';
import assert from 'node:assert/strict';
import * as shows from './shows.mjs';

const hourly = (id, ep) => ({ uid: `hourly-${id}`, series: 'My Newsroom On the Hour', keep: 72, season: '2026', episode: ep,
    name: `My Newsroom On the Hour - S2026E${String(ep).padStart(4, '0')} - 2026-11-27 14h`, title: 'Friday 27 November, 14:00', plot: 'A & B',
    date: '2026-11-27', seconds: 30, watch: `/shows/${id}/watch?record=1`, audio: ['/broadcast/1/01.mp3'], parts: [{ id, watch: `/shows/${id}/watch?record=1`, seconds: 30, audio: ['a'] }], card: null });
const tour = { uid: 'tour-5-6', series: 'My Newsroom Places', keep: 30, season: '2026', episode: 331, name: 'My Newsroom Places - S2026E331 - 2026-11-27 The Grand Tour',
    title: 'Friday 27 November: The Grand Tour', plot: '', date: '2026-11-27', seconds: 800, watch: '/shows/5/watch?record=1&then=6',
    audio: ['a', 'b', 'c', 'd', 'e'], parts: [{ id: 5, watch: '/shows/5/watch?record=1', seconds: 300, audio: ['a', 'b'] }, { id: 6, watch: '/shows/6/watch?record=1', seconds: 500, audio: ['c', 'd', 'e'] }],
    card: { title: 'The Long Way Round', seconds: 2 } };

test('todo: newest not yet recorded, at most three per series, oldest of those first', () => {
    const items = [tour, hourly(9, 9), hourly(8, 8), hourly(7, 7), hourly(6, 6)];
    const done = { 'My Newsroom On the Hour': new Set(['hourly-8']), 'My Newsroom Places': new Set() };
    const t = shows.todo(items, (s) => done[s]);
    assert.deepEqual(t.map((i) => i.uid), ['tour-5-6', 'hourly-6', 'hourly-7', 'hourly-9']);
    assert.deepEqual(shows.todo(items, (s) => done[s], { only: 'hourly-8' }).map((i) => i.uid), ['hourly-8']);
});

test('files go under the series and its season', () => {
    const f = shows.filesOf('/out', tour);
    assert.equal(f.mp4, '/out/My Newsroom Places/Season 2026/My Newsroom Places - S2026E331 - 2026-11-27 The Grand Tour.mp4');
    assert.equal(f.thumb, '/out/My Newsroom Places/Season 2026/My Newsroom Places - S2026E331 - 2026-11-27 The Grand Tour-thumb.jpg');
});

test('nfo is escaped and numbered', () => {
    const x = shows.episodeNfo(hourly(1, 7838));
    assert.match(x, /<episode>7838<\/episode>/);
    assert.match(x, /<plot>A &amp; B<\/plot>/);
    assert.match(shows.tvshowNfo('My Newsroom Places', 'My Newsroom'), /<title>My Newsroom Places<\/title>/);
    assert.match(shows.tvshowNfo('My Newsroom Places', 'My Newsroom'), /The Grand Tour/);
    assert.equal(shows.posterWord('My Newsroom On the Hour', 'My Newsroom'), 'ON THE HOUR');
    assert.equal(shows.posterWord('Open Newsroom Places', 'Open Newsroom'), 'PLACES');
    assert.deepEqual(shows.wordParts('NewsRoom'), ['News', 'Room']);
    assert.deepEqual(shows.wordParts('Open Newsroom'), ['Open ', 'Newsroom']);
});

test('prune keeps the newest by episode', () => {
    const files = ['/s/Season 2026/X - S2026E0010.mp4', '/s/Season 2026/X - S2026E0012.mp4', '/s/Season 2026/X - S2026E0011.mp4'];
    assert.deepEqual(shows.pruneList(files, 2), ['/s/Season 2026/X - S2026E0010.mp4']);
    assert.deepEqual(shows.pruneList(files, 5), []);
});

test('a take is complete only when the player ended and reached the last part', () => {
    assert.equal(shows.takeComplete(tour, [1, 2, 3, 4, 5], 99), true);
    assert.equal(shows.takeComplete(tour, [1, 2], 99), false);          // only The Rounds played: fall back
    assert.equal(shows.takeComplete(tour, [1, 2, 3], null), false);     // never ended
    assert.equal(shows.takeComplete(hourly(1, 1), [1], 5), true);
    assert.equal(shows.thumbAt(40), 3);
    assert.equal(shows.thumbAt(800), 12);
});
