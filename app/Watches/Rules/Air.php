<?php

namespace App\Watches\Rules;

use App\Models\Location;
use App\Support\Geo;
use App\Support\Series;
use App\Watches\Watches;

/**
 * Bad air, always with its cause: Saharan dust (dust), smoke (fine particles with a fire within 300 km), or local.
 * Here: AQI over 100 is a heads-up; a Regular: over 150. Heavy Saharan dust at Here is a heads-up on its own.
 */
class Air
{
    public function check(Watches $w): void
    {
        foreach (Location::watched()->get() as $loc) {
            $aqi = Series::latest('us_aqi', $loc->id);
            if (! $aqi || $aqi->observed_at->lt(now()->subHours(3))) {
                continue;
            }
            $dust = (float) (Series::latest('dust', $loc->id)?->value ?? 0);
            $here = $loc->layer === 'here';
            $fire = Geo::events($loc->latitude, $loc->longitude, 300, 72, ['fire'])->first();
            $cause = match (true) {
                $dust >= 50 => 'Saharan dust',
                $fire !== null => 'smoke, likely from '.$fire->title.sprintf(' (%d km %s)', round($fire->km), $fire->dir),
                default => 'local pollution or haze',
            };
            if ($aqi->value > ($here ? 100 : 150) || ($here && $dust >= 80)) {
                $w->raise("air:{$loc->id}", 'air', 'heads_up', sprintf('Poor air in %s: AQI %d · %s', $loc->name, $aqi->value, $cause), [
                    'detail' => $aqi->value > 150 ? 'Unhealthy for everyone: limit time outdoors.' : 'Unhealthy for sensitive people: easy on the outdoor exercise.',
                    'why' => $here ? 'Where you are' : "One of your places", 'confidence' => 'measured', 'location_id' => $loc->id,
                    'latitude' => $loc->latitude, 'longitude' => $loc->longitude, 'data' => ['aqi' => $aqi->value, 'dust' => $dust, 'cause' => $cause], 'grace_minutes' => 120]);
            }
        }
    }
}
