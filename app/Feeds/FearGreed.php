<?php

namespace App\Feeds;

use App\Models\Metric;
use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/** Crypto Fear & Greed index (alternative.me), 0 = extreme fear … 100 = extreme greed. Updates daily. */
class FearGreed extends Fetcher
{
    public function fetch(): int
    {
        $rows = $this->get(null, ['limit' => 30])->json('data', []);
        foreach ($rows as $r) {
            Metric::record($this->key, 'fear_greed', (float) $r['value'], Carbon::createFromTimestamp((int) $r['timestamp']));
        }
        $now = $rows[0] ?? null;
        Snapshot::put($this->key, 'current', [
            'value' => (int) ($now['value'] ?? 0), 'label' => $now['value_classification'] ?? null,
            'yesterday' => isset($rows[1]) ? (int) $rows[1]['value'] : null,
            'week_ago' => isset($rows[7]) ? (int) $rows[7]['value'] : null,
            'history' => array_reverse(array_map(fn ($r) => (int) $r['value'], $rows)),
        ]);

        return 1;
    }
}
