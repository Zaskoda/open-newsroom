<?php

namespace App\Feeds;

use App\Models\Snapshot;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;

/**
 * Most-read English Wikipedia articles yesterday (Wikimedia REST API) — ATTENTION data.
 *
 * For each top article we also fetch its previous week of daily views and compute a SPIKE
 * ratio = yesterday ÷ median of the 7 days before. A big ratio means "suddenly many people are
 * trying to understand X", which is a better signal than raw popularity (some pages are always
 * near the top).
 */
class WikipediaTop extends Fetcher
{
    private const SKIP = '/^(Main_Page|Special:|Wikipedia:|Portal:|File:|Help:|Talk:|Template:|Category:|Search|-|Deaths_in_|\d{4}_in_)/';

    public function fetch(): int
    {
        // yesterday's list appears a few hours after midnight UTC: until then, use the day before
        foreach ([1, 2] as $back) {
            $day = now('UTC')->subDays($back);
            $res = $this->http()->get(sprintf('https://wikimedia.org/api/rest_v1/metrics/pageviews/top/en.wikipedia/all-access/%s', $day->format('Y/m/d')));
            if ($res->ok()) {
                break;
            }
        }
        $res->throw();
        $articles = $res->json('items.0.articles', []);
        $top = collect($articles)->reject(fn ($a) => preg_match(self::SKIP, $a['article']))->take(25)->values();

        // previous week's daily views for each, fetched in parallel
        $from = $day->copy()->subDays(7)->format('Ymd');
        $to = $day->format('Ymd');
        $history = Http::pool(fn (Pool $pool) => $top->map(fn ($a) => $pool->as($a['article'])
            ->withOptions(['force_ip_resolve' => 'v4'])->withUserAgent(config('engine.user_agent'))->timeout(20)
            ->get('https://wikimedia.org/api/rest_v1/metrics/pageviews/per-article/en.wikipedia/all-access/user/'
                .rawurlencode($a['article'])."/daily/{$from}00/{$to}00"))->all());

        $rows = $top->map(function ($a) use ($history) {
            $res = $history[$a['article']] ?? null;
            $views = $res instanceof \Illuminate\Http\Client\Response && $res->ok() ? array_column($res->json('items', []), 'views') : [];
            $before = array_slice($views, 0, -1);
            sort($before);
            $median = $before ? $before[intdiv(count($before), 2)] : 0;

            return [
                'title' => str_replace('_', ' ', $a['article']), 'views' => $a['views'],
                'url' => 'https://en.wikipedia.org/wiki/'.rawurlencode($a['article']),
                'typical' => $median,
                'ratio' => $median > 0 ? round($a['views'] / $median, 1) : null,   // null = new page / no history
            ];
        })->all();

        Snapshot::put($this->key, 'top', ['date' => $day->toDateString(), 'articles' => array_slice($rows, 0, 15),
            'spikes' => collect($rows)->filter(fn ($r) => $r['ratio'] !== null && $r['ratio'] >= 4 && $r['views'] >= 100_000)
                ->sortByDesc('ratio')->values()->all()]);

        return count($rows);
    }
}
