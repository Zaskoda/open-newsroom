<?php

namespace App\Watches\Rules;

use App\Models\Location;
use App\Models\Metric;
use App\Support\Series;
use App\Watches\Watches;

/**
 * A sudden spike in worldwide news mentioning one of the owner's places (GDELT): the last hour 4× its normal and at least
 * 12 articles. Something may have happened there before the stories catch up. Here: heads-up; Regulars: logged.
 */
class NewsSpike
{
    public function check(Watches $w): void
    {
        foreach (Location::watched()->get() as $loc) {
            $b = Series::baseline('gdelt', $loc->id);
            if (! $b || $b->n < 96) {
                continue;
            }
            $hour = Metric::where('name', 'gdelt')->where('location_id', $loc->id)->where('observed_at', '>=', now()->subHour())->sum('value');
            $normal = max(1, $b->mean * 4);
            if ($hour >= 12 && $hour >= 4 * $normal) {
                $w->raise("news:{$loc->id}", 'news', $loc->layer === 'here' ? 'heads_up' : 'quiet',
                    sprintf('News about %s spiking: %d articles in the last hour, usually %d', $loc->name, $hour, round($normal)), [
                        'why' => 'Something may have happened there; the stories will follow', 'confidence' => 'reported', 'location_id' => $loc->id,
                        'latitude' => $loc->latitude, 'longitude' => $loc->longitude, 'url' => 'https://api.gdeltproject.org/api/v2/doc/doc?query='.rawurlencode('"'.$loc->name.'"').'&mode=artlist&timespan=2h',
                        'grace_minutes' => 90]);
            }
        }
    }
}
