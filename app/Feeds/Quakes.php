<?php

namespace App\Feeds;

use App\Models\Event;
use App\Support\Geo;
use Carbon\CarbonInterface;

/** Several agencies report the same quake (USGS, EMSC, Mexico's SSN): one quake is kept, whoever reported it first. */
trait Quakes
{
    /** Another source already has this quake (within 2 minutes and 150 km)? */
    protected function knownQuake(float $lat, float $lon, CarbonInterface $at): bool
    {
        return Event::where('kind', 'earthquake')->where('source_key', '!=', $this->key)
            ->whereBetween('occurred_at', [$at->copy()->subMinutes(2), $at->copy()->addMinutes(2)])
            ->whereBetween('latitude', [$lat - 1.5, $lat + 1.5])->get()
            ->contains(fn ($e) => Geo::km($lat, $lon, (float) $e->latitude, (float) $e->longitude) <= 150);
    }
}
