<?php

namespace App\Feeds;

use Illuminate\Support\Carbon;

/** USGS earthquake GeoJSON feed. https://earthquake.usgs.gov/earthquakes/feed/ */
class UsgsQuakes extends Fetcher
{
    public function fetch(): int
    {
        $new = 0;
        foreach ($this->get()->json('features', []) as $f) {
            $p = $f['properties'];
            [$lon, $lat, $depth] = $f['geometry']['coordinates'] + [null, null, null];
            $mag = (float) ($p['mag'] ?? 0);
            // USGS has the impact data (PAGER, felt reports): it replaces the same quake from EMSC or SSN
            $at = Carbon::createFromTimestampMs($p['time']);
            \App\Models\Event::where('kind', 'earthquake')->where('source_key', '!=', $this->key)
                ->whereBetween('occurred_at', [$at->copy()->subMinutes(2), $at->copy()->addMinutes(2)])->get()
                ->filter(fn ($e) => \App\Support\Geo::km((float) $lat, (float) $lon, (float) $e->latitude, (float) $e->longitude) <= 150)
                ->each->delete();
            $new += $this->upsertEvent($f['id'], [
                'kind' => 'earthquake',
                'title' => $p['title'] ?? ('M '.$mag),
                'magnitude' => $mag,
                'severity' => match (true) { $mag >= 7 => 3, $mag >= 6 => 2, $mag >= 4.5 => 1, default => 0 },
                'latitude' => $lat,
                'longitude' => $lon,
                'occurred_at' => Carbon::createFromTimestampMs($p['time']),
                'url' => $p['url'] ?? null,
                'data' => [
                    'place' => $p['place'] ?? null,
                    'depth_km' => $depth,
                    'tsunami' => (bool) ($p['tsunami'] ?? false),
                    'pager_alert' => $p['alert'] ?? null,     // green / yellow / orange / red impact estimate
                    'felt' => $p['felt'] ?? null,
                ],
            ]);
        }

        return $new;
    }
}
