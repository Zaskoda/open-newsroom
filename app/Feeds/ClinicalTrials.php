<?php

namespace App\Feeds;

use App\Models\Headline;
use Illuminate\Support\Carbon;

/**
 * ClinicalTrials.gov: late-stage (phase 3) trials that have just posted their results. Where a treatment shows up
 * before it is approved: raw registry data, no press release, no hype (the result itself is on the linked page).
 * Terminated and withdrawn trials are kept but say so: a failed trial is a finding too.
 */
class ClinicalTrials extends Fetcher
{
    public function fetch(): int
    {
        $since = now()->subDays(14)->toDateString();
        $new = 0;
        $studies = $this->get(null, [
            'filter.advanced' => "AREA[Phase]PHASE3 AND AREA[ResultsFirstPostDate]RANGE[{$since},MAX]",
            'sort' => 'ResultsFirstPostDate:desc', 'pageSize' => 40,
            'fields' => 'NCTId,BriefTitle,Condition,LeadSponsorName,ResultsFirstPostDate,OverallStatus',
        ])->json('studies', []);
        foreach ($studies as $s) {
            $p = $s['protocolSection'] ?? [];
            $id = $p['identificationModule']['nctId'] ?? null;
            if (! $id) {
                continue;
            }
            $status = $p['statusModule']['overallStatus'] ?? '';
            $conditions = implode(', ', array_slice($p['conditionsModule']['conditions'] ?? [], 0, 3));
            $sponsor = $p['sponsorCollaboratorsModule']['leadSponsor']['name'] ?? null;
            $title = 'Phase 3 results posted'.(in_array($status, ['TERMINATED', 'WITHDRAWN', 'SUSPENDED'], true) ? ' (trial '.strtolower($status).')' : '')
                .($conditions ? " · {$conditions}" : '').': '.($p['identificationModule']['briefTitle'] ?? $id);
            $h = Headline::firstOrCreate(['source_key' => $this->key, 'external_id' => $id], [
                'title' => mb_strimwidth($title, 0, 250, '…'), 'language' => 'en',
                'summary' => $sponsor ? "Sponsor: {$sponsor}" : null,
                'url' => "https://clinicaltrials.gov/study/{$id}?tab=results",
                'published_at' => Carbon::parse($p['statusModule']['resultsFirstPostDateStruct']['date'] ?? 'now')->setTime(12, 0)->min(now()),
            ]);
            $new += $h->wasRecentlyCreated ? 1 : 0;
        }

        return $new;
    }
}
