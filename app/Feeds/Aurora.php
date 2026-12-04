<?php

namespace App\Feeds;

use App\Models\Location;
use App\Models\Snapshot;
use App\Support\Series;

/**
 * NOAA OVATION aurora nowcast: chance of aurora overhead on a 1° grid. For each place, the chance of SEEING it is
 * taken as the highest chance within ~1,000 km poleward (aurora low on the horizon is visible from far away).
 */
class Aurora extends Fetcher
{
    public function fetch(): int
    {
        $j = $this->get('https://services.swpc.noaa.gov/json/ovation_aurora_latest.json')->json();
        $grid = [];
        foreach ($j['coordinates'] ?? [] as [$lon, $lat, $p]) {
            if ($p > 0) {
                $grid[(int) round($lon)][(int) round($lat)] = (int) $p;
            }
        }
        $out = [];
        foreach (Location::ordered()->get() as $loc) {
            $lon = (int) round($loc->longitude < 0 ? $loc->longitude + 360 : $loc->longitude);
            $lat = (int) round($loc->latitude);
            $best = 0;
            $pole = $lat >= 0 ? 1 : -1;
            for ($dl = 0; $dl <= 9; $dl++) {
                for ($dx = -6; $dx <= 6; $dx++) {
                    $best = max($best, $grid[($lon + $dx + 360) % 360][$lat + $pole * $dl] ?? 0);
                }
            }
            Series::record($this->key, 'aurora', $best, $loc->id);
            $out[$loc->id] = $best;
        }
        Snapshot::put($this->key, 'by_place', ['at' => $j['Observation Time'] ?? null, 'forecast' => $j['Forecast Time'] ?? null, 'places' => $out]);

        return count($out);
    }
}
