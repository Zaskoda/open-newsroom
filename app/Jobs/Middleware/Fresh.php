<?php

namespace App\Jobs\Middleware;

use App\Services\Analyst;
use App\Support\Gears;
use App\Support\Health;
use Illuminate\Queue\Jobs\DatabaseJob;

/**
 * Guards for model jobs (the analyst does one thing at a time, so work can pile up):
 *
 *  - STALE: a job that waited in line longer than $minutes is dropped. A newer run is due anyway, and
 *    a 10-minute check about an hour ago is worse than none. null = never stale (digest, Ask answers).
 *  - OFFLINE: if the analyst can't be reached, periodic jobs are dropped at once (instead of each
 *    hanging until its timeout) and $retry jobs (Ask answers) go back in line for a few minutes.
 */
class Fresh
{
    public function __construct(public ?int $minutes = null, public bool $retry = false) {}

    public function handle(object $job, \Closure $next): void
    {
        $queued = $job->job instanceof DatabaseJob ? (int) $job->job->getJobRecord()->created_at : null;
        $name = class_basename($job);
        if ($this->minutes && $queued && time() - $queued > $this->minutes * 60) {
            logger()->info("skipped stale {$name}: waited ".round((time() - $queued) / 60).' min (limit '.$this->minutes.')');
            Health::dropped('stale');   // counted for the morning facts (the overnight facts)
            $job->delete();

            return;
        }
        if (! Analyst::reachable()) {
            logger()->warning("analyst unreachable: {$name} ".($this->retry ? 'will retry' : 'skipped'));
            if ($this->retry) {
                $job->release(180);
            } else {
                Health::dropped('offline');
                $job->delete();
            }

            return;
        }
        if (Gears::shed($name) && empty($job->only)) {   // targeted runs (a development) are never shed
            logger()->info("gear 4 (shed): {$name} skipped");
            Health::dropped('shed');
            $job->delete();

            return;
        }
        Analyst::$queue = $job->queue ?? null;   // which gear model to use depends on the queue (see Support\Gears)
        try {
            $next($job);
        } finally {
            Analyst::$queue = null;
        }
    }
}
