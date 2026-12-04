<?php

namespace App\Feeds;

use App\Models\Headline;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Nostr: the trending notes of the last 24 h, which the social listener fetches every 30 minutes from
 * Primal's public cache (data/bluesky/nostr.json). Stored as items with the author's name in front.
 * SOCIAL posts: opinions and chatter, not reporting.
 */
class NostrTrending extends Fetcher
{
    public function fetch(): int
    {
        $file = config('engine.bluesky.dir').'/nostr.json';
        if (! is_file($file)) {
            throw new RuntimeException('no nostr.json yet: is the social listener running?');
        }
        $d = json_decode(file_get_contents($file), true);
        if (! $d || time() - ($d['updated'] ?? 0) > 7200) {
            throw new RuntimeException('nostr.json is more than 2 hours old');
        }
        $new = 0;
        foreach ($d['notes'] ?? [] as $n) {
            $text = trim(preg_replace('/\s+/', ' ', preg_replace('#https?://\S+#', '', $n['text'])));
            if (mb_strlen($text) < 40) {
                continue;   // pictures, links and one-word posts say nothing in text
            }
            $h = Headline::firstOrCreate(['source_key' => $this->key, 'external_id' => sha1($n['id'])], [
                'title' => Str::limit($n['author'].': '.$text, 240, '…'), 'summary' => Str::limit($text, 500, '…'), 'language' => 'en',
                'url' => $n['url'], 'published_at' => $n['at'] ? Carbon::createFromTimestamp($n['at'])->min(now()) : now(),
            ]);
            $new += $h->wasRecentlyCreated ? 1 : 0;
        }

        return $new;
    }
}
