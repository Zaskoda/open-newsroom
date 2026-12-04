<?php

namespace App\Feeds;

use App\Models\Headline;
use App\Models\WikiEvent;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Wikipedia's "Current events" portal: hand-written, sourced, one-sentence world events, grouped
 * by category and by topic ("Russo-Ukrainian war" → "Attacks in Russia…" → the event).
 *
 * Each event sentence becomes a WikiEvent (with its topic chain, linked articles and cited
 * sources) and also a Headline, so it flows into stories, the briefs and search like any news.
 * Today and the two days before are re-read each run: editors add and fix entries for a while.
 */
class WikiCurrentEvents extends Fetcher
{
    private const SKIP = ['Sports'];   // not followed

    public function fetch(): int
    {
        $new = 0;
        foreach ([0, 1, 2] as $back) {
            $day = now('UTC')->subDays($back)->startOfDay();
            $title = 'Portal:Current_events/'.$day->format('Y_F_j');
            $res = $this->http()->get('https://en.wikipedia.org/w/index.php', ['title' => $title, 'action' => 'raw']);
            if (! $res->ok()) {
                continue;   // today's page may not exist yet
            }
            foreach (self::parse($res->body()) as $e) {
                if (in_array($e['category'], self::SKIP, true)) {
                    continue;
                }
                $new += $this->store($day, $e) ? 1 : 0;
            }
        }

        return $new;
    }

    /**
     * Wikitext → [['category', 'topics' => [...], 'text', 'links' => [...], 'sources' => [[name, url]...]]].
     * A bullet that is only a link ("*[[Colombian conflict]]") is a topic; any other bullet is an event,
     * filed under the topics above it.
     */
    public static function parse(string $wiki): array
    {
        $wiki = preg_replace('/<!--.*?-->/s', '', $wiki);
        $out = [];
        $category = null;
        $stack = [];   // depth => topic
        foreach (preg_split('/\R/', $wiki) as $line) {
            $line = trim($line);
            if (preg_match("/^(?:'''(.+?)'''|;\s*(.+))$/", $line, $m)) {          // category heading
                $category = trim(strip_tags($m[1] ?: $m[2]));
                $stack = [];

                continue;
            }
            if (! preg_match('/^(\*+)\s*(.+)$/', $line, $m)) {
                continue;
            }
            $depth = strlen($m[1]);
            $body = $m[2];
            $stack = array_filter($stack, fn ($d) => $d < $depth, ARRAY_FILTER_USE_KEY);
            if (preg_match('/^\[\[([^\]|]+)(?:\|([^\]]+))?\]\]\.?$/', $body, $t)) {   // a topic line
                $stack[$depth] = trim($t[2] ?? $t[1]);

                continue;
            }
            // sources: [https://… (''Outlet'')] — collected, then removed from the sentence
            $sources = [];
            $body = preg_replace_callback('/\[(https?:\/\/\S+)\s+\(?([^\]]*?)\)?\]/', function ($s) use (&$sources) {
                $sources[] = ['name' => trim(str_replace("''", '', $s[2])) ?: parse_url($s[1], PHP_URL_HOST), 'url' => $s[1]];

                return '';
            }, $body);
            $links = [];
            $text = preg_replace_callback('/\[\[([^\]|]+)(?:\|([^\]]+))?\]\]/', function ($l) use (&$links) {
                $links[] = trim($l[1]);

                return $l[2] ?? $l[1];
            }, $body);
            $text = preg_replace('/\{\{[^{}]*\}\}/', '', $text);
            if (! $sources) {   // real events always cite a source; a sourceless line is a (multi-link) topic heading
                $stack[$depth] = trim(strip_tags(str_replace(["'''", "''"], '', $text)));

                continue;
            }
            $text = trim(preg_replace('/\s+/', ' ', str_replace(["'''", "''"], '', strip_tags($text))));
            if (mb_strlen($text) < 25) {
                continue;
            }
            $out[] = ['category' => $category, 'topics' => array_values($stack), 'text' => $text,
                'links' => array_values(array_unique($links)), 'sources' => $sources];
        }

        return $out;
    }

    private function store(CarbonInterface $day, array $e): bool
    {
        // the same event, lightly edited, keeps its row: key on the date + first sources (or the opening words)
        $hash = sha1($day->toDateString().'|'.($e['sources'][0]['url'] ?? Str::lower(Str::words($e['text'], 12, ''))));
        $row = WikiEvent::firstOrNew(['hash' => $hash]);
        $isNew = ! $row->exists;
        $row->fill(['date' => $day->toDateString(), 'category' => $e['category'], 'topics' => $e['topics'],
            'text' => $e['text'], 'links' => $e['links'], 'sources' => $e['sources']]);
        $published = $isNew ? min(now(), $day->copy()->endOfDay()) : null;
        $h = Headline::firstOrCreate(['source_key' => $this->key, 'external_id' => $hash], [
            'title' => Str::limit($e['text'], 250, '…'), 'language' => 'en',
            'summary' => Str::limit(implode(' › ', array_filter([$e['category'], ...$e['topics']])), 500, '…') ?: null,
            'url' => $e['sources'][0]['url'] ?? 'https://en.wikipedia.org/wiki/Portal:Current_events',
            'published_at' => $published ?? now(),
        ]);
        if (! $h->wasRecentlyCreated && $h->title !== Str::limit($e['text'], 250, '…')) {
            $h->update(['title' => Str::limit($e['text'], 250, '…')]);
        }
        $row->headline_id = $h->id;
        $row->save();

        return $isNew;
    }
}
