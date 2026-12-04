<?php

namespace App\Feeds;

use App\Models\Location;
use App\Models\Metric;
use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/**
 * Open-Meteo forecast for every active location in ONE request
 * (comma-separated coordinates). Wind in knots — handy for kiteboarding.
 */
class OpenMeteo extends Fetcher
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
            'current' => 'temperature_2m,relative_humidity_2m,apparent_temperature,weather_code,is_day,'
                .'wind_speed_10m,wind_direction_10m,wind_gusts_10m,precipitation,cape',
            'hourly' => 'temperature_2m,precipitation_probability,weather_code,wind_speed_10m,wind_direction_10m,wind_gusts_10m',
            'daily' => 'temperature_2m_max,temperature_2m_min,weather_code,sunrise,sunset,wind_speed_10m_max,wind_gusts_10m_max,'
                .'precipitation_probability_max,wind_direction_10m_dominant,uv_index_max',
            'forecast_days' => 7,
            'wind_speed_unit' => 'kn',
            'timeformat' => 'unixtime',
            'timezone' => 'auto',          // daily values per local day; timestamps stay unix (UTC)
        ])->json();
        $results = isset($res[0]) ? $res : [$res];    // a single location returns an object, not a list

        foreach ($locations->values() as $i => $loc) {
            $r = $results[$i] ?? null;
            if (! $r) {
                continue;
            }
            $c = $r['current'];
            $at = Carbon::createFromTimestamp($c['time']);
            // cape: energy for thunderstorms (J/kg); 1,000+ moderate, 2,500+ strong
            foreach (['temperature_2m' => 'temperature', 'wind_speed_10m' => 'wind_speed', 'wind_gusts_10m' => 'wind_gusts', 'cape' => 'cape'] as $field => $name) {
                if (isset($c[$field])) {
                    Metric::record($this->key, $name, (float) $c[$field], $at, $loc->id);
                }
            }
            // next 24 hours, as rows, for charts
            $h = $r['hourly'];
            $start = max(0, collect($h['time'])->search(fn ($t) => $t >= $c['time'] - 3600) ?: 0);
            $hourly = [];
            for ($j = $start; $j < min($start + 24, count($h['time'])); $j++) {
                $hourly[] = ['t' => $h['time'][$j], 'temp' => $h['temperature_2m'][$j], 'rain' => $h['precipitation_probability'][$j],
                    'code' => $h['weather_code'][$j], 'wind' => $h['wind_speed_10m'][$j],
                    'gust' => $h['wind_gusts_10m'][$j], 'dir' => $h['wind_direction_10m'][$j]];
            }
            $d = $r['daily'];
            $daily = [];
            foreach ($d['time'] as $j => $t) {
                $daily[] = ['t' => $t, 'max' => $d['temperature_2m_max'][$j], 'min' => $d['temperature_2m_min'][$j],
                    'code' => $d['weather_code'][$j], 'sunrise' => $d['sunrise'][$j], 'sunset' => $d['sunset'][$j],
                    'wind_max' => $d['wind_speed_10m_max'][$j], 'gust_max' => $d['wind_gusts_10m_max'][$j],
                    'rain' => $d['precipitation_probability_max'][$j] ?? null, 'dir' => $d['wind_direction_10m_dominant'][$j] ?? null,
                    'uv' => $d['uv_index_max'][$j] ?? null];
            }
            Snapshot::put($this->key, 'loc_'.$loc->id, [
                'current' => ['temp' => $c['temperature_2m'], 'feels' => $c['apparent_temperature'],
                    'humidity' => $c['relative_humidity_2m'], 'code' => $c['weather_code'], 'is_day' => (bool) $c['is_day'],
                    'wind' => $c['wind_speed_10m'], 'gust' => $c['wind_gusts_10m'], 'dir' => $c['wind_direction_10m'],
                    'precip' => $c['precipitation'], 'at' => $c['time']],
                'hourly' => $hourly,
                'daily' => $daily,
            ]);
        }

        return $locations->count();
    }
}
