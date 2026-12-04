<?php

namespace App\Feeds;

use App\Models\Snapshot;

/** Mastodon trending hashtags and links on a large instance (public, no key). SOCIAL/ATTENTION data. */
class MastodonTrends extends Fetcher
{
    public function fetch(): int
    {
        $base = rtrim($this->config['url'], '/');
        $tags = collect($this->get("$base/api/v1/trends/tags", ['limit' => 15])->json())->map(fn ($t) => [
            'tag' => $t['name'], 'url' => $t['url'] ?? null,
            'accounts' => (int) collect($t['history'] ?? [])->take(2)->sum(fn ($h) => (int) $h['accounts']),
        ])->values()->all();
        $links = collect($this->get("$base/api/v1/trends/links", ['limit' => 10])->json())->map(fn ($l) => [
            'title' => html_entity_decode($l['title'] ?? ''), 'url' => $l['url'] ?? null, 'source' => $l['provider_name'] ?? null,
            'accounts' => (int) collect($l['history'] ?? [])->take(2)->sum(fn ($h) => (int) $h['accounts']),
        ])->filter(fn ($l) => $l['title'] !== '')->values()->all();
        Snapshot::put($this->key, 'trends', ['instance' => parse_url($base, PHP_URL_HOST), 'tags' => $tags, 'links' => $links]);

        return count($tags) + count($links);
    }
}
