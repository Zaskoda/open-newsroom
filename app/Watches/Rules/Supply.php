<?php

namespace App\Watches\Rules;

use App\Models\Location;
use App\Models\Metric;
use App\Models\Point;
use App\Watches\Watches;

/**
 * Supply chain, read from the data before the news:
 *  chokepoints  the last 7 days' ship transits 30%+ below the 4 weeks before (with 10+ ships a day normally).
 *               A heads-up for the routes that move oil and goods to the Americas; logged for the rest.
 *  fuel         the local pump price (median, regular) up or down 5%+ in 30 days where the owner is.
 */
class Supply
{
    private const MAJOR = ['Hormuz', 'Suez', 'Bab el-Mandeb', 'Panama', 'Malacca', 'Yucatan', 'Florida', 'Gibraltar'];

    public function check(Watches $w): void
    {
        foreach (Point::where('kind', 'chokepoint')->get() as $p) {
            $v = Metric::where('name', "transits:{$p->external_id}")->where('observed_at', '>=', now()->subDays(40))->orderBy('observed_at')->pluck('value', 'observed_at');
            if ($v->count() < 20) {
                continue;
            }
            $recent = $v->slice(-7)->avg();
            $before = $v->slice(-35, 28)->avg();
            if ($before < 10 || $recent > $before * 0.7) {
                continue;
            }
            $drop = round(100 * (1 - $recent / $before));
            $major = collect(self::MAJOR)->contains(fn ($m) => stripos($p->name, $m) !== false);
            $w->raise("supply:{$p->external_id}", 'supply', $major ? 'heads_up' : 'quiet', sprintf('Ship traffic through %s down %d%%', $p->name, $drop), [
                'detail' => sprintf('%.0f ships a day this week, against %.0f over the four weeks before.', $recent, $before),
                'why' => $major ? 'Oil, fuel and goods prices tend to follow within weeks' : 'A shipping route', 'confidence' => 'measured',
                'latitude' => $p->latitude, 'longitude' => $p->longitude, 'url' => 'https://portwatch.imf.org/', 'data' => ['drop' => $drop], 'grace_minutes' => 60 * 30]);
        }
        $here = Location::where('is_home', true)->first();
        if ($here) {
            $now = Metric::where('name', 'fuel:regular')->where('location_id', $here->id)->latest('observed_at')->first();
            $then = Metric::where('name', 'fuel:regular')->where('location_id', $here->id)->where('observed_at', '<=', now()->subDays(28))->latest('observed_at')->first();
            if ($now && $then && abs($now->value / $then->value - 1) >= 0.05) {
                $pct = round(100 * ($now->value / $then->value - 1));
                $w->raise("supply:fuel:{$here->id}", 'supply', 'heads_up', sprintf('Gas near %s %s %d%% in a month: $%.2f a litre', $here->name, $pct > 0 ? 'up' : 'down', abs($pct), $now->value), [
                    'why' => 'Your pump price (median of nearby stations)', 'confidence' => 'measured', 'location_id' => $here->id, 'grace_minutes' => 60 * 30]);
            }
        }
    }
}
