<?php

namespace App\Feeds;

use App\Models\Snapshot;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;

/** Hacker News front page (official Firebase API): top 10 stories. */
class HackerNews extends Fetcher
{
    public function fetch(): int
    {
        $ids = array_slice($this->get()->json(), 0, 10);
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn ($id) => $pool->as((string) $id)->withOptions(['force_ip_resolve' => 'v4'])->timeout(15)
                ->get("https://hacker-news.firebaseio.com/v0/item/{$id}.json"), $ids));
        $stories = [];
        foreach ($ids as $id) {
            $s = $responses[(string) $id]?->json();
            if ($s && isset($s['title'])) {
                $stories[] = ['id' => $id, 'title' => $s['title'], 'url' => $s['url'] ?? "https://news.ycombinator.com/item?id={$id}",
                    'score' => $s['score'] ?? 0, 'comments' => $s['descendants'] ?? 0, 'at' => $s['time'] ?? null,
                    'discuss' => "https://news.ycombinator.com/item?id={$id}"];
            }
        }
        Snapshot::put($this->key, 'top', $stories);
        foreach ($stories as $s) {   // also as items, so tech news has Hacker News in it
            \App\Models\Headline::firstOrCreate(['source_key' => $this->key, 'external_id' => sha1((string) $s['id'])],
                ['title' => $s['title'], 'url' => $s['url'], 'language' => 'en', 'summary' => "{$s['score']} points, {$s['comments']} comments",
                    'published_at' => $s['at'] ? \Illuminate\Support\Carbon::createFromTimestamp($s['at'])->min(now()) : now()]);
        }

        return count($stories);
    }
}
