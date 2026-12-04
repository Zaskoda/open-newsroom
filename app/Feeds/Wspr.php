<?php

namespace App\Feeds;

use App\Models\Snapshot;
use App\Support\Series;

/**
 * WSPR (wspr.live): what ham radio beacons actually heard in the last hour, per band, to or from grid field EL
 * (the home grid and its neighbours). Against each band's normal for that hour, this says which bands are
 * really open from here right now: reality next to the forecast (HamQSL).
 */
class Wspr extends Fetcher
{
    public const BANDS = [3 => '80 m', 5 => '60 m', 7 => '40 m', 10 => '30 m', 14 => '20 m', 18 => '17 m', 21 => '15 m', 24 => '12 m', 28 => '10 m'];

    public function fetch(): int
    {
        $sql = "SELECT band, count() AS n, uniqExact(rx_sign) AS rx, max(distance) AS far FROM wspr.rx WHERE time > now() - INTERVAL 1 HOUR "
            ."AND (substring(tx_loc, 1, 2) = 'EL' OR substring(rx_loc, 1, 2) = 'EL') GROUP BY band ORDER BY band FORMAT JSON";
        $rows = collect($this->get('https://db1.wspr.live/', ['query' => $sql])->json('data', []))->keyBy('band');
        $out = [];
        foreach (self::BANDS as $b => $label) {
            $n = (int) ($rows[$b]['n'] ?? 0);
            Series::record($this->key, "wspr:{$b}", $n);
            $out[] = ['band' => $label, 'spots' => $n, 'stations' => (int) ($rows[$b]['rx'] ?? 0), 'far_km' => (int) ($rows[$b]['far'] ?? 0),
                'z' => ($z = Series::z("wspr:{$b}", $n)) === null ? null : round($z, 1)];
        }
        Snapshot::put($this->key, 'bands', $out);

        return $rows->count();
    }
}
