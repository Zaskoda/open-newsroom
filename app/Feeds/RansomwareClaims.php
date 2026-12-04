<?php

namespace App\Feeds;

use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/**
 * Attacks claimed by ransomware groups on their leak sites (via ransomware.live).
 * These are the criminals' own claims, not verified. We keep sector/country/group, no leak-site
 * links, and only treat claims against critical sectors as signals.
 */
class RansomwareClaims extends Fetcher
{
    public const CRITICAL = ['Healthcare', 'Government & Defense', 'Energy & Utilities', 'Transportation', 'Public Sector', 'Telecommunication'];

    public function fetch(): int
    {
        $rows = $this->get()->json();
        $new = 0;
        foreach ($rows as $r) {
            $critical = in_array($r['activity'] ?? '', self::CRITICAL);
            $new += $this->upsertEvent(sha1(($r['group'] ?? '').'|'.($r['victim'] ?? '').'|'.($r['attackdate'] ?? '')), [
                'kind' => 'ransomware', 'title' => sprintf('%s claims attack on %s', ucfirst($r['group'] ?? '?'), $r['victim'] ?? '?'),
                'severity' => $critical ? 1 : 0, 'occurred_at' => Carbon::parse($r['discovered'] ?? $r['attackdate'] ?? 'now'),
                'url' => $r['url'] ?? null,   // ransomware.live's own page, not the leak site
                'data' => ['group' => $r['group'] ?? null, 'victim' => $r['victim'] ?? null, 'sector' => $r['activity'] ?? null,
                    'country' => $r['country'] ?? null, 'critical' => $critical],
            ]) ? 1 : 0;
        }
        $day = collect($rows)->filter(fn ($r) => Carbon::parse($r['discovered'] ?? 'now')->gt(now()->subDay()));
        Snapshot::put($this->key, 'stats', [
            'last_24h' => $day->count(),
            'by_sector' => $day->countBy('activity')->sortDesc()->take(8)->all(),
            'top_groups' => $day->countBy('group')->sortDesc()->take(5)->all(),
        ]);

        return $new;
    }
}
