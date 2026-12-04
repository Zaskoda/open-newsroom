<?php

namespace App\Jobs;

use App\Models\Location;
use App\Models\Point;
use App\Models\Snapshot;
use App\Models\Summary;
use App\Models\Watch;
use App\Services\Analyst;
use App\Support\Activity;
use App\Support\Series;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * "Earth and systems": a few times a day, ONE analyst call reads across all the measured data (watches, sea, air,
 * ground, sky, supply, the slow trends) and writes a short note connecting what moved, from slow to fast:
 * El Niño → the season's weather, a chokepoint → fuel prices, a CME → radio tonight. Facts only from the data given.
 * Skipped when nothing changed since the last note (same facts, same hash).
 */
class EarthNote implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 21600;

    public function __construct(public bool $force = false)
    {
        $this->onQueue('llm-bulk');
    }

    public function middleware(): array
    {
        return [new Middleware\Fresh(180, false)];
    }

    public function handle(Analyst $llm): void
    {
        $facts = $this->facts();
        $hash = hash('sha256', $facts);
        if (! $this->force && Summary::where('kind', 'earth_note')->latest()->value('input_hash') === $hash) {
            return;
        }
        Activity::start('llm', 'Earth and systems note', null);
        try {
            $r = $llm->ask('earth.note',
                'You write the "Earth and systems" note for one person living near '.\App\Support\Home::area().', who also follows a set of places in '
                .'the US and Mexico. From the measured data below, write 4 to 6 short plain sentences that CONNECT what moved: say how one '
                .'thing affects another (from slow trends to today), what is unusual against normal, and what it means for him. Lead with '
                .'the most important. Use only the facts given; keep numbers exact; do not list everything; say "quiet" if little moved.',
                $facts, 420, null, 0.3);
            Summary::create(['kind' => 'earth_note', 'content' => trim($r['content']), 'model' => $r['model'], 'input_hash' => $hash,
                'seconds' => $r['seconds'] ?? null, 'tokens_in' => $r['tokens_in'] ?? null, 'tokens_out' => $r['tokens_out'] ?? null]);
        } finally {
            Activity::finish('llm', 'Earth and systems note written');
        }
    }

    /** The data, as compact lines. Public so a hand-written note can be made from the same facts. */
    public function facts(): string
    {
        $l = [];
        foreach (Watch::open()->where('level', '!=', 'quiet')->orderByDesc('level')->limit(10)->get() as $w) {
            $l[] = "WATCH ({$w->level}): {$w->title}".($w->why ? " — {$w->why}" : '');
        }
        $v = Snapshot::get('planet', 'vitals')?->data ?? [];
        if (isset($v['enso']['oni'])) {
            $l[] = "EL NIÑO: ONI {$v['enso']['oni']} ({$v['enso']['state']}, {$v['enso']['season']}). {$v['enso']['effects']}";
        }
        if (isset($v['coral']['dhw'])) {
            $l[] = "CORAL (".\App\Feeds\PlanetVitals::reef()."): {$v['coral']['alert']}, {$v['coral']['dhw']} degree heating weeks, water {$v['coral']['sst']}°C ({$v['coral']['anomaly']}°C above normal)";
        }
        if (isset($v['co2']['ppm'])) {
            $l[] = "CO2: {$v['co2']['ppm']} ppm, +{$v['co2']['change']} in a year";
        }
        foreach (['ice_north' => 'Arctic', 'ice_south' => 'Antarctic'] as $k => $n) {
            if (isset($v[$k]['mkm2'])) {
                $l[] = sprintf('%s SEA ICE: %.2f million km², %+.2f vs the 1991–2020 normal for the date', $n, $v[$k]['mkm2'], $v[$k]['anomaly']);
            }
        }
        $here = Location::where('is_home', true)->first();
        if ($here) {
            $a = app(\App\Services\DashboardData::class)->around($here, false);
            if ($a['sea']['now'] ?? null) {
                $l[] = sprintf('SEA at %s: %.1f m waves, water %.1f°C, next 24 h up to %.1f m', $a['sea']['name'], $a['sea']['now']['wave_height'] ?? 0,
                    $a['sea']['now']['sea_surface_temperature'] ?? 0, max(0, ...array_map(fn ($h) => $h['waves'] ?? 0, $a['sea']['next'] ?: [['waves' => 0]])));
            }
            if ($a['air'] ?? null) {
                $l[] = sprintf('AIR at %s: AQI %d, %s, dust %d µg/m³', $here->name, $a['air']['aqi']['v'], $a['air']['cause'], $a['air']['dust']);
            }
            foreach (array_slice($a['ground'], 0, 2) as $e) {
                $l[] = "NEAR {$here->name}: {$e['title']}, {$e['km']} km {$e['dir']}";
            }
        }
        $sp = app(\App\Services\DashboardData::class)->space();
        $fc = max(0, ...array_column($sp['kp_forecast'] ?: [['kp' => 0]], 'kp'));
        $l[] = sprintf('SPACE: solar wind %s km/s, Bz %s nT, Kp forecast up to %.1f in 3 days%s', Series::latest('sw_speed')?->value ?? '?',
            Series::latest('sw_bz')?->value ?? '?', $fc, ($sp['cmes']['arrivals'] ?? []) ? ', a CME arrival predicted' : '');
        $open = collect($sp['wspr'] ?? [])->where('spots', '>', 0)->pluck('band')->implode(', ');
        if ($open) {
            $l[] = "RADIO from ".(\App\Support\Home::region() ?: \App\Support\Home::local())." (WSPR, last hour): open on {$open}";
        }
        foreach (Point::where('kind', 'chokepoint')->get() as $p) {
            $z = ($m = Series::latest("transits:{$p->external_id}")) ? Series::z("transits:{$p->external_id}", $m->value, null, null) : null;
            if ($z !== null && $z <= -2) {
                $l[] = sprintf('SHIPPING: %s %d ships on the last day, far below normal', $p->name, $m->value);
            }
        }
        foreach (Snapshot::get('fuel_mx', 'by_place')?->data ?? [] as $id => $t) {
            if ($here && (int) $id === $here->id && isset($t['regular'])) {
                $l[] = sprintf('FUEL near %s: regular $%.2f, premium $%.2f a litre (pesos)', $here->name, $t['regular']['median'], $t['premium']['median'] ?? 0);
            }
        }
        $food = Series::latest('fao:food');
        if ($food) {
            $l[] = sprintf('WORLD FOOD PRICES (FAO): %.1f', $food->value);
        }

        return implode("\n", $l);
    }
}
