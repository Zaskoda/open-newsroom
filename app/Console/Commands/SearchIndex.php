<?php

namespace App\Console\Commands;

use App\Services\Search;
use Illuminate\Console\Command;

/**
 *   php artisan search:index          index what changed since the last run (every 10 minutes by schedule)
 *   php artisan search:index --all    rebuild from nothing
 *   php artisan search:index --find="earthquake alaska"
 */
class SearchIndex extends Command
{
    protected $signature = 'search:index {--all} {--find=}';

    protected $description = 'Keep the full-text search index up to date, or search it';

    public function handle(Search $search): int
    {
        if ($q = $this->option('find')) {
            foreach ($search->find($q, null, 15) as $r) {
                $this->line(sprintf('%5.1f %-8s %-7d %s  %s', $r['score'], $r['kind'], $r['ref'], mb_substr((string) $r['at'], 0, 16), mb_substr($r['title'] ?: $r['snippet'], 0, 100)));
            }

            return self::SUCCESS;
        }
        $n = $search->index((bool) $this->option('all'));
        $this->info(collect($n)->map(fn ($v, $k) => "{$v} {$k}s")->implode(', ').' indexed');

        return self::SUCCESS;
    }
}
