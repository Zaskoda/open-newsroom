<?php

namespace App\Feeds;

use App\Models\Metric;
use App\Models\Snapshot;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Prediction markets: what people with money (Polymarket) or play money (Manifold) expect
 * to happen. ATTENTION data, not news: odds are beliefs, not facts.
 *
 * Polymarket events often hold many dated sub-markets ("…through July 18?"), some already
 * settled; we keep only open, still-uncertain markets (2–98 %) and pick the most-traded
 * one per event. Odds are stored hourly as metrics so swings can be measured.
 */
class PredictionMarkets extends Fetcher
{
    public function fetch(): int
    {
        $rows = array_merge($this->polymarket(), $this->manifold());
        foreach ($rows as $r) {
            Metric::record($this->key, "odds:{$r['provider']}:{$r['id']}", $r['prob'], now()->startOfHour());
        }
        usort($rows, fn ($a, $b) => $b['vol24_usd'] <=> $a['vol24_usd']);
        Snapshot::put($this->key, 'markets', $rows);

        return count($rows);
    }

    private function polymarket(): array
    {
        $events = [];
        foreach ($this->config['polymarket_tags'] as $tag) {
            try {
                foreach ($this->get('https://gamma-api.polymarket.com/events', ['tag_slug' => $tag, 'active' => 'true',
                    'closed' => 'false', 'order' => 'volume24hr', 'ascending' => 'false', 'limit' => 25])->json() as $e) {
                    $events[$e['id']] ??= $e + ['_tag' => $tag];
                }
            } catch (Throwable) {
            }
        }
        $out = [];
        foreach ($events as $e) {
            $best = null;
            foreach ($e['markets'] ?? [] as $m) {
                $p = json_decode($m['outcomePrices'] ?? '[]', true)[0] ?? null;
                $open = ! ($m['closed'] ?? false) && ($m['active'] ?? true)
                    && (! isset($m['endDate']) || Carbon::parse($m['endDate'])->isFuture());
                if (! $open || $p === null || $p < 0.02 || $p > 0.98) {
                    continue;
                }
                if (! $best || ($m['volume24hr'] ?? 0) > ($best['volume24hr'] ?? 0)) {
                    $best = $m + ['_p' => (float) $p];
                }
            }
            if (! $best || ($e['volume24hr'] ?? 0) < $this->config['min_volume_usd'] || $this->novelty($e['title'].' '.$best['question'])) {
                continue;
            }
            $out[] = [
                'provider' => 'polymarket', 'id' => (string) $best['id'], 'event' => $e['title'],
                'question' => $best['question'], 'option' => $best['groupItemTitle'] ?? null,
                'prob' => round($best['_p'] * 100, 1),
                'change_24h' => isset($best['oneDayPriceChange']) ? round($best['oneDayPriceChange'] * 100, 1) : null,
                'vol24_usd' => (int) ($e['volume24hr'] ?? 0), 'tag' => $e['_tag'],
                'ends' => $best['endDate'] ?? null, 'url' => 'https://polymarket.com/event/'.$e['slug'],
            ];
        }

        return $out;
    }

    private function manifold(): array
    {
        $out = [];
        foreach ($this->config['manifold_topics'] as $topic) {
            try {
                foreach ($this->get('https://api.manifold.markets/v0/search-markets', ['term' => '', 'topicSlug' => $topic,
                    'sort' => '24-hour-vol', 'filter' => 'open', 'contractType' => 'BINARY', 'limit' => 8])->json() as $m) {
                    $p = $m['probability'] ?? null;
                    if ($p === null || $p < 0.02 || $p > 0.98 || isset($out[$m['id']]) || $this->novelty($m['question'])) {
                        continue;
                    }
                    $out[$m['id']] = ['provider' => 'manifold', 'id' => $m['id'], 'event' => $m['question'], 'question' => $m['question'],
                        'option' => null, 'prob' => round($p * 100, 1), 'change_24h' => null,
                        'vol24_usd' => 0, 'vol24_mana' => (int) ($m['volume24Hours'] ?? 0), 'tag' => $topic,
                        'ends' => isset($m['closeTime']) ? Carbon::createFromTimestampMs($m['closeTime'])->toIso8601String() : null,
                        'url' => $m['url'] ?? null];
                }
            } catch (Throwable) {
            }
        }

        return array_values($out);
    }

    /** Bets about tweet counts, what someone will say, weather readings etc.: not world events. */
    private function novelty(string $q): bool
    {
        return (bool) preg_match('/\b(tweets?|posts? \d|mention|say ".*"|says? .* during|temperature|weather in|# of|how many times|youtube|tiktok|spotify|box office|mrbeast'
            .'|(speak|talk|call|meet)s? (to|with)|miss (universe|world)|oscars?|grammys?|emmys?|eurovision|super bowl|mvp|album|song|time person of the year)\b/i', $q);
    }
}
