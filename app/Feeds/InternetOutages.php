<?php

namespace App\Feeds;

use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/**
 * Country-level internet outages detected by IODA (Georgia Tech): routing (BGP), active
 * probing ("ping-slash24") and network telescope signals. Routing-only signals are noisy and
 * often last for weeks in small countries, so SignalDetector only reacts to outages that
 * started recently AND show up in active measurements; the page shows everything recent.
 */
class InternetOutages extends Fetcher
{
    public function fetch(): int
    {
        $rows = $this->http()->timeout(90)->get($this->config['url'], [
            'entityType' => 'country', 'from' => now()->subDays(2)->timestamp, 'until' => now()->timestamp, 'limit' => 200,
        ])->throw()->json('data', []);
        $new = 0;
        $recent = [];
        foreach ($rows as $r) {
            $start = Carbon::createFromTimestamp($r['start']);
            $code = str_replace('country/', '', $r['location']);
            $hours = round($r['duration'] / 3600, 1);
            $new += $this->upsertEvent("{$r['location']}:{$r['start']}:{$r['datasource']}", [
                'kind' => 'internet_outage', 'title' => "Internet disruption: {$r['location_name']}",
                'severity' => $r['datasource'] === 'bgp' ? 0 : 1, 'magnitude' => round($r['score']),
                'occurred_at' => $start, 'url' => "https://ioda.inetintel.cc.gatech.edu/country/{$code}",
                'data' => ['country' => $r['location_name'], 'code' => $code, 'datasource' => $r['datasource'],
                    'hours' => $hours, 'ongoing' => $start->copy()->addSeconds($r['duration'])->gt(now()->subMinutes(30))],
            ]) ? 1 : 0;
            if ($start->gt(now()->subDay())) {
                $recent[] = ['country' => $r['location_name'], 'code' => $code, 'start' => $start->toIso8601String(),
                    'hours' => $hours, 'datasource' => $r['datasource'], 'score' => round($r['score'])];
            }
        }
        Snapshot::put($this->key, 'recent', $recent);

        return $new;
    }
}
