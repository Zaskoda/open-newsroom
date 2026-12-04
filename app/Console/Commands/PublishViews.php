<?php

namespace App\Console\Commands;

use App\Views\Publisher;
use Illuminate\Console\Command;

class PublishViews extends Command
{
    protected $signature = 'views:publish';

    protected $description = 'Write every page\'s display data to the published SQLite (the views\' data source)';

    public function handle(Publisher $publisher): int
    {
        $r = $publisher->publish();
        $this->line(sprintf('published %d props for %d pages · %s KB · %ss', $r['props'], $r['pages'], round($r['bytes'] / 1024), $r['seconds']));

        return self::SUCCESS;
    }
}
