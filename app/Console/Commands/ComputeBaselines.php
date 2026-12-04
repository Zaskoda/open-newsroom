<?php

namespace App\Console\Commands;

use App\Models\Baseline;
use App\Models\Metric;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Learns the normal range of every measured stream from the last 30 days: mean, spread and the 10th–90th
 * percentile band, overall and (with 5+ readings in that hour) per UTC hour of day. Prices and odds are
 * skipped: their "normal" is their trend, which the markets code already handles.
 */
class ComputeBaselines extends Command
{
    protected $signature = 'baselines:compute';

    protected $description = 'Learn the normal range of each measured stream';

    public function handle(): int
    {
        $since = now()->subDays(30);
        $streams = Metric::where('observed_at', '>=', $since)->where('name', 'not like', 'odds:%')->where('name', 'not like', 'price:%')
            ->select('name', 'location_id', DB::raw('count(*) n'))->groupBy('name', 'location_id')->having('n', '>=', 24)->get();
        $done = 0;
        foreach ($streams as $s) {
            $rows = Metric::where('name', $s->name)->where('location_id', $s->location_id)->where('observed_at', '>=', $since)
                ->get(['value', 'observed_at']);
            $this->store($s->name, $s->location_id, null, $rows->pluck('value')->all());
            foreach ($rows->groupBy(fn ($r) => (int) $r->observed_at->utc()->format('G')) as $hour => $group) {
                if ($group->count() >= 5) {
                    $this->store($s->name, $s->location_id, $hour, $group->pluck('value')->all());
                }
            }
            $done++;
        }
        $this->info("baselines for {$done} streams");

        return self::SUCCESS;
    }

    private function store(string $name, ?int $loc, ?int $hour, array $v): void
    {
        sort($v);
        $n = count($v);
        $mean = array_sum($v) / $n;
        $sd = sqrt(array_sum(array_map(fn ($x) => ($x - $mean) ** 2, $v)) / max(1, $n - 1));
        $pct = fn (float $p) => $v[(int) min($n - 1, max(0, round($p * ($n - 1))))];
        Baseline::updateOrCreate(['name' => $name, 'location_id' => $loc, 'hour' => $hour],
            ['mean' => $mean, 'sd' => $sd, 'p10' => $pct(0.1), 'p90' => $pct(0.9), 'n' => $n, 'computed_at' => now()]);
    }
}
