<?php

namespace App\Feeds;

use App\Models\Snapshot;
use App\Support\Profiles;
use Illuminate\Support\Facades\Http;

/**
 * Conditions at the places known for a sport (Profiles::SPORTS): wind for kiting and windsurfing, swell for surfing,
 * a calm sea for diving, new and coming snow at the mountains. Open-Meteo's forecast (and, for water sports, its marine
 * model just offshore), one snapshot per place ("spots", "loc_<id>"). Support/Spots turns them into a report.
 */
class SpotConditions extends Fetcher
{
    private const FORECAST = 'https://api.open-meteo.com/v1/forecast';

    private const MARINE = 'https://marine-api.open-meteo.com/v1/marine';

    public function fetch(): int
    {
        $n = 0;
        foreach (Profiles::spots() as [$loc, $p]) {
            $sports = $p['sports'];
            $f = Http::withOptions(['force_ip_resolve' => 'v4'])->timeout(20)->get(self::FORECAST, [
                'latitude' => $loc->latitude, 'longitude' => $loc->longitude, 'timezone' => 'auto', 'wind_speed_unit' => 'kn',
                'hourly' => 'wind_speed_10m,wind_gusts_10m,wind_direction_10m,snowfall,snow_depth,temperature_2m',
                'past_days' => 1, 'forecast_days' => 3, 'timeformat' => 'unixtime',
            ])->json();
            $h = $f['hourly'] ?? null;
            if (! $h) {
                continue;
            }
            $now = time();
            $hours = collect($h['time'])->map(fn ($t, $i) => ['t' => $t, 'kt' => $h['wind_speed_10m'][$i] ?? null, 'gust' => $h['wind_gusts_10m'][$i] ?? null,
                'dir' => $h['wind_direction_10m'][$i] ?? null, 'snow' => $h['snowfall'][$i] ?? 0, 'depth' => $h['snow_depth'][$i] ?? null,
                'temp' => $h['temperature_2m'][$i] ?? null]);
            $past = $hours->filter(fn ($x) => $x['t'] <= $now && $x['t'] > $now - 86400);
            $next = $hours->filter(fn ($x) => $x['t'] > $now);
            $data = ['name' => $loc->name, 'id' => $loc->id, 'lat' => $loc->latitude, 'lon' => $loc->longitude, 'tz' => $f['timezone'] ?? $loc->timezone,
                'sports' => $sports, 'at' => $now,
                'wind' => $next->take(24)->map(fn ($x) => ['t' => $x['t'], 'kt' => $x['kt'], 'gust' => $x['gust'], 'dir' => $x['dir']])->values()->all(),
                'snow' => ['past24' => round($past->sum('snow'), 1), 'next72' => round($next->take(72)->sum('snow'), 1),
                    'depth' => $past->last()['depth'] ?? null, 'temp' => $past->last()['temp'] ?? null]];
            if (array_intersect($sports, ['surf', 'dive', 'kite', 'windsurf']) && ($sea = $p['spot_sea'] ?? null)) {
                $m = Http::withOptions(['force_ip_resolve' => 'v4'])->timeout(20)->get(self::MARINE, [
                    'latitude' => $sea['lat'], 'longitude' => $sea['lon'], 'timeformat' => 'unixtime',
                    'current' => 'wave_height,swell_wave_height,swell_wave_period,swell_wave_direction,sea_surface_temperature',
                    'hourly' => 'swell_wave_height,swell_wave_period,wave_height', 'forecast_days' => 2,
                ])->json();
                $data['sea'] = $m['current'] ?? null;
                $mh = $m['hourly'] ?? [];
                $data['swell'] = collect($mh['time'] ?? [])->map(fn ($t, $i) => ['t' => $t, 'h' => $mh['swell_wave_height'][$i] ?? null,
                    'p' => $mh['swell_wave_period'][$i] ?? null, 'waves' => $mh['wave_height'][$i] ?? null])->filter(fn ($x) => $x['t'] > $now)->take(24)->values()->all();
            }
            Snapshot::put($this->key, 'loc_'.$loc->id, $data);
            $n++;
        }

        return $n;
    }
}
