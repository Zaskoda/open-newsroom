<?php

use App\Console\Commands\ArchonOvernight;
use App\Models\Broadcast;
use App\Models\Location;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Carbon::setTestNow('2026-11-27 13:20:00');   // 07:20 at Riverton
    config(['newsroom.notify.url' => 'http://listener.test/api/message', 'engine.analyst.url' => 'http://analyst.test',
        'engine.narration.tts_url' => 'http://voice.test', 'app.url' => 'http://ww.test']);
    Location::create(['name' => 'Millbrook', 'latitude' => 21.1, 'longitude' => -89.45, 'timezone' => 'America/Regina',
        'layer' => 'here', 'is_home' => true, 'is_active' => true, 'country' => 'MX', 'region' => 'Prairie']);
});

afterEach(fn () => Carbon::setTestNow());

it('sends, produces and remembers nothing on a dry run, and remembers on a real one', function () {
    Http::fake(['analyst.test/*' => Http::response('ok'), 'voice.test/*' => Http::response([]), 'listener.test/*' => Http::response([])]);
    $this->artisan('health:check --dry')->assertSuccessful();
    expect(Setting::get('health'))->toBeNull();
    $this->artisan('health:check')->assertSuccessful();
    expect(Setting::get('health'))->toHaveKeys(['editions', 'model', 'queue', 'feeds', 'voice', 'warnings']);
    Http::assertNotSent(fn ($r) => str_starts_with($r->url(), 'http://listener.test'));   // a first run with nothing wrong says nothing
});

it('sends a notice when the analyst has not answered for ten minutes', function () {
    Http::fake(['analyst.test/*' => Http::response('down', 500), 'voice.test/*' => Http::response([]), 'listener.test/*' => Http::response([])]);
    $this->artisan('health:check')->assertSuccessful();
    Carbon::setTestNow(now()->addMinutes(10));
    cache()->forget('analyst_reachable');
    $this->artisan('health:check')->assertSuccessful();
    Http::assertSent(fn ($r) => $r->url() === 'http://listener.test/api/message' && $r['key'] === config('newsroom.notify.analyst_key').'-down'
        && $r['source'] === config('newsroom.notify.source') && $r['url'] === 'http://ww.test/monitor');
});

it('composes the overnight facts', function () {
    // two editions a day (Broadcast::EDITIONS): yesterday's morning one failed, the evening one was made
    Broadcast::create(['show' => 'news', 'edition' => 'evening', 'date' => '2026-11-26', 'status' => 'ready', 'created_at' => '2026-11-26 23:40:00']);
    Broadcast::create(['show' => 'news', 'edition' => 'morning', 'date' => '2026-11-26', 'status' => 'failed', 'created_at' => '2026-11-26 15:05:00']);
    Broadcast::create(['show' => 'places', 'edition' => 'overnight', 'date' => '2026-11-27', 'status' => 'ready', 'created_at' => '2026-11-27 08:10:00']);
    $f = ArchonOvernight::facts(now()->subDay()->getTimestamp(), now()->getTimestamp());
    expect($f['editions'])->toMatchArray(['expected' => ['morning', 'evening'], 'ready' => ['evening'],
        'late' => [], 'failed' => ['morning'], 'missed' => []])
        ->and((array) $f['shows'])->toBe(['news' => 1, 'places' => 1])
        ->and(strlen(json_encode($f)))->toBeLessThan(600);
});
