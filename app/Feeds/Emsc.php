<?php

namespace App\Feeds;

use Illuminate\Support\Carbon;

/**
 * EMSC / SeismicPortal: quakes, often minutes ahead of USGS. Two queries: the world at M4.5+, and Mexico, Central
 * America and the Caribbean at M3+ (the home region). Quakes another agency already reported are skipped.
 */
class Emsc extends Fetcher
{
    use Quakes;

    public function fetch(): int
    {
        $start = now()->subHours(6)->utc()->format('Y-m-d\TH:i:s');
        $base = ['format' => 'json', 'start' => $start, 'orderby' => 'time', 'limit' => 300];
        $features = array_merge(
            $this->get($this->config['url'], $base + ['minmag' => 4.5])->json('features', []),
            $this->get($this->config['url'], $base + ['minmag' => 3, 'minlat' => 5, 'maxlat' => 33, 'minlon' => -120, 'maxlon' => -58])->json('features', []),
        );
        $new = 0;
        foreach (collect($features)->unique('id') as $f) {
            $p = $f['properties'];
            $at = Carbon::parse($p['time']);
            $mag = (float) $p['mag'];
            if ($this->knownQuake($p['lat'], $p['lon'], $at)) {
                continue;
            }
            $region = ucwords(strtolower($p['flynn_region'] ?? ''));
            $new += $this->upsertEvent($p['unid'], [
                'kind' => 'earthquake', 'title' => sprintf('M %.1f - %s', $mag, $region), 'magnitude' => $mag,
                'severity' => match (true) { $mag >= 7 => 3, $mag >= 6 => 2, $mag >= 4.5 => 1, default => 0 },
                'latitude' => $p['lat'], 'longitude' => $p['lon'], 'occurred_at' => $at,
                'url' => 'https://www.emsc-csem.org/Earthquake_information/earthquake.php?id='.($p['source_id'] ?? ''),
                'data' => ['place' => $region, 'depth_km' => $p['depth'] ?? null, 'agency' => 'EMSC ('.($p['auth'] ?? '?').')'],
            ]);
        }

        return $new;
    }
}
