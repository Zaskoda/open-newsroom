<?php

namespace App\Console\Commands;

use App\Services\DataFacts;
use Illuminate\Console\Command;

/**
 *   php artisan stories:data              every 10 minutes by schedule: measured events as story facts (no model)
 *   php artisan stories:data --dry        print what it would do, write nothing (not even advice)
 *   php artisan stories:data --since=96   look further back (a first review against history)
 *
 * In advise mode (the default, engine.data_facts.mode) it only records in `advice` what it would do; see DataFacts.
 */
class StoriesData extends Command
{
    protected $signature = 'stories:data {--dry} {--since= : hours to look back (default 48)}';

    protected $description = 'Attach significant measured events (quakes, GDACS alerts…) to their stories as facts, or start a story';

    public function handle(DataFacts $data): int
    {
        $r = $data->run($this->option('since') ? (int) $this->option('since') : null, null, (bool) $this->option('dry'));
        foreach ($r['lines'] as $l) {
            $this->line('  '.$l);
        }
        $this->info(sprintf('%s: %d significant events (%d duplicates folded) · attach %d · update %d · start %d · merge %d · waiting %d',
            $r['mode'], $r['significant'], $r['duplicates'], $r['attach'], $r['update'], $r['start'], $r['merge'], $r['waiting']));

        return self::SUCCESS;
    }
}
