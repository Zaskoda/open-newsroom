<?php

namespace App\Watches;

use App\Models\Watch;
use Illuminate\Support\Carbon;

/**
 * The early-warning primitive. Rules (app/Watches/Rules) look at data meeting exposure and call raise();
 * a watch a rule stops raising ends on its own after its grace period. Escalation (push, kiosk interrupt)
 * happens when a watch first reaches a level.
 *
 * Alert fatigue guard: until the normal ranges have learned what is usual (config engine.watches.learning_until),
 * only OFFICIAL watches (tsunami centres, hurricane centre, national weather services) may be urgent.
 */
class Watches
{
    /** @var array<string, true> keys raised in this run */
    private array $raised = [];

    public function raise(string $key, string $kind, string $level, string $title, array $more = []): Watch
    {
        $official = (bool) ($more['official'] ?? false);
        $until = config('engine.watches.learning_until');
        if ($level === 'urgent' && ! $official && $until && now()->lt(Carbon::parse($until))) {
            $level = 'heads_up';
        }
        $this->raised[$key] = true;
        $w = Watch::firstOrNew(['key' => $key]);
        if (! $w->exists || $w->ended_at) {
            $w->started_at = now();
            $w->ended_at = null;
            $w->notified_level = null;
        }
        $w->fill(['kind' => $kind, 'level' => $level, 'title' => mb_strimwidth($title, 0, 250, '…'), 'seen_at' => now()]
            + array_intersect_key($more, array_flip(['detail', 'why', 'confidence', 'official', 'location_id', 'latitude', 'longitude', 'url', 'data'])));
        $w->data = ($more['data'] ?? []) + ['grace_minutes' => $more['grace_minutes'] ?? 30];
        $w->save();

        return $w;
    }

    /** Run every rule, then end the watches nobody raised within their grace period. Returns the open watches. */
    public function run(): array
    {
        foreach (config('engine.watches.rules', []) as $class) {
            try {
                app($class)->check($this);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        foreach (Watch::open()->get() as $w) {
            if (! isset($this->raised[$w->key]) && $w->seen_at->lt(now()->subMinutes($w->data['grace_minutes'] ?? 30))) {
                $w->update(['ended_at' => now()]);
            }
        }
        $open = Watch::open()->get();
        foreach ($open as $w) {
            Escalate::maybe($w);
        }

        return $open->all();
    }
}
