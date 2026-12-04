<?php

namespace App\Watches\Rules;

use App\Feeds\NdbcBuoys;
use App\Models\Metric;
use App\Models\Snapshot;
use App\Support\Geo;
use App\Support\Profiles;
use App\Support\Series;
use App\Watches\Watches;

/**
 * The sea around the owner's coasts:
 *  pressure  a buoy's pressure falling 4+ hPa in 3 hours (a storm coming), for places with a sea within 900 km
 *  rough     waves at a place's sea of 2.5 m+ now, or 3 m+ in the next 24 hours
 */
class Sea
{
    public function check(Watches $w): void
    {
        $seas = Profiles::withSea();
        foreach (NdbcBuoys::BUOYS as $id => [$name, $lat, $lon]) {
            $now = Series::latest("buoy:{$id}:pres");
            if (! $now || $now->observed_at->lt(now()->subHours(2))) {
                continue;
            }
            $then = Metric::where('name', "buoy:{$id}:pres")->where('observed_at', '<=', $now->observed_at->copy()->subHours(3))->latest('observed_at')->first();
            if (! $then || $then->observed_at->lt($now->observed_at->copy()->subHours(4)) || $then->value - $now->value < 4) {
                continue;
            }
            $near = collect($seas)->map(fn ($x) => [$x[0], Geo::km($lat, $lon, $x[1]['sea']['lat'], $x[1]['sea']['lon'])])->filter(fn ($x) => $x[1] <= 900)->sortBy(1)->first();
            if (! $near) {
                continue;
            }
            $drop = round($then->value - $now->value, 1);
            $w->raise("sea:pres:{$id}", 'sea', 'heads_up', "Pressure falling fast offshore: {$drop} hPa in 3 h at the {$name} buoy", [
                'detail' => sprintf('Now %.1f hPa. A fast drop at sea often comes before a storm or strong winds.', $now->value),
                'why' => sprintf('%s is %d km from the buoy', $near[0]->name, round($near[1])), 'confidence' => 'measured', 'location_id' => $near[0]->id,
                'latitude' => $lat, 'longitude' => $lon, 'url' => "https://www.ndbc.noaa.gov/station_page.php?station={$id}",
                'data' => ['drop' => $drop, 'pres' => $now->value], 'grace_minutes' => 120]);
        }
        foreach ($seas as [$loc, $p]) {
            $snap = Snapshot::get('marine', 'loc_'.$loc->id)?->data;
            if (! $snap) {
                continue;
            }
            $nowWaves = (float) ($snap['current']['wave_height'] ?? 0);
            $peak = collect($snap['hourly'] ?? [])->filter(fn ($h) => $h['t'] <= now()->addDay()->getTimestamp() && $h['t'] >= now()->getTimestamp())
                ->sortByDesc('waves')->first();
            if ($nowWaves >= 2.5 || ($peak['waves'] ?? 0) >= 3) {
                $when = $nowWaves >= 2.5 ? 'now' : 'around '.\Illuminate\Support\Carbon::createFromTimestamp($peak['t'], $loc->timezone)->format('D H:00');
                $h = max($nowWaves, (float) ($peak['waves'] ?? 0));
                $w->raise("sea:rough:{$loc->id}", 'sea', 'heads_up', sprintf('Rough sea at %s: waves to %.1f m %s', $p['sea']['name'], $h, $when), [
                    'detail' => 'Small boats, swimming and kiting: check conditions before going out.', 'why' => $loc->name === $p['sea']['name'] ? "{$loc->name} is on the coast" : "{$p['sea']['name']} is {$loc->name}'s coast",
                    'confidence' => 'measured', 'location_id' => $loc->id, 'latitude' => $p['sea']['lat'], 'longitude' => $p['sea']['lon'],
                    'data' => ['waves' => $h], 'grace_minutes' => 120]);
            }
        }
    }
}
