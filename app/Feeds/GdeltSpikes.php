<?php

namespace App\Feeds;

use App\Models\Location;
use App\Support\Series;
use Illuminate\Support\Carbon;

/**
 * GDELT: how many news articles worldwide mention each of the owner's places, per 15 minutes. Never read (the volume is
 * enormous): only counted, so a sudden spike against normal is an early sign that something happened there.
 * One request per place, 6 seconds apart (GDELT asks for one per 5 seconds).
 */
class GdeltSpikes extends Fetcher
{
    public function fetch(): int
    {
        $n = 0;
        // Here and the Mexican places only, and quickly: GDELT refuses bursts, and feeds poll one after another
        $locs = Location::watched()->get()->filter(fn ($l) => $l->layer === 'here' || $l->country === 'MX')->values();
        foreach ($locs as $i => $loc) {
            if ($i > 0) {
                sleep(6);
            }
            $q = '"'.$loc->name.'"'.($loc->region && $loc->region !== $loc->name ? ' "'.$loc->region.'"' : '');
            try {
                $res = \Illuminate\Support\Facades\Http::withUserAgent(config('engine.user_agent'))->timeout(12)->connectTimeout(6)
                    ->get($this->config['url'], ['query' => $q, 'mode' => 'timelinevolraw', 'timespan' => '1d', 'format' => 'json']);
            } catch (\Throwable) {
                break;   // unreachable: next hour
            }
            if (! $res->ok() || ! is_array($res->json())) {
                break;   // refused or rate-limited: try again next hour, never hammer
            }
            $data = $res->json('timeline.0.data', []);
            foreach (array_slice($data, -8) as $p) {   // the last two hours, per 15 minutes
                Series::record($this->key, 'gdelt', (float) $p['value'], $loc->id, Carbon::createFromFormat('Ymd\THis\Z', $p['date'], 'UTC'));
                $n++;
            }
        }

        return $n;
    }
}
