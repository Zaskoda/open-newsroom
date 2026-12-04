<?php

namespace App\Feeds;

use App\Models\Metric;
use App\Models\Snapshot;

/** Bitcoin network status from mempool.space: recommended fees (sat/vB), block height, mempool size. */
class Mempool extends Fetcher
{
    public function fetch(): int
    {
        $base = rtrim($this->config['url'], '/');
        $fees = $this->get($base.'/v1/fees/recommended')->json();
        $height = (int) $this->get($base.'/blocks/tip/height')->body();
        $pool = $this->get($base.'/mempool')->json();
        Metric::record($this->key, 'btc_fee_fast', (float) $fees['fastestFee'], now()->startOfMinute());
        Snapshot::put($this->key, 'current', [
            'fees' => $fees, 'height' => $height,
            'mempool_tx' => $pool['count'] ?? null, 'mempool_vsize_mb' => isset($pool['vsize']) ? round($pool['vsize'] / 1e6, 1) : null,
        ]);

        return 1;
    }
}
