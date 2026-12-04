<?php

namespace App\Feeds;

use App\Models\Snapshot;

/** Where the ISS At — live ISS position. Keeps the last ~90 minutes as a ground track (one orbit). */
class IssPosition extends Fetcher
{
    public function fetch(): int
    {
        $p = $this->get()->json();
        $point = [
            'lat' => round($p['latitude'], 4), 'lon' => round($p['longitude'], 4),
            'alt_km' => round($p['altitude'], 1), 'speed_kmh' => round($p['velocity']),
            'visibility' => $p['visibility'] ?? null, 'at' => $p['timestamp'],
        ];
        Snapshot::put($this->key, 'current', $point);
        $track = Snapshot::get($this->key, 'track')?->data ?? [];
        $track[] = [$point['lat'], $point['lon'], $point['at']];
        $track = array_values(array_filter($track, fn ($t) => $t[2] > $point['at'] - 92 * 60));
        Snapshot::put($this->key, 'track', $track);

        return 1;
    }
}
