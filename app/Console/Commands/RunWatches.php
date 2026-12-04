<?php

namespace App\Console\Commands;

use App\Watches\Watches;
use Illuminate\Console\Command;

/** Every rule looks at the latest data; watches are raised, kept, escalated or ended. Runs in the scheduler itself (never queued behind the model). */
class RunWatches extends Command
{
    protected $signature = 'watches:run';

    protected $description = 'Evaluate the early-warning rules';

    public function handle(Watches $w): int
    {
        $open = $w->run();
        $this->info(count($open).' open watch(es): '.collect($open)->countBy('level')->map(fn ($n, $l) => "$l $n")->implode(', '));

        return self::SUCCESS;
    }
}
