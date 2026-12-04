<?php

namespace App\Feeds;

use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/**
 * Google Trends "trending now" RSS for each configured country (US, Mexico): rising searches
 * with approximate volume and the news stories Google links to them. ATTENTION data, not news.
 * Sports matchups are filtered out by pattern (they dominate the feed).
 */
class SearchTrends extends Fetcher
{
    private const SPORTS = '/\b(vs\.?|v\.?|fc|cf|nfl|nba|mlb|nhl|ufc|f1|liga|premier league|champions league|copa|score|playoffs?|draft|game \d|basketball|football|futbol|fútbol|soccer)\b/iu';
    private const MATCHUP = '/^[\p{L}.\' ]+\s[-–]\s[\p{L}.\' ]+$/u';   // "internacional - vitória" (checked on the query alone)

    public function fetch(): int
    {
        $total = 0;
        $all = [];
        foreach ($this->config['countries'] as $k => $geo) {
            if ($k) {
                usleep(400_000);   // politely, one country at a time
            }
            try {
                $xml = $this->xml($this->get('https://trends.google.com/trending/rss', ['geo' => $geo])->body());
            } catch (\Throwable) {
                $all[$geo] = Snapshot::get($this->key, $geo)?->data ?? [];   // this hour's miss: keep the last list
                continue;
            }
            $ns = $xml->getDocNamespaces(true);
            $items = [];
            foreach ($xml->channel->item as $it) {
                $ht = $it->children($ns['ht'] ?? 'https://trends.google.com/trending/rss');
                $title = trim((string) $it->title);
                $news = [];
                foreach ($ht->news_item as $n) {
                    $news[] = ['title' => html_entity_decode((string) $n->news_item_title), 'url' => (string) $n->news_item_url,
                        'source' => (string) $n->news_item_source];
                }
                $items[] = ['query' => $title, 'traffic' => $this->traffic((string) $ht->approx_traffic),
                    'started' => Carbon::parse((string) $it->pubDate)->toIso8601String(),
                    'sports' => preg_match(self::SPORTS, $title.' '.($news[0]['title'] ?? '')) || preg_match(self::MATCHUP, $title)
                        || \App\Support\Sports::is($title, $news[0]['title'] ?? ''),
                    'news' => array_slice($news, 0, 2)];
            }
            usort($items, fn ($a, $b) => $b['traffic'] <=> $a['traffic']);
            Snapshot::put($this->key, $geo, $items);
            $all[$geo] = $items;
            $total += count($items);
        }
        Snapshot::put($this->key, 'global', self::combine($all));

        return $total;
    }

    /**
     * What rises in several countries at once. Terms are one when they read the same (case and accents aside) or Google
     * links them to the same news story. Worldwide: three or more countries; shared: two.
     */
    public static function combine(array $byGeo): array
    {
        // accents aside ("méxico" = "mexico"); scripts without a Latin form (Japanese, Korean, Hindi) keep their own letters,
        // or every one of them would read as the same empty word
        $norm = function (string $q) {
            $lower = trim(preg_replace('/\s+/u', ' ', mb_strtolower($q)));
            $ascii = trim(preg_replace('/\s+/u', ' ', mb_strtolower(\Illuminate\Support\Str::ascii($q))));

            return mb_strlen(preg_replace('/[^a-z0-9]/', '', $ascii)) >= max(2, (int) (mb_strlen(preg_replace('/\s/u', '', $lower)) * 0.6)) ? $ascii : $lower;
        };
        $groups = [];      // key => [rows by geo]
        $byUrl = [];       // news url => key
        foreach ($byGeo as $geo => $rows) {
            foreach ($rows as $r) {
                $key = $norm($r['query']);
                foreach ($r['news'] ?? [] as $n) {
                    if (! empty($n['url']) && isset($byUrl[$n['url']])) {
                        $key = $byUrl[$n['url']];
                        break;
                    }
                }
                $groups[$key][$geo] ??= $r;
                foreach ($r['news'] ?? [] as $n) {
                    if (! empty($n['url'])) {
                        $byUrl[$n['url']] ??= $key;
                    }
                }
            }
        }
        $english = ['US', 'GB', 'CA', 'AU', 'IN', 'NG', 'ZA'];
        $out = [];
        foreach ($groups as $rows) {
            if (count($rows) < 2) {
                continue;
            }
            $geos = array_keys($rows);
            $first = collect($rows)->sortByDesc('traffic')->first();
            $en = collect($english)->first(fn ($g) => isset($rows[$g]));   // an English story to go with it, if there is one
            $out[] = ['query' => $en ? $rows[$en]['query'] : $first['query'], 'countries' => $geos, 'traffic' => collect($rows)->sum('traffic'),
                'started' => collect($rows)->min('started'), 'sports' => collect($rows)->contains(fn ($r) => $r['sports']),
                'news' => $en ? $rows[$en]['news'] : $first['news']];
        }
        usort($out, fn ($a, $b) => [count($b['countries']), $b['traffic']] <=> [count($a['countries']), $a['traffic']]);

        return ['updated' => now()->toIso8601String(), 'countries' => array_keys($byGeo),
            'worldwide' => array_values(array_filter($out, fn ($r) => count($r['countries']) >= 3)),
            'shared' => array_values(array_filter($out, fn ($r) => count($r['countries']) === 2))];
    }

    /** "200K+" → 200000 */
    private function traffic(string $t): int
    {
        $n = (float) preg_replace('/[^\d.]/', '', $t);

        return (int) round($n * (stripos($t, 'M') !== false ? 1e6 : (stripos($t, 'K') !== false ? 1e3 : 1)));
    }
}
