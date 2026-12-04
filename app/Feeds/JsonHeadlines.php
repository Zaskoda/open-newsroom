<?php

namespace App\Feeds;

use App\Models\Headline;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Headlines from a JSON API (Federal Register, GOV.UK, WHO…), mapped by config:
 *   'items' => 'results', 'fields' => ['id' => …, 'title' => …, 'url' => …, 'date' => …, 'summary' => …],
 *   'url_prefix' => prepended to relative URLs. Dotted paths allowed.
 */
class JsonHeadlines extends Fetcher
{
    public function fetch(): int
    {
        $f = $this->config['fields'];
        $new = 0;
        $q = $this->config['query'] ?? [];   // a string when keys repeat (GOV.UK filters)
        $res = is_string($q) ? $this->get($this->config['url'].'?'.$q) : $this->get(null, $q);
        foreach (data_get($res->json(), $this->config['items'], []) as $item) {
            $title = trim(html_entity_decode(strip_tags((string) data_get($item, $f['title']))));
            if ($title === '' || (($re = $this->config['title_match'] ?? null) && ! preg_match($re, $title))) {
                continue;   // title_match: keep only titles matching this regex (search APIs match word prefixes)
            }
            $url = (string) data_get($item, $f['url'], '');
            if ($url !== '' && ! str_starts_with($url, 'http')) {
                $url = ($this->config['url_prefix'] ?? '').$url;
            }
            $date = data_get($item, $f['date']);
            $h = Headline::firstOrCreate(['source_key' => $this->key, 'external_id' => sha1((string) data_get($item, $f['id'] ?? $f['url']))], [
                'title' => Str::limit($title, 250, '…'), 'language' => $this->config['language'] ?? 'en',
                'summary' => isset($f['summary']) ? (Str::limit(trim(html_entity_decode(strip_tags((string) data_get($item, $f['summary'])))), 500, '…') ?: null) : null,
                'url' => $url ?: null,
                'published_at' => (\App\Support\FeedDate::parse($date, \App\Support\FeedDate::zoneOf($this->config)) ?? now())->min(now()),
            ]);
            $new += $h->wasRecentlyCreated ? 1 : 0;
        }

        return $new;
    }
}
