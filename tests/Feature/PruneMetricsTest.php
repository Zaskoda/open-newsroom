<?php

use App\Models\Location;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// feeds:prune thins readings older than 48 hours to one per hour (their average), on every database
it('thins old readings to one an hour, their average, and leaves recent ones and single readings alone', function () {
    Carbon::setTestNow('2026-12-03 12:00:00');
    $loc = Location::create(['name' => 'Millbrook', 'latitude' => 50.45, 'longitude' => -104.61, 'timezone' => 'America/Regina', 'layer' => 'here', 'is_home' => true, 'is_active' => true]);
    $put = fn ($name, $loc, $v, $at) => DB::table('metrics')->insert(['source_key' => 'test', 'name' => $name, 'location_id' => $loc, 'value' => $v, 'observed_at' => $at]);
    // three days ago, 10:00-10:59: three readings at a place, two with no place; 11:00: one alone
    $put('wind', $loc->id, 10, '2026-11-30 10:05:00');
    $put('wind', $loc->id, 20, '2026-11-30 10:25:00');
    $put('wind', $loc->id, 30, '2026-11-30 10:55:00');
    $put('kp', null, 2, '2026-11-30 10:10:00');
    $put('kp', null, 4, '2026-11-30 10:40:00');
    $put('kp', null, 5, '2026-11-30 11:10:00');
    // yesterday: kept minute by minute
    $put('wind', $loc->id, 7, '2026-12-02 10:05:00');
    $put('wind', $loc->id, 9, '2026-12-02 10:06:00');

    $this->artisan('feeds:prune')->assertSuccessful();

    $rows = DB::table('metrics')->orderBy('name')->orderBy('observed_at')->get(['name', 'location_id', 'value', 'observed_at'])
        ->map(fn ($r) => [$r->name, $r->location_id, (float) $r->value, Carbon::parse($r->observed_at)->format('Y-m-d H:i')])->all();
    expect($rows)->toBe([
        ['kp', null, 3.0, '2026-11-30 10:00'],
        ['kp', null, 5.0, '2026-11-30 11:10'],
        ['wind', $loc->id, 20.0, '2026-11-30 10:00'],
        ['wind', $loc->id, 7.0, '2026-12-02 10:05'],
        ['wind', $loc->id, 9.0, '2026-12-02 10:06'],
    ]);
});
