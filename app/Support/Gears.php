<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Gears: how hard the analyst is pushed, decided by how far behind it is.
 *
 *   1 Careful  the careful model (Qwen 9B) for everything: the normal state
 *   2 Split    quick jobs (queue `llm`: checks, translation, narration, briefs, Ask) on the fast model,
 *              long jobs (`llm-bulk`) still on the careful one
 *   3 Fast     the fast model for everything
 *   4 Shed     fast model, and optional work is dropped (fact cards, story rewrites, claim tracking)
 *
 * "Behind" = minutes the oldest waiting model job has been in line. Shifting has gaps so it doesn't flap:
 * up at 30 / 60 / 120 minutes, down only below 20 / 40 / 80, and at least MIN_DWELL minutes in a gear.
 * Shifts happen between jobs (each call asks for its model). A gear can be pinned from Admin, and tasks
 * can be marked "always careful".
 */
class Gears
{
    public const NAMES = [1 => 'Careful', 2 => 'Split', 3 => 'Fast', 4 => 'Shed'];

    public const UP = [1 => 30, 2 => 60, 3 => 120];       // leave gear N upward when behind > UP[N]

    public const DOWN = [2 => 20, 3 => 40, 4 => 80];      // leave gear N downward when behind < DOWN[N]

    public const MIN_DWELL = 20;

    /** Jobs dropped in gear 4. */
    public const SHED = ['FactCards', 'WriteStories', 'TrackClaims'];

    public static function state(): array
    {
        return Setting::get('gears', []) + ['gear' => 1, 'since' => null, 'pinned' => null, 'behind' => 0, 'history' => [],
            'careful' => 'qwen9b', 'fast' => 'qwen4b', 'always_careful' => ['situation.triage']];
    }

    public static function gear(): int
    {
        $s = self::state();

        return $s['pinned'] ?: $s['gear'];
    }

    /** Minutes the oldest waiting model job has been in line (released jobs count from when they're due). */
    public static function behind(): int
    {
        $oldest = DB::table('jobs')->whereIn('queue', ['llm', 'llm-bulk'])->whereNull('reserved_at')
            ->where('available_at', '<=', time())->min('available_at');

        return $oldest ? max(0, intdiv(time() - (int) $oldest, 60)) : 0;
    }

    /** Called every minute: measure, maybe shift. Returns the state. */
    public static function tick(): array
    {
        $s = self::state();
        $behind = self::behind();
        $g = $s['gear'];
        // minutes in this gear (Carbon 3's diffs are signed: measure from the past to now)
        $dwelt = ! $s['since'] || \Carbon\Carbon::parse($s['since'])->diffInMinutes(now()) >= self::MIN_DWELL;
        $to = $g;
        if ($g < 4 && $behind > self::UP[$g]) {
            $to = $g + 1;   // shifting up is allowed at once: falling behind is the urgent case
        } elseif ($g > 1 && $behind < self::DOWN[$g] && $dwelt) {
            $to = $g - 1;
        }
        if ($to !== $g) {
            $s['history'] = array_slice([['at' => now()->toIso8601String(), 'from' => $g, 'to' => $to, 'behind' => $behind], ...$s['history']], 0, 30);
            $s['gear'] = $to;
            $s['since'] = now()->toIso8601String();
            logger()->info("gears: {$g} → {$to} (behind {$behind} min)");
        }
        $s['behind'] = $behind;
        Setting::put('gears', $s);

        return $s;
    }

    /** The model a call should use: null = the task's own route (the careful model unless Admin routes it elsewhere). */
    public static function modelFor(string $task, ?string $queue): ?string
    {
        $s = self::state();
        $g = $s['pinned'] ?: $s['gear'];
        if ($g === 1 || in_array(explode('.', $task)[0], $s['always_careful'], true) || in_array($task, $s['always_careful'], true)) {
            return null;
        }

        return $g === 2 ? ($queue === 'llm-bulk' ? null : $s['fast']) : $s['fast'];
    }

    public static function shed(string $job): bool
    {
        return self::gear() === 4 && in_array($job, self::SHED, true);
    }
}
