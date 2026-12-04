<?php

namespace App\Watches\Rules;

use App\Models\Location;
use App\Support\Geo;
use App\Support\Series;
use App\Watches\Watches;

/**
 * Earth events near the owner's places: volcanoes with new activity within 400 km; NASA-tracked severe storms within
 * 500 km; wildfires within 60 km; strong thunderstorm energy (CAPE 2,500+) where he is; rivers far above normal.
 */
class Nearby
{
    public function check(Watches $w): void
    {
        foreach (Location::watched()->get() as $loc) {
            $near = fn (float $km, array $kinds, int $hours) => Geo::events($loc->latitude, $loc->longitude, $km, $hours, $kinds);
            $base = ['location_id' => $loc->id, 'confidence' => 'measured', 'grace_minutes' => 240];
            foreach ($near(400, ['volcano'], 24 * 8)->where('severity', '>=', 2) as $e) {
                $w->raise("volcano:{$e->id}:{$loc->id}", 'volcano', 'heads_up', sprintf('%s, %d km %s of %s', $e->title, round($e->km), $e->dir, $loc->name), $base + [
                    'detail' => mb_strimwidth($e->data['summary'] ?? '', 0, 300, '…'), 'why' => 'Ash can reach this far and close airports',
                    'latitude' => $e->latitude, 'longitude' => $e->longitude, 'url' => $e->url, 'grace_minutes' => 60 * 24 * 7]);
            }
            foreach ($near(500, ['eonet'], 72)->filter(fn ($e) => ($e->data['category_id'] ?? '') === 'severeStorms') as $e) {
                $w->raise("eonet:{$e->id}:{$loc->id}", 'storm', 'heads_up', sprintf('%s, %d km %s of %s', $e->title, round($e->km), $e->dir, $loc->name), $base + [
                    'why' => 'Tracked by NASA as a severe storm', 'latitude' => $e->latitude, 'longitude' => $e->longitude, 'url' => $e->url]);
            }
            foreach ($near(60, ['fire'], 72) as $e) {
                $w->raise("fire:{$e->id}:{$loc->id}", 'fire', 'heads_up', sprintf('Wildfire %d km %s of %s: %s', round($e->km), $e->dir, $loc->name, $e->title), $base + [
                    'why' => 'Smoke, closed roads or evacuations are possible', 'latitude' => $e->latitude, 'longitude' => $e->longitude, 'url' => $e->url]);
            }
            $cape = Series::latest('cape', $loc->id);
            if ($loc->layer === 'here' && $cape && $cape->observed_at->gt(now()->subHours(2)) && $cape->value >= 2500) {
                $w->raise("cape:{$loc->id}", 'weather', 'heads_up', sprintf('Strong thunderstorm energy over %s (CAPE %d)', $loc->name, $cape->value), $base + [
                    'detail' => 'If storms form, they can be strong: lightning, downpours, gusts.', 'why' => 'Where you are',
                    'latitude' => $loc->latitude, 'longitude' => $loc->longitude, 'grace_minutes' => 90]);
            }
            $river = Series::latest('river', $loc->id);
            if ($river && $river->value >= 5 && ($z = Series::z('river', $river->value, $loc->id, null)) !== null && $z >= 3) {
                $w->raise("river:{$loc->id}", 'flood', 'heads_up', sprintf('Rivers near %s running far above normal (%.0f m³/s)', $loc->name, $river->value), $base + [
                    'why' => 'Flooding is possible near rivers', 'latitude' => $loc->latitude, 'longitude' => $loc->longitude, 'grace_minutes' => 60 * 12]);
            }
        }
    }
}
