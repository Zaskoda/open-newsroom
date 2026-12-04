<?php

namespace App\Feeds;

use App\Models\Headline;
use App\Models\Location;
use App\Models\Snapshot;
use App\Support\Profiles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Google News, one search per place (as a pack's own local search is for home): the local news of each place in the
 * layers of config('engine.places.news.layers'), for that place's report, its page and the lookup.
 *
 * ONE source, many searches: the source runs every few minutes and searches only the places that are due (each place
 * every `every_minutes`, at most `per_run` a run), so the requests are spread out instead of 25 at once. Headlines are
 * stored with `location_id` and category `places`: SIGNALS (role aggregator), never in the world-news grouping, the
 * local slide or the daily notes (docs/SOURCES.md, "Per place").
 *
 * The search: the place's name in quotes plus its region ("\"Breckenridge\" Colorado when:7d"); a place's profile may
 * set its own `news_query`. Language and edition by country (Spanish for Mexico and Latin America).
 */
class PlaceNews extends Fetcher
{
    /** country => [hl, gl, ceid language, our language code] (Google News editions). Others: the US edition. */
    private const EDITIONS = [
        'US' => ['en-US', 'US', 'en', 'en'], 'CA' => ['en-CA', 'CA', 'en', 'en'], 'GB' => ['en-GB', 'GB', 'en', 'en'],
        'MX' => ['es-419', 'MX', 'es-419', 'es'], 'CO' => ['es-419', 'CO', 'es-419', 'es'], 'UY' => ['es-419', 'UY', 'es-419', 'es'],
        'CL' => ['es-419', 'CL', 'es-419', 'es'], 'AR' => ['es-419', 'AR', 'es-419', 'es'], 'PE' => ['es-419', 'PE', 'es-419', 'es'],
        'BR' => ['pt-BR', 'BR', 'pt-419', 'pt'], 'PT' => ['pt-PT', 'PT', 'pt-150', 'pt'], 'FR' => ['fr', 'FR', 'fr', 'fr'],
        'DE' => ['de', 'DE', 'de', 'de'], 'CZ' => ['cs', 'CZ', 'cs', 'cs'], 'NO' => ['no', 'NO', 'no', 'no'], 'SE' => ['sv', 'SE', 'sv', 'sv'],
        'ZA' => ['en-ZA', 'ZA', 'en', 'en'], 'MY' => ['en-MY', 'MY', 'en', 'en'], 'JP' => ['ja', 'JP', 'ja', 'ja'],
    ];

    public function fetch(): int
    {
        $c = config('engine.places.news');
        $state = Snapshot::get($this->key, 'state')?->data ?? [];
        $due = self::places()->filter(fn ($l) => ($state[$l->id] ?? 0) <= now()->getTimestamp() - $c['every_minutes'] * 60)
            ->sortBy(fn ($l) => $state[$l->id] ?? 0)->take($c['per_run']);
        $new = 0;
        $errors = [];
        foreach ($due as $loc) {
            $state[$loc->id] = now()->getTimestamp();   // tried: a failing search waits its turn like the others
            try {
                $new += $this->place($loc, $c);
            } catch (Throwable $e) {
                $errors[] = $loc->name.': '.Str::limit($e->getMessage(), 120);
            }
        }
        Snapshot::put($this->key, 'state', $state);
        if ($errors && count($errors) === $due->count()) {
            throw new RuntimeException(implode('; ', $errors));
        }

        return $new;
    }

    /** The places searched: active, in the configured layers. */
    public static function places(): Collection
    {
        return Location::ordered()->whereIn('layer', config('engine.places.news.layers', ['here', 'regular', 'favorite']))->get();
    }

    /** The search URL for a place, and the language its results are in: [url, language]. */
    public static function url(Location $loc, ?int $days = null): array
    {
        $days ??= (int) config('engine.places.news.days', 7);
        [$hl, $gl, $ceid, $lang] = self::EDITIONS[strtoupper((string) $loc->country)] ?? self::EDITIONS['US'];

        return ['https://news.google.com/rss/search?'.http_build_query(['q' => self::query($loc)." when:{$days}d", 'hl' => $hl, 'gl' => $gl, 'ceid' => "{$gl}:{$ceid}"]), $lang];
    }

    /** "\"Stevens Pass\" Washington": the name in quotes (whole), the region plain (narrows it). A profile's news_query wins. */
    public static function query(Location $loc): string
    {
        if ($q = Profiles::for($loc)['news_query'] ?? null) {
            return $q;
        }
        $region = trim(preg_replace('/^(State of|Province of)\s+|\s+(District|County|Department|Municipality|City|Region)$/i', '', (string) $loc->region));

        return '"'.$loc->name.'"'.($region !== '' && mb_strtolower($region) !== mb_strtolower($loc->name) ? ' '.$region : '');
    }

    private function place(Location $loc, array $c): int
    {
        [$url, $lang] = self::url($loc);
        $xml = $this->xml($this->get($url)->body());
        $new = 0;
        foreach (array_slice(iterator_to_array($xml->channel->item ?? [], false), 0, $c['max_items']) as $item) {
            $title = trim(html_entity_decode(strip_tags((string) $item->title)));
            // Google News: "Title - Outlet", and the outlet again in <source>; keep the outlet apart (it is who we name)
            $outlet = trim((string) $item->source);
            if (preg_match('/^(.*\S)\s+-\s+([^-]{2,80})$/u', $title, $m)) {
                [$title, $outlet] = [$m[1], $outlet ?: $m[2]];
            }
            if ($title === '') {
                continue;
            }
            try {
                $published = Carbon::parse((string) $item->pubDate);
            } catch (Throwable) {
                $published = now();
            }
            $h = Headline::firstOrCreate(['source_key' => $this->key, 'external_id' => sha1($loc->id.'|'.((string) $item->guid ?: (string) $item->link))], [
                'title' => Str::limit($title, 250, '…'), 'language' => $lang, 'summary' => $outlet ?: null, 'url' => (string) $item->link ?: null,
                'published_at' => $published->min(now()), 'location_id' => $loc->id,
            ]);
            $new += $h->wasRecentlyCreated ? 1 : 0;
        }

        return $new;
    }
}
