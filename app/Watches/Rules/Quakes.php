<?php

namespace App\Watches\Rules;

use App\Models\Event;
use App\Support\Geo;
use App\Support\Profiles;
use App\Watches\Watches;

/**
 * Quakes meeting exposure, last 6 hours:
 *  shaking   M5+ within a place's quake range (500 km): heads-up; urgent: M6.5+ within 300 km of Here, M7+ within 150 km of a Regular
 *  tsunami   M7+ shallow (<100 km) at sea within 1,500 km of a coastal place: heads-up, pointing at the official
 *            tsunami message (the official watch is the one that can be urgent)
 */
class Quakes
{
    public function check(Watches $w): void
    {
        $quakes = Event::where('kind', 'earthquake')->where('occurred_at', '>=', now()->subHours(6))->where('magnitude', '>=', 5)->get();
        $places = \App\Models\Location::watched()->get();
        foreach ($quakes as $q) {
            $mag = (float) $q->magnitude;
            $depth = (float) ($q->data['depth_km'] ?? 0);
            foreach ($places as $loc) {
                $p = Profiles::for($loc);
                $km = Geo::km($loc->latitude, $loc->longitude, (float) $q->latitude, (float) $q->longitude);
                $dir = Geo::bearing($loc->latitude, $loc->longitude, (float) $q->latitude, (float) $q->longitude);
                $common = ['latitude' => $q->latitude, 'longitude' => $q->longitude, 'url' => $q->url, 'location_id' => $loc->id,
                    'data' => ['event_id' => $q->id, 'km' => round($km), 'mag' => $mag, 'depth_km' => $depth], 'grace_minutes' => max(30, 360 - (int) $q->occurred_at->diffInMinutes(now()))];
                if ($km <= $p['quake_km']) {
                    $urgent = $loc->layer === 'here' ? ($mag >= 6.5 && $km <= 300) : ($mag >= 7 && $km <= 150);
                    $w->raise("quake:{$q->id}:{$loc->id}", 'quake', $urgent ? 'urgent' : 'heads_up',
                        sprintf('M%.1f quake %d km %s of %s', $mag, round($km), $dir, $loc->name), $common + [
                            'detail' => $q->title.($depth ? sprintf(' · %d km deep', $depth) : ''), 'confidence' => 'measured',
                            'why' => $km <= 150 ? "Strong shaking is possible in {$loc->name}" : "It may have been felt in {$loc->name}"]);
                } elseif ($p['coastal'] && $mag >= 7 && $depth < 100 && $km <= 1500) {
                    $w->raise("tsunami-risk:{$q->id}:{$loc->id}", 'quake', 'heads_up',
                        sprintf('M%.1f shallow quake %d km from %s: watch for a tsunami message', $mag, round($km), $loc->name), $common + [
                            'detail' => $q->title, 'confidence' => 'measured',
                            'why' => "{$loc->name} is on the coast; large shallow quakes at sea can cause tsunamis. The official centres decide."]);
                }
            }
        }
    }
}
