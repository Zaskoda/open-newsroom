<?php

namespace App\Console\Commands;

use App\Models\Source;
use App\Support\Activity;
use App\Support\Sources;
use Illuminate\Console\Command;
use Throwable;

/**
 * Runs every minute (see routes/console.php). Each source in config/engine.php
 * has its own poll_minutes; only the ones that are due get fetched.
 *
 *   php artisan feeds:poll                 poll whatever is due
 *   php artisan feeds:poll usgs_quakes     poll one source now
 *   php artisan feeds:poll --force         poll everything now
 */
class PollFeeds extends Command
{
    protected $signature = 'feeds:poll {source? : only this source key} {--force : ignore schedules}';

    protected $description = 'Fetch data from every source that is due';

    /** A run never outlives this (a fetch stuck in a DNS switch once froze polling for 20 hours): then it stops, and
     *  the scheduler's lock is let go so the next run starts. Sources not reached wait for that run. */
    private const DEADLINE_SECONDS = 540;

    public function handle(): int
    {
        if (function_exists('pcntl_alarm') && ! $this->argument('source')) {
            // no handler on purpose: the signal's default action ends the process even inside a stuck network call (a PHP
            // handler would wait for the call to return). The scheduler's chain then runs schedule:finish: the lock goes.
            pcntl_alarm(self::DEADLINE_SECONDS);
        }
        $runStarted = time();
        $config = Sources::all();
        $this->syncSources($config);

        $sources = Source::where('enabled', true)
            ->when($this->argument('source'), fn ($q, $key) => $q->where('key', $key))
            ->orderBy('last_polled_at')->get();

        $due = $sources->filter(fn ($s) => isset($config[$s->key])
            && ($this->option('force') || $this->argument('source') || $s->isDue()))->values();
        if ($due->isEmpty()) {
            return self::SUCCESS;
        }
        // the ISS position is polled every minute; don't let it flood the admin page's activity list
        $track = $due->contains(fn ($s) => $s->poll_minutes > 1);
        if ($track) {
            Activity::start('poll', 'Fetching feeds', null, 0);
        }
        $newItems = 0;
        $failed = 0;
        try {
            foreach ($due as $i => $source) {
                if (time() - $runStarted > self::DEADLINE_SECONDS - 60) {
                    break;   // close to the deadline: the rest go first in the next run (oldest first)
                }
                Activity::step('poll', $config[$source->key]['name'].sprintf(' (%d of %d)', $i + 1, $due->count()), $i / $due->count());
                $started = microtime(true);
                $fetcher = new $config[$source->key]['class']($source->key, $config[$source->key]);
                try {
                    $count = $fetcher->fetch();
                    $newItems += $count;
                    $source->update(['last_polled_at' => now(), 'last_success_at' => now(), 'last_item_count' => $count,
                        'consecutive_failures' => 0, 'last_error' => null]);
                    $this->line(sprintf('  <info>✓</info> %-14s %4d new  %5.1fs', $source->key, $count, microtime(true) - $started));
                } catch (Throwable $e) {
                    $failed++;
                    $source->update(['last_polled_at' => now(), 'consecutive_failures' => $source->consecutive_failures + 1,
                        'last_error' => mb_substr(class_basename($e).': '.$e->getMessage(), 0, 1000)]);
                    $this->line(sprintf('  <error>✗</error> %-14s %s', $source->key, mb_substr($e->getMessage(), 0, 160)));
                    report($e);
                }
            }
        } finally {
            $track && Activity::finish('poll', sprintf('%s · %d new item%s%s', $due->pluck('key')->implode(', '), $newItems,
                $newItems === 1 ? '' : 's', $failed ? " · {$failed} failed" : ''));
        }

        return self::SUCCESS;
    }

    /**
     * Make sure every configured source has a row, and give each one a polling slot:
     * sources sharing an interval are spread evenly across it. Hourly (and longer) sources
     * use 10-minute slots (:01, :11, :21, …), so a few run every 10 minutes and all of
     * them get their turn within the hour. The minute after each 10 keeps clear of the
     * jobs scheduled on the round minutes.
     */
    private function syncSources(array $config): void
    {
        $byPeriod = [];
        foreach ($config as $key => $c) {
            $byPeriod[$c['poll_minutes']][] = $key;
        }
        ksort($byPeriod);
        $group = 0;
        foreach ($byPeriod as $period => $keys) {
            $shift = 2 * $group++;   // different interval groups start at different minutes, so they don't all hit :00
            foreach ($keys as $i => $key) {
                $phase = match (true) {
                    $period >= 60 => (($i % intdiv($period, 10)) * 10 + 1) % $period,
                    $period >= 2 => (intdiv($i * $period, count($keys)) + $shift) % $period,
                    default => 0,
                };
                $c = $config[$key];
                $row = Source::firstOrNew(['key' => $key]);
                if (! $row->exists) {   // a new source starts on, unless its definition says 'off' (the pack's spares)
                    $row->enabled = ! ($c['off'] ?? false);
                }
                $row->fill(['name' => $c['name'], 'category' => $c['category'], 'poll_minutes' => $period, 'phase_minutes' => $phase])->save();
            }
        }
    }
}
