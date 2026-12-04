<?php

namespace App\Feeds;

use App\Models\Snapshot;
use App\Support\Topics;
use RuntimeException;

/**
 * Bluesky: reads the summary the listener container writes each minute (data/bluesky/trends.json):
 * hashtags and links by distinct authors per hour vs their usual hour, and posts mentioning the
 * reader's topics. Also hands the listener the current topics. SOCIAL/ATTENTION data, not facts.
 */
class BlueskyTrends extends Fetcher
{
    public function fetch(): int
    {
        $dir = config('engine.bluesky.dir');
        @file_put_contents($dir.'/topics.json', json_encode(array_values(Topics::all()), JSON_UNESCAPED_UNICODE));
        $file = $dir.'/trends.json';
        if (! is_file($file)) {
            throw new RuntimeException('no trends.json yet: is the bluesky listener running?');
        }
        $d = json_decode(file_get_contents($file), true);
        if (! $d || time() - ($d['updated'] ?? 0) > 900) {
            throw new RuntimeException('bluesky listener has not written for over 15 minutes');
        }
        // adult content and art/self-promo tags are not news: drop them before anything else sees them
        $adult = '/(nsfw|porn|hentai|onlyfans|r18|lewd|dlsite|xxx|sex|nude|naked|fansly|furry|yiff|pussy|boob|tits|\\bass\\b|butt|bdsm|kink|fetish|feet|lingerie|thigh|horny|milf|babe|hotgirl|twink|bulge|cock|dick|cum\\b|lewd|ecchi|ahegao|'
            .'aiart|commission|vtuber|art\\b|artist|bnw|photography|birdoftheday|caturday|nowplaying|fyp|gaming|tuesday|monday|wednesday|thursday|friday|saturday|sunday|selfie|ootd)/i';
        foreach (['hashtags', 'hashtags_rising'] as $k) {
            $d[$k] = array_values(array_filter($d[$k] ?? [], fn ($t) => ! preg_match($adult, $t['key'])));
        }
        $games = '/(game|quiz|wordle|connections|maptap|share\.kz|daily (puzzle|challenge)|guess|horoscope|personality test|age guess|年齢)/iu';
        foreach (['links', 'links_rising'] as $k) {
            $d[$k] = array_values(array_filter($d[$k] ?? [], fn ($l) => ! preg_match($adult, ($l['domain'] ?? '').' '.($l['title'] ?? ''))
                && ! preg_match($games, ($l['domain'] ?? '').' '.($l['title'] ?? ''))));
        }
        // topic posts: take turns between topics, so a chatty topic ("AI") doesn't bury the others
        $byTopic = collect($d['topic_posts'] ?? [])->groupBy(fn ($p) => $p['topics'][0] ?? '?')->map->values();
        $mixed = [];
        for ($i = 0; count($mixed) < 60 && $byTopic->contains(fn ($g) => isset($g[$i])); $i++) {
            foreach ($byTopic as $g) {
                if (isset($g[$i])) {
                    $mixed[] = $g[$i];
                }
            }
        }
        $d['topic_posts'] = $mixed;
        Snapshot::put($this->key, 'trends', $d);

        return count($d['links'] ?? []) + count($d['hashtags'] ?? []);
    }
}
