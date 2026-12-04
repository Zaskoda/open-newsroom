<?php

namespace App\Feeds;

use App\Models\Snapshot;
use App\Support\Profiles;
use App\Support\Series;
use Illuminate\Support\Carbon;

/**
 * Open-Meteo marine: waves, swell and sea temperature at each place's sea (the shore, or its sea point: a nearby coast for
 * an inland place). Now as time series; the next 48 hours as a snapshot for "sea today" and the kite and beach calls.
 */
class Marine extends Fetcher
{
    public function fetch(): int
    {
        $n = 0;
        foreach (Profiles::withSea() as [$loc, $p]) {
            $r = $this->get(null, ['latitude' => $p['sea']['lat'], 'longitude' => $p['sea']['lon'],
                'current' => 'wave_height,wave_direction,wave_period,swell_wave_height,sea_surface_temperature',
                'hourly' => 'wave_height,wave_period,swell_wave_height', 'forecast_days' => 2, 'timeformat' => 'unixtime'])->json();
            $c = $r['current'] ?? null;
            if (! $c) {
                continue;
            }
            $at = Carbon::createFromTimestamp($c['time']);
            foreach (['wave_height' => 'sea_waves', 'wave_period' => 'sea_period', 'sea_surface_temperature' => 'sea_temp'] as $f => $name) {
                if (isset($c[$f])) {
                    Series::record($this->key, $name, (float) $c[$f], $loc->id, $at);
                }
            }
            $h = $r['hourly'] ?? [];
            Snapshot::put($this->key, 'loc_'.$loc->id, ['sea' => $p['sea'], 'current' => $c,
                'hourly' => collect($h['time'] ?? [])->map(fn ($t, $i) => ['t' => $t, 'waves' => $h['wave_height'][$i] ?? null,
                    'period' => $h['wave_period'][$i] ?? null, 'swell' => $h['swell_wave_height'][$i] ?? null])->all()]);
            $n++;
        }

        return $n;
    }
}
