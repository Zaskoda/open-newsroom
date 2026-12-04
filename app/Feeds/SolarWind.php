<?php

namespace App\Feeds;

use App\Models\Snapshot;
use App\Support\Series;
use Illuminate\Support\Carbon;

/**
 * NOAA SWPC real-time solar wind (from the L1 spacecraft, ~30–60 minutes ahead of Earth): speed, density and the
 * magnetic field's Bz. Fast wind with a strongly southward Bz (negative) is what drives geomagnetic storms.
 * Also the 3-day Kp forecast. Readings are kept as series (thinned to hourly after 48 h).
 */
class SolarWind extends Fetcher
{
    public function fetch(): int
    {
        $n = 0;
        $active = fn (array $rows) => collect($rows)->where('active', true)->take(60);   // the last hour, primary spacecraft
        foreach ($active($this->get('https://services.swpc.noaa.gov/json/rtsw/rtsw_wind_1m.json')->json() ?? []) as $r) {
            $at = Carbon::parse($r['time_tag'], 'UTC');
            foreach (['proton_speed' => 'sw_speed', 'proton_density' => 'sw_density'] as $f => $name) {
                if ($r[$f] !== null) {
                    Series::record($this->key, $name, (float) $r[$f], null, $at);
                    $n++;
                }
            }
        }
        foreach ($active($this->get('https://services.swpc.noaa.gov/json/rtsw/rtsw_mag_1m.json')->json() ?? []) as $r) {
            if ($r['bz_gsm'] !== null) {
                Series::record($this->key, 'sw_bz', (float) $r['bz_gsm'], null, Carbon::parse($r['time_tag'], 'UTC'));
                $n++;
            }
        }
        $fc = collect($this->get('https://services.swpc.noaa.gov/products/noaa-planetary-k-index-forecast.json')->json() ?? [])
            ->filter(fn ($r) => is_array($r) && ($r['observed'] ?? '') !== 'observed')->map(fn ($r) => ['t' => Carbon::parse($r['time_tag'], 'UTC')->getTimestamp(),
                'kp' => (float) $r['kp'], 'scale' => $r['noaa_scale'] ?? null])->values()->all();
        Snapshot::put($this->key, 'kp_forecast', $fc);

        return $n;
    }
}
