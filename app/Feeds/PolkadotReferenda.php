<?php

namespace App\Feeds;

use App\Models\Headline;
use Illuminate\Support\Carbon;

/** Polkadot OpenGov referenda (Subsquare): new and decided referenda as headlines, firsthand from the chain. */
class PolkadotReferenda extends Fetcher
{
    public function fetch(): int
    {
        $new = 0;
        foreach ($this->get(null, ['page' => 1, 'page_size' => 25])->json('items', []) as $r) {
            $state = $r['state']['name'] ?? 'Unknown';
            $title = trim((string) ($r['title'] ?? '')) ?: 'Untitled proposal';
            $track = $r['trackInfo']['name'] ?? ($r['track'] ?? '');
            $h = Headline::updateOrCreate(['source_key' => $this->key, 'external_id' => $r['referendumIndex'].':'.$state], [
                'title' => mb_strimwidth("Polkadot referendum #{$r['referendumIndex']}: {$title} ({$state})", 0, 250, '…'),
                'summary' => $track ? 'Track: '.str_replace('_', ' ', (string) $track) : null, 'language' => 'en',
                'url' => "https://polkadot.subsquare.io/referenda/{$r['referendumIndex']}",
                'published_at' => Carbon::parse($r['lastActivityAt'] ?? $r['createdAt'] ?? 'now')->min(now()),
            ]);
            $new += $h->wasRecentlyCreated ? 1 : 0;
        }

        return $new;
    }
}
