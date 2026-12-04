<?php

namespace App\Feeds;

use App\Models\Point;
use App\Support\Series;
use Illuminate\Support\Carbon;

/**
 * IMF PortWatch: ships through the world's chokepoints each day (Hormuz, Suez, Bab el-Mandeb, Panama, Malacca…),
 * from satellite ship tracking. Daily transits are a series per chokepoint, so a closure or a detour shows as a
 * drop against normal days before prices move. Each chokepoint is a map point.
 */
class PortWatch extends Fetcher
{
    /** Positions (the dataset has none): name fragment => [lat, lon]. */
    private const WHERE = ['Suez' => [30.6, 32.35], 'Panama' => [9.1, -79.7], 'Bosporus' => [41.1, 29.05], 'Bab el-Mandeb' => [12.6, 43.3],
        'Malacca' => [2.5, 101.5], 'Hormuz' => [26.6, 56.4], 'Good Hope' => [-34.4, 18.5], 'Gibraltar' => [35.95, -5.6], 'Dover' => [51.0, 1.4],
        'Oresund' => [55.9, 12.7], 'Taiwan' => [24.5, 119.5], 'Korea' => [34.5, 129.0], 'Tsugaru' => [41.5, 140.5], 'Luzon' => [20.5, 121.0],
        'Lombok' => [-8.7, 115.7], 'Ombai' => [-8.5, 125.0], 'Sunda' => [-6.0, 105.8], 'Makassar' => [-2.0, 118.0], 'Torres' => [-10.5, 142.2],
        'Bass' => [-39.5, 146.0], 'Mona' => [18.2, -67.9], 'Windward' => [20.0, -73.8], 'Yucatan' => [21.8, -85.9], 'Florida' => [24.3, -81.0],
        'Kerch' => [45.3, 36.5], 'Magellan' => [-53.5, -70.5], 'Balabac' => [7.6, 117.0], 'Mindoro' => [12.5, 120.5]];

    public function fetch(): int
    {
        $rows = $this->get(null, ['where' => "date >= DATE '".now()->subDays(45)->toDateString()."'", 'outFields' => 'date,portid,portname,n_total,n_tanker,n_container',
            'orderByFields' => 'date ASC', 'resultRecordCount' => 2000, 'f' => 'json'])->json('features', []);
        $last = [];
        foreach ($rows as $r) {
            $a = $r['attributes'];
            $at = Carbon::parse($a['date'], 'UTC');
            Series::record($this->key, "transits:{$a['portid']}", (float) $a['n_total'], null, $at);
            Series::record($this->key, "tankers:{$a['portid']}", (float) $a['n_tanker'], null, $at);
            $last[$a['portid']] = $a;
        }
        foreach ($last as $id => $a) {
            $pos = collect(self::WHERE)->first(fn ($p, $k) => stripos($a['portname'], $k) !== false);
            if (! $pos) {
                continue;
            }
            Point::updateOrCreate(['source_key' => $this->key, 'external_id' => $id], ['kind' => 'chokepoint', 'name' => $a['portname'],
                'latitude' => $pos[0], 'longitude' => $pos[1], 'seen_at' => Carbon::parse($a['date'], 'UTC'),
                'data' => ['summary' => "{$a['n_total']} ships on {$a['date']} ({$a['n_tanker']} tankers)", 'url' => 'https://portwatch.imf.org/']]);
        }

        return count($rows);
    }
}
