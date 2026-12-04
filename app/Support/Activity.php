<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * What the background is doing right now, for the admin page. Two lanes:
 *   poll  fetching feeds (feeds:poll)
 *   llm   the model's current job and step (one job at a time)
 * Kept in the cache with a TTL, so a crashed job can't leave a stale "running" forever.
 */
class Activity
{
    public static function start(string $lane, string $label, ?string $step = null, ?float $progress = null): void
    {
        if ($lane === 'llm') {
            Notify::analyst($step ? "{$label}: {$step}" : $label);   // the notices show what the analyst is doing
        }
        Cache::put("activity:{$lane}", ['label' => $label, 'step' => $step, 'progress' => $progress,
            'started' => now()->toIso8601String(), 'updated' => now()->toIso8601String()], 3600);
    }

    public static function step(string $lane, string $step, ?float $progress = null): void
    {
        $a = Cache::get("activity:{$lane}");
        if ($a && $lane === 'llm') {
            Notify::analyst("{$a['label']}: {$step}");
        }
        if ($a) {
            Cache::put("activity:{$lane}", ['step' => $step, 'progress' => $progress, 'updated' => now()->toIso8601String()] + $a, 3600);
        }
    }

    public static function finish(string $lane, ?string $summary = null): void
    {
        $a = Cache::pull("activity:{$lane}");
        if ($lane === 'llm') {
            Notify::analyst(null);
        }
        if (! $a) {
            return;
        }
        $recent = Cache::get('activity:recent', []);
        array_unshift($recent, ['lane' => $lane, 'label' => $a['label'], 'summary' => $summary, 'finished' => now()->toIso8601String(),
            'seconds' => round(now()->diffInSeconds($a['started'], true))]);
        Cache::put('activity:recent', array_slice($recent, 0, 15), 86400);
    }

    /** @return array{poll: ?array, llm: ?array, recent: array} */
    public static function snapshot(): array
    {
        return ['poll' => Cache::get('activity:poll'), 'llm' => Cache::get('activity:llm'), 'recent' => Cache::get('activity:recent', [])];
    }
}
