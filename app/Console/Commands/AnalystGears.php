<?php

namespace App\Console\Commands;

use App\Support\Gears;
use Illuminate\Console\Command;

/** Every minute: measure how far behind the analyst is and shift gear if needed (see Support\Gears). */
class AnalystGears extends Command
{
    protected $signature = 'analyst:gears';

    protected $description = 'Measure the analyst backlog and shift gear';

    public function handle(): int
    {
        $s = Gears::tick();
        $this->line(sprintf('gear %d (%s)%s · behind %d min', $s['pinned'] ?: $s['gear'], Gears::NAMES[$s['pinned'] ?: $s['gear']], $s['pinned'] ? ' pinned' : '', $s['behind']));

        return self::SUCCESS;
    }
}
