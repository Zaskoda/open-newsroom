<?php

namespace App\Feeds;

use App\Models\Metric;
use App\Models\Snapshot;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Market quotes from Yahoo Finance's (unofficial, keyless) chart endpoint.
 * One request per symbol: 1 month of daily closes → price, day change, sparkline.
 * No published rate limit, so we stay gentle: hourly, with a pause between symbols.
 */
class YahooMarkets extends Fetcher
{
    public function fetch(): int
    {
        $quotes = [];
        $failed = [];
        foreach ($this->config['symbols'] as $symbol => [$label, $group]) {
            try {
                $r = $this->http()->withUserAgent('Mozilla/5.0 (compatible; '.preg_replace('/\s+/', '', (string) config('newsroom.name')).'/0.1)')
                    ->get('https://query1.finance.yahoo.com/v8/finance/chart/'.rawurlencode($symbol),
                        ['range' => '1mo', 'interval' => '1d'])->throw()->json('chart.result.0');
                $m = $r['meta'];
                // pair each daily close with its date (skipping empty bars), in the exchange's own time zone
                $tz = $m['exchangeTimezoneName'] ?? 'UTC';
                $bars = [];
                foreach ($r['timestamp'] ?? [] as $i => $t) {
                    $c = $r['indicators']['quote'][0]['close'][$i] ?? null;
                    if ($c !== null) {
                        $bars[] = [Carbon::createFromTimestamp($t, $tz)->toDateString(), (float) $c];
                    }
                }
                $closes = array_column($bars, 1);
                $price = (float) $m['regularMarketPrice'];
                // previous close = last trading day before the day of the latest price
                $today = Carbon::createFromTimestamp($m['regularMarketTime'], $tz)->toDateString();
                $before = array_values(array_filter($bars, fn ($b) => $b[0] < $today));
                $prev = $before ? end($before)[1] : null;
                $quotes[] = [
                    'symbol' => $symbol, 'name' => $label, 'group' => $group, 'currency' => $m['currency'] ?? null,
                    'price' => $price, 'prev_close' => $prev,
                    'change_pct' => $prev ? round(($price / $prev - 1) * 100, 2) : null,
                    'month_pct' => $closes ? round(($price / $closes[0] - 1) * 100, 2) : null,
                    'spark' => array_map(fn ($v) => round($v, 4), $closes),
                    'at' => $m['regularMarketTime'], 'exchange_tz' => $m['exchangeTimezoneName'] ?? null,
                ];
                Metric::record($this->key, 'price:'.$symbol, $price, Carbon::createFromTimestamp($m['regularMarketTime'])->startOfMinute());
            } catch (Throwable $e) {
                $failed[] = $symbol;
            }
            usleep(700_000);
        }
        if (! $quotes) {
            throw new \RuntimeException('no quotes fetched (failed: '.implode(', ', $failed).')');
        }
        Snapshot::put($this->key, 'quotes', $quotes);

        return count($quotes);
    }
}
