<?php

namespace App\Feeds;

use App\Models\Snapshot;

/**
 * US State Department travel advisories: a level 1–4 per country. The level itself is slow-moving;
 * the useful signal is a CHANGE ("raised Peru to Level 3"), so we keep the previous levels and a
 * 30-day list of changes.
 */
class TravelAdvisories extends Fetcher
{
    public function fetch(): int
    {
        $xml = $this->xml($this->get()->body());
        $levels = [];
        foreach ($xml->channel->item as $it) {
            if (preg_match('/^(.+?)\s+-\s+Level\s+(\d)\s*:\s*(.+)$/u', trim((string) $it->title), $m)) {
                $levels[$m[1]] = ['level' => (int) $m[2], 'label' => trim($m[3]), 'url' => (string) $it->link,
                    'updated' => (string) $it->pubDate];
            }
        }
        if (count($levels) < 50) {   // a broken/partial feed must not look like "every country changed"
            return 0;
        }
        $old = Snapshot::get($this->key, 'levels')?->data ?? [];
        $changes = collect(Snapshot::get($this->key, 'changes')?->data ?? [])
            ->filter(fn ($c) => $c['at'] >= now()->subDays(30)->toIso8601String());
        if ($old) {
            foreach ($levels as $country => $l) {
                $was = $old[$country]['level'] ?? null;
                if ($was !== null && $was !== $l['level']) {
                    $changes->prepend(['country' => $country, 'from' => $was, 'to' => $l['level'], 'label' => $l['label'],
                        'url' => $l['url'], 'at' => now()->toIso8601String()]);
                }
            }
        }
        Snapshot::put($this->key, 'levels', $levels);
        Snapshot::put($this->key, 'changes', $changes->values()->all());

        return count($levels);
    }
}
