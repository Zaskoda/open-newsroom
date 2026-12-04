<?php

namespace App\Feeds;

use App\Models\Metric;
use Illuminate\Support\Carbon;

/**
 * NOAA Space Weather Prediction Center planetary K-index (3-hourly, 0–9).
 * Kp >= 5 is a geomagnetic storm (G1+): HF radio gets worse, auroras get better.
 */
class SwpcKp extends Fetcher
{
    public function fetch(): int
    {
        $rows = $this->get()->json();
        $new = 0;
        foreach ($rows as $i => $r) {
            // Format has changed over the years: list-of-objects now, list-of-lists (with a header row) before.
            if (isset($r['time_tag'])) {
                [$time, $kp] = [$r['time_tag'], $r['Kp'] ?? $r['kp_index'] ?? null];
            } elseif ($i > 0 && is_array($r)) {
                [$time, $kp] = [$r[0], $r[1]];
            } else {
                continue;
            }
            if ($kp === null) {
                continue;
            }
            $at = Carbon::parse($time, 'UTC');
            $exists = Metric::where(['source_key' => $this->key, 'name' => 'kp_index', 'observed_at' => $at])->exists();
            Metric::record($this->key, 'kp_index', (float) $kp, $at);
            $new += $exists ? 0 : 1;
        }

        return $new;
    }
}
