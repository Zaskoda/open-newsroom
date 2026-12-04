<?php

namespace App\Feeds;

use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/** NOAA National Hurricane Center — currently active tropical systems (Atlantic + E. Pacific). */
class NhcStorms extends Fetcher
{
    public function fetch(): int
    {
        $storms = $this->get()->json('activeStorms', []) ?? [];
        Snapshot::put($this->key, 'active', $storms);   // empty list = no active storms
        $new = 0;
        foreach ($storms as $s) {
            $kt = (int) ($s['intensity'] ?? 0);
            $new += $this->upsertEvent($s['id'].'@'.($s['lastUpdate'] ?? ''), [
                'kind' => 'storm',
                'title' => trim(($s['classification'] ?? '').' '.($s['name'] ?? '')).' — '.$kt.' kt',
                'severity' => match (true) { $kt >= 96 => 3, $kt >= 64 => 2, $kt >= 34 => 1, default => 0 },
                'magnitude' => $kt,
                'latitude' => $s['latitudeNumeric'] ?? null,
                'longitude' => $s['longitudeNumeric'] ?? null,
                'occurred_at' => Carbon::parse($s['lastUpdate'] ?? 'now'),
                'url' => $s['publicAdvisory']['url'] ?? 'https://www.nhc.noaa.gov/',
                'data' => [
                    'storm_id' => $s['id'] ?? null,
                    'name' => $s['name'] ?? null,
                    'classification' => $s['classification'] ?? null,
                    'pressure_mb' => $s['pressure'] ?? null,
                    'movement' => trim(($s['movementDir'] ?? '').'° at '.($s['movementSpeed'] ?? '?').' mph'),
                ],
            ]);
        }

        return $new;
    }
}
