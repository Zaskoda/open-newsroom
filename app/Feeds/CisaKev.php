<?php

namespace App\Feeds;

use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/**
 * CISA Known Exploited Vulnerabilities: software flaws confirmed to be exploited in the wild.
 * New entries are a strong "patch this now" signal; some are known to be used by ransomware.
 */
class CisaKev extends Fetcher
{
    public function fetch(): int
    {
        $j = $this->get()->json();
        $recent = collect($j['vulnerabilities'] ?? [])->sortByDesc('dateAdded')->filter(fn ($v) => $v['dateAdded'] >= now()->subDays(30)->toDateString());
        $new = 0;
        foreach ($recent as $v) {
            $ransom = ($v['knownRansomwareCampaignUse'] ?? '') === 'Known';
            $new += $this->upsertEvent($v['cveID'], [
                'kind' => 'kev', 'title' => "Actively exploited: {$v['vendorProject']} {$v['product']} ({$v['cveID']})",
                'severity' => $ransom ? 2 : 1, 'occurred_at' => Carbon::parse($v['dateAdded']),
                'url' => "https://nvd.nist.gov/vuln/detail/{$v['cveID']}",
                'data' => ['name' => $v['vulnerabilityName'], 'description' => mb_substr($v['shortDescription'] ?? '', 0, 400),
                    'action' => $v['requiredAction'] ?? null, 'due' => $v['dueDate'] ?? null, 'ransomware' => $ransom],
            ]) ? 1 : 0;
        }
        Snapshot::put($this->key, 'summary', ['total' => count($j['vulnerabilities'] ?? []), 'version' => $j['catalogVersion'] ?? null,
            'added_7d' => $recent->filter(fn ($v) => $v['dateAdded'] >= now()->subDays(7)->toDateString())->count()]);

        return $new;
    }
}
