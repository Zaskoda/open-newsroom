<?php

namespace App\Watches\Rules;

use App\Models\Event;
use App\Models\Location;
use App\Support\Series;
use App\Watches\Watches;

/**
 * Mesh nodes going quiet together near a place. Nodes drop out for many reasons, so this only counts when the number
 * heard in a day falls far below normal (z ≤ −2.5, where 6+ are normally heard). On its own it is logged quietly;
 * with an internet outage reported for that country in the last 6 hours, it becomes a heads-up (ground truth).
 */
class Mesh
{
    public function check(Watches $w): void
    {
        foreach (Location::watched()->get() as $loc) {
            foreach (['meshtastic', 'meshcore'] as $kind) {
                $m = Series::latest("mesh_active:{$kind}", $loc->id);
                $b = Series::baseline("mesh_active:{$kind}", $loc->id);
                if (! $m || ! $b || $b->n < 24 || $b->mean < 6 || ($z = Series::z("mesh_active:{$kind}", $m->value, $loc->id)) === null || $z > -2.5) {
                    continue;
                }
                $outage = Event::where('kind', 'internet_outage')->where('occurred_at', '>=', now()->subHours(6))->get()
                    ->first(fn ($e) => $loc->country && strtoupper($e->data['code'] ?? '') === strtoupper($loc->country));
                $country = $outage->data['country'] ?? null;
                $w->raise("mesh:{$kind}:{$loc->id}", 'mesh', $outage ? 'heads_up' : 'quiet', sprintf('%s nodes near %s going quiet: %d heard, usually %d',
                    ucfirst($kind), $loc->name, $m->value, round($b->mean)), [
                    'detail' => $outage ? "An internet outage is also reported for {$country}: possibly a local power or network outage." : 'Could be a local outage, or chance.',
                    'why' => 'Mesh radios are a ground-truth signal for power and network', 'confidence' => $outage ? 'measured' : 'unconfirmed',
                    'location_id' => $loc->id, 'latitude' => $loc->latitude, 'longitude' => $loc->longitude, 'grace_minutes' => 120]);
            }
        }
    }
}
