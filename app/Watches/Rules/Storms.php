<?php

namespace App\Watches\Rules;

use App\Models\Event;
use App\Models\Location;
use App\Support\Geo;
use App\Watches\Watches;

/**
 * Tropical storms (NHC) near the owner's places, from the latest position: within 800 km at storm strength (34 kt+):
 * heads-up; within 400 km at hurricane strength (64 kt+): urgent (the hurricane centre is an official source).
 */
class Storms
{
    public function check(Watches $w): void
    {
        $latest = Event::where('kind', 'storm')->where('occurred_at', '>=', now()->subHours(12))->orderByDesc('occurred_at')->get()
            ->unique(fn ($e) => $e->data['storm_id'] ?? $e->title);
        foreach ($latest as $s) {
            $kt = (int) $s->magnitude;
            foreach (Location::watched()->get() as $loc) {
                $km = Geo::km($loc->latitude, $loc->longitude, (float) $s->latitude, (float) $s->longitude);
                if ($kt < 34 || $km > 800) {
                    continue;
                }
                $urgent = $kt >= 64 && $km <= ($loc->layer === 'here' ? 400 : 150);
                $w->raise('storm:'.($s->data['storm_id'] ?? $s->id).":{$loc->id}", 'storm', $urgent ? 'urgent' : 'heads_up',
                    sprintf('%s %d km %s of %s', trim(($s->data['classification'] ?? '').' '.($s->data['name'] ?? '')), round($km),
                        Geo::bearing($loc->latitude, $loc->longitude, (float) $s->latitude, (float) $s->longitude), $loc->name), [
                        'detail' => $s->title.' · moving '.($s->data['movement'] ?? '?'), 'official' => true, 'confidence' => 'official',
                        'location_id' => $loc->id, 'latitude' => $s->latitude, 'longitude' => $s->longitude, 'url' => $s->url,
                        'why' => "{$loc->name} is within {$km} km of its centre", 'data' => ['km' => round($km), 'kt' => $kt], 'grace_minutes' => 240]);
            }
        }
    }
}
