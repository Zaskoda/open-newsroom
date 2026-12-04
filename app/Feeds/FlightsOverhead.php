<?php

namespace App\Feeds;

use App\Models\Location;
use App\Models\Snapshot;
use App\Support\Series;

/**
 * OpenSky (anonymous): aircraft over Here right now, in a box about 120 km across. The count is a series (a sudden
 * empty sky over a busy route is a signal: weather, closure); the list is shown on the Travel page.
 */
class FlightsOverhead extends Fetcher
{
    public function fetch(): int
    {
        $here = Location::where('is_home', true)->first();
        if (! $here) {
            return 0;
        }
        $s = $this->get(null, ['lamin' => $here->latitude - 0.55, 'lamax' => $here->latitude + 0.55,
            'lomin' => $here->longitude - 0.6, 'lomax' => $here->longitude + 0.6])->json('states') ?? [];
        $planes = collect($s)->map(fn ($r) => ['callsign' => trim((string) $r[1]), 'country' => $r[2], 'lon' => $r[5], 'lat' => $r[6],
            'alt_m' => $r[7] ?? $r[13], 'ground' => (bool) $r[8], 'kt' => $r[9] === null ? null : round($r[9] * 1.94384), 'track' => $r[10]])->values()->all();
        Series::record($this->key, 'flights_over', count($planes), $here->id);
        Snapshot::put($this->key, 'here', ['place' => $here->name, 'at' => now()->getTimestamp(), 'planes' => $planes]);

        return count($planes);
    }
}
