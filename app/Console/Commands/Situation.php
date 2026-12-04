<?php

namespace App\Console\Commands;

use App\Jobs\SituationReport;
use App\Models\Summary;
use App\Services\SignalDetector;
use Illuminate\Console\Command;

/**
 *   php artisan situation check     what the detector sees right now (no LLM call)
 *   php artisan situation report    write a report now (calls the model; ~1-2 min)
 */
class Situation extends Command
{
    protected $signature = 'situation {action : check or report}';

    protected $description = 'Inspect signals or write a situation report now';

    public function handle(): int
    {
        if ($this->argument('action') === 'report') {
            $this->info('Asking the analyst… (this takes a minute or two)');
            SituationReport::dispatchSync();
            $s = Summary::latestOf('situation');
            $this->line("\n".$s->content."\n");
            $this->line(sprintf('<comment>%s · %ss · %d findings · %d new headlines</comment>', $s->model, $s->seconds,
                count($s->meta['findings']), $s->meta['headline_count']));

            return self::SUCCESS;
        }
        $last = Summary::latestOf('situation');
        $since = $last ? $last->created_at->max(now()->subHours(3)) : now()->subHour();
        $this->line("Since {$since->toDateTimeString()} UTC:");
        $findings = (new SignalDetector($since))->detect();
        foreach ($findings as $f) {
            $this->line(sprintf('  [%s] %s: %s', $f['level'], $f['feed'], $f['text']));
        }
        if (! $findings) {
            $this->line('  nothing notable');
        }

        return self::SUCCESS;
    }
}
