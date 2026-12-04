<?php

namespace App\Feeds;

use App\Models\Headline;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/** Generic headline fetcher for RSS 2.0, RSS 1.0 (RDF: Slashdot, Blue's News) and Atom. One instance per feed in config. */
class Rss extends Fetcher
{
    public function fetch(): int
    {
        $xml = $this->xml($this->get()->body());
        $items = $this->items($xml);
        if ($max = $this->config['max_items'] ?? null) {   // very busy feeds (arXiv): only the newest few
            $items = array_slice(iterator_to_array($items, false), 0, $max);
        }
        $new = 0;
        foreach ($items as $item) {
            $link = (string) ($item->link['href'] ?? $item->link);
            $id = (string) ($item->guid ?? $item->id) ?: $link;
            $title = trim(html_entity_decode(strip_tags((string) $item->title)));
            if (($p = $this->config['prefix'] ?? null) && ! str_starts_with(mb_strtolower($title), mb_strtolower(trim($p)))) {
                $title = $p.$title;   // e.g. GitHub release titles "v1.2.3" -> "Ollama v1.2.3"
            }
            $outlet = null;
            if ($this->config['strip_source_suffix'] ?? false) {
                // Google News titles end in " - Outlet name": keep the outlet separately
                if (preg_match('/^(.*\S)\s+-\s+([^-]{2,60})$/u', $title, $m)) {
                    [$title, $outlet] = [$m[1], $m[2]];
                }
            }
            if ($title === '') {
                continue;
            }
            try {
                $dcDate = (string) $item->children('http://purl.org/dc/elements/1.1/')->date;   // RSS 1.0 keeps dates in Dublin Core
                // a bare local time is read in the source's own zone (Support\FeedDate; `timezone` in its config)
                $published = \App\Support\FeedDate::parse((string) ($item->pubDate ?? $item->published ?? $item->updated) ?: $dcDate, \App\Support\FeedDate::zoneOf($this->config)) ?? now();
            } catch (Throwable) {
                $published = now();
            }
            $headline = Headline::firstOrCreate(
                ['source_key' => $this->key, 'external_id' => sha1($id)],
                ['title' => Str::limit($title, 250, '…'),
                    'language' => $this->config['language'] ?? 'en',
                    'summary' => $outlet ?? (Str::limit(trim(html_entity_decode(strip_tags((string) ($item->description ?? $item->summary)))), 500, '…') ?: null),
                    'url' => $link ?: null,
                    'published_at' => $published->min(now())],   // some feeds put items slightly in the future
            );
            $new += $headline->wasRecentlyCreated ? 1 : 0;
            // an outlet that sends the whole article in its feed: keep the text (Models\Article), never an aggregator's
            if ($headline->wasRecentlyCreated && \App\Support\Sources::full($this->key)) {
                $full = (string) ($item->children('http://purl.org/rss/1.0/modules/content/')->encoded ?: $item->content);
                if ($full !== '') {
                    \App\Models\Article::keep($headline, trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('~<(script|style|figure)\b.*?</\1>~is', ' ', $full))))), 'feed');
                }
            }
            if (! $headline->image_url && ($img = \App\Support\Images::fromFeedItem($item))) {
                $headline->update(['image_url' => mb_substr($img[0], 0, 1000), 'image_w' => $img[1], 'image_h' => $img[2],
                    'image_alt' => $img[3] ? mb_substr($img[3], 0, 500) : null]);
            }
        }

        return $new;
    }

    /** The list of entries, whatever the format. */
    private function items(\SimpleXMLElement $xml): iterable
    {
        if (count($xml->channel->item ?? [])) {
            return $xml->channel->item;                                           // RSS 2.0
        }
        $rss1 = $xml->children('http://purl.org/rss/1.0/');
        if (count($rss1->item)) {
            return $rss1->item;                                                   // RSS 1.0 / RDF: items sit beside <channel>
        }

        return $xml->entry ?? [];                                                 // Atom
    }
}
