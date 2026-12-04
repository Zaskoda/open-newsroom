<?php

namespace App\Console\Commands;

use App\Support\Analysts;
use Illuminate\Console\Command;

/** The data analysts read their streams and store what is unusual (Support/Analysts). */
class ScanAnalysts extends Command
{
    protected $signature = 'analysts:scan';

    protected $description = 'Data analysts: store findings (readings unusual for their own stream, thresholds crossed)';

    public function handle(): int
    {
        $n = Analysts::scan();
        $this->info("{$n} new finding(s)");

        return self::SUCCESS;
    }
}
