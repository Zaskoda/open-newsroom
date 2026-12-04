<?php

namespace App\Feeds;

use App\Models\Location;
use App\Models\Metric;
use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/** Open-Meteo air quality for every location (one request). US AQI: 0–50 good … 300+ hazardous. */
class AirQuality extends Fetcher
{
    public function fetch(): int
    {
        $locations = Location::ordered()->get();
        if ($locations->isEmpty()) {
            return 0;
        }
        $res = $this->get(null, [
            'latitude' => $locations->pluck('latitude')->implode(','),
            'longitude' => $locations->pluck('longitude')->implode(','),
            'current' => 'us_aqi,pm2_5,pm10,ozone,dust,uv_index,aerosol_optical_depth',
            'timeformat' => 'unixtime',
        ])->json();
        $results = isset($res[0]) ? $res : [$res];
        foreach ($locations->values() as $i => $loc) {
            $c = $results[$i]['current'] ?? null;
            if (! $c) {
                continue;
            }
            Snapshot::put($this->key, 'loc_'.$loc->id, $c);
            // AQI, and what is behind it: dust (Saharan), fine particles (smoke, traffic), haze (aerosol optical depth)
            foreach (['us_aqi' => 'us_aqi', 'dust' => 'dust', 'pm2_5' => 'pm2_5', 'aerosol_optical_depth' => 'aod'] as $field => $name) {
                if (isset($c[$field])) {
                    Metric::record($this->key, $name, (float) $c[$field], Carbon::createFromTimestamp($c['time']), $loc->id);
                }
            }
        }

        return $locations->count();
    }
}
