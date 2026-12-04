<?php

namespace App\Feeds;

use App\Models\Metric;
use App\Models\Snapshot;

/**
 * Military-flagged aircraft currently broadcasting ADS-B (adsb.lol community network).
 * Only aircraft that choose to broadcast appear, so treat the count as a rough signal:
 * unusual clustering or a jump vs. normal can be interesting.
 */
class MilitaryAircraft extends Fetcher
{
    public function fetch(): int
    {
        $ac = collect($this->get()->json('ac', []))->filter(fn ($a) => isset($a['lat'], $a['lon']));
        Metric::record($this->key, 'mil_aircraft', (float) $ac->count(), now()->startOfMinute());
        Snapshot::put($this->key, 'current', $ac->map(fn ($a) => [
            'lat' => round($a['lat'], 3), 'lon' => round($a['lon'], 3),
            'flight' => trim($a['flight'] ?? '') ?: null, 'type' => $a['t'] ?? null,
            'desc' => $a['desc'] ?? null, 'alt_ft' => is_numeric($a['alt_baro'] ?? null) ? (int) $a['alt_baro'] : null,
        ])->values()->all());

        return $ac->count();
    }
}
