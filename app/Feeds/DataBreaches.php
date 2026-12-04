<?php

namespace App\Feeds;

use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/** Have I Been Pwned: data breaches recently added to the database (with account counts). */
class DataBreaches extends Fetcher
{
    public function fetch(): int
    {
        $recent = collect($this->get()->json())->filter(fn ($b) => ($b['AddedDate'] ?? '') >= now()->subDays(30)->toIso8601String())
            ->sortByDesc('AddedDate');
        $new = 0;
        foreach ($recent as $b) {
            $n = (int) $b['PwnCount'];
            $new += $this->upsertEvent($b['Name'], [
                'kind' => 'breach', 'title' => sprintf('Data breach: %s (%s accounts)', $b['Title'], $this->short($n)),
                'severity' => $n >= 10_000_000 ? 2 : ($n >= 1_000_000 ? 1 : 0), 'magnitude' => $n,
                'occurred_at' => Carbon::parse($b['AddedDate']), 'url' => 'https://haveibeenpwned.com/PwnedWebsites#'.$b['Name'],
                'data' => ['breach_date' => $b['BreachDate'] ?? null, 'domain' => $b['Domain'] ?? null,
                    'classes' => array_slice($b['DataClasses'] ?? [], 0, 6)],
            ]) ? 1 : 0;
        }
        Snapshot::put($this->key, 'recent', $recent->take(10)->map(fn ($b) => ['title' => $b['Title'], 'count' => (int) $b['PwnCount'],
            'added' => $b['AddedDate'], 'classes' => array_slice($b['DataClasses'] ?? [], 0, 4)])->values()->all());

        return $new;
    }

    private function short(int $n): string
    {
        return $n >= 1e9 ? round($n / 1e9, 1).'B' : ($n >= 1e6 ? round($n / 1e6, 1).'M' : ($n >= 1e3 ? round($n / 1e3).'k' : (string) $n));
    }
}
