<?php

namespace App\Feeds;

use App\Models\Location;
use App\Models\Snapshot;
use App\Support\Series;
use Illuminate\Support\Carbon;

/** Open-Meteo flood (GloFAS): river discharge forecast at Here and the Regulars; "unusual" comes from its normal range. */
class RiverFlow extends Fetcher
{
    public function fetch(): int
    {
        $locs = Location::watched()->get();
        $res = $this->get(null, ['latitude' => $locs->pluck('latitude')->implode(','), 'longitude' => $locs->pluck('longitude')->implode(','),
            'daily' => 'river_discharge,river_discharge_max', 'past_days' => 1, 'forecast_days' => 7, 'timeformat' => 'unixtime'])->json();
        $results = isset($res[0]) ? $res : [$res];
        foreach ($locs->values() as $i => $loc) {
            $d = $results[$i]['daily'] ?? null;
            if (! $d) {
                continue;
            }
            Series::record($this->key, 'river', (float) ($d['river_discharge'][1] ?? $d['river_discharge'][0] ?? 0), $loc->id, Carbon::today());
            Snapshot::put($this->key, 'loc_'.$loc->id, ['days' => collect($d['time'])->map(fn ($t, $k) => ['t' => $t, 'q' => $d['river_discharge'][$k] ?? null,
                'max' => $d['river_discharge_max'][$k] ?? null])->all()]);
        }

        return $locs->count();
    }
}
