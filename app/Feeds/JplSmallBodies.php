<?php

namespace App\Feeds;

use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/**
 * NASA JPL: asteroids passing within 0.05 AU (about 20 times the Moon's distance) in the next 30 days, and the
 * latest bright fireballs (meteors) detected by US government sensors.
 */
class JplSmallBodies extends Fetcher
{
    public const LD_AU = 0.00257;   // the Moon's distance in AU

    public function fetch(): int
    {
        $cad = $this->get('https://ssd-api.jpl.nasa.gov/cad.api', ['dist-max' => '0.05', 'date-min' => 'now', 'date-max' => '+30', 'sort' => 'date'])->json();
        $f = array_flip($cad['fields'] ?? []);
        $close = collect($cad['data'] ?? [])->map(fn ($r) => ['name' => $r[$f['des']], 'at' => Carbon::parse($r[$f['cd']], 'UTC')->getTimestamp(),
            'ld' => round((float) $r[$f['dist']] / self::LD_AU, 1), 'kms' => round((float) $r[$f['v_rel']], 1),
            // size from absolute magnitude H (albedo ~0.14): D(m) ≈ 1329 km / sqrt(0.14) × 10^(-H/5)
            'size_m' => (int) round(1329000 / sqrt(0.14) * 10 ** (-(float) $r[$f['h']] / 5))])->values()->all();
        $fb = $this->get('https://ssd-api.jpl.nasa.gov/fireball.api', ['limit' => 8])->json();
        $g = array_flip($fb['fields'] ?? []);
        $balls = collect($fb['data'] ?? [])->map(fn ($r) => ['at' => Carbon::parse($r[$g['date']], 'UTC')->getTimestamp(),
            'energy_kt' => (float) $r[$g['impact-e']], 'lat' => $r[$g['lat']] === null ? null : (float) $r[$g['lat']] * ($r[$g['lat-dir']] === 'S' ? -1 : 1),
            'lon' => $r[$g['lon']] === null ? null : (float) $r[$g['lon']] * ($r[$g['lon-dir']] === 'W' ? -1 : 1), 'alt_km' => $r[$g['alt']] === null ? null : (float) $r[$g['alt']]])->all();
        Snapshot::put($this->key, 'small_bodies', ['close' => $close, 'fireballs' => $balls]);

        return count($close);
    }
}
