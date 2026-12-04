<?php

namespace App\Support;

use App\Models\Broadcast;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The newsroom watching itself, for the notices. The decisions only: each check
 * takes the remembered state, what was measured now and the time, and returns the new state and the messages to send
 * (the notice model, see Support\Notify). Nothing here reads the database or the network, so the rules can be
 * tested with made-up clocks; `php artisan health:check` (every 5 minutes) gathers the inputs, sends and remembers.
 *
 * The rules for every notice: a recurring problem is a condition (one key, raised once, cleared when it ends), never an
 * event repeated each check; anything said to be wrong is said to be right again (aloud if it was said aloud);
 * levels by who must act (critical now, important today, notice good to know, ambient the beads only); the first
 * run after a deploy says nothing about what it cannot know (old slots, old failures, warnings already out).
 *
 * Times are Unix seconds throughout; $tz is Here's time zone (the editions' clock).
 */
class Health
{
    /** A setting from config('engine.health'), with the default the docs give. */
    public static function c(string $key): mixed
    {
        return config("engine.health.{$key}", [
            'model_after' => 10, 'queue_notice' => 60, 'queue_important' => 180, 'queue_clear' => 45, 'failed_every' => 60,
            'missed_after' => 45, 'stuck_after' => 90, 'catch_up' => true, 'catch_up_within' => 240, 'catch_up_clear' => 60,
            'missed_keep' => 720, 'feed_day' => 1440, 'feed_repeat' => 10080, 'feeds_ratio' => 0.3, 'feeds_min' => 8,
            'voice_after' => 2, 'voice_speak_failures' => 3, 'quiet_min_items' => 30, 'quiet_floor' => 180,
        ][$key] ?? null);
    }

    /** "12 minutes", "an hour", "3 hours and 5 minutes". */
    public static function minutes(int $m): string
    {
        $h = intdiv($m, 60);
        $r = $m % 60;
        $mins = $r === 1 ? 'a minute' : "{$r} minutes";
        if ($h === 0) {
            return $mins;
        }
        $hours = $h === 1 ? 'an hour' : "{$h} hours";

        return $r ? "{$hours} and {$mins}" : $hours;
    }

    private static function cond(string $key, string $level, string $title, array $more = []): array
    {
        return ['kind' => 'condition', 'key' => $key, 'level' => $level, 'title' => $title] + $more;
    }

    private static function clear(string $key): array
    {
        return ['kind' => 'condition', 'key' => $key, 'clear' => true];
    }

    // ---------------------------------------------------------------------------------------------------------------
    // 1. the analyst (the language model)

    /**
     * $up: did the language model's /up answer now? Raised after model_after minutes down; "back after N minutes"
     * when it answers. Its name in notices: newsroom.notify.analyst_name; the notice key: newsroom.notify.analyst_key-down.
     */
    public static function model(array $s, bool $up, int $now): array
    {
        $g = ($s['model'] ?? $s['gwen'] ?? []) + ['down_since' => null, 'raised' => false, 'spells' => []];
        $out = [];
        $url = Notify::link('/monitor');
        $name = (string) config('newsroom.notify.analyst_name', 'The language model');
        $key = config('newsroom.notify.analyst_key', 'analyst').'-down';
        if (! $up) {
            $g['down_since'] ??= $now;
            if (! $g['raised'] && $now - $g['down_since'] >= self::c('model_after') * 60) {
                $g['raised'] = true;
                $out[] = self::cond($key, 'important', "{$name} is not answering", ['icon' => 'warning', 'expression' => 'worried',
                    'text' => 'The language model'.(config('newsroom.machines.model') ? ' on '.config('newsroom.machines.model') : '').' has not answered for '.self::minutes(intdiv($now - $g['down_since'], 60)).'. Stories and editions will wait.',
                    'speak' => "{$name} is not answering. Stories and editions will wait.", 'voice' => 'alert', 'url' => $url]);
            }
        } elseif ($g['down_since'] !== null) {
            $g['spells'][] = [$g['down_since'], $now];
            if ($g['raised']) {
                $back = "{$name} is back after ".self::minutes(max(1, intdiv($now - $g['down_since'], 60))).'.';
                $out[] = self::clear($key);
                $out[] = ['level' => 'notice', 'title' => rtrim($back, '.'), 'speak' => $back, 'voice' => 'calm', 'icon' => 'check',
                    'expression' => 'pleased', 'url' => $url];
            }
            $g['down_since'] = null;
            $g['raised'] = false;
        }
        $g['spells'] = array_values(array_filter($g['spells'], fn ($p) => $p[1] > $now - 3 * 86400));
        unset($s['gwen']);
        $s['model'] = $g;

        return [$s, $out];
    }

    /** Minutes the spells (and an open spell) overlap [$from, $to]. */
    public static function overlap(array $spells, ?int $openSince, int $from, int $to): int
    {
        if ($openSince !== null) {
            $spells[] = [$openSince, $to];
        }
        $sec = 0;
        foreach ($spells as [$a, $b]) {
            $sec += max(0, min($b, $to) - max($a, $from));
        }

        return intdiv($sec, 60);
    }

    // ---------------------------------------------------------------------------------------------------------------
    // 2. The queue

    /**
     * $waiting: minutes the oldest job on `llm`/`default` has been waiting (null: none). $silent: minutes since the worker
     * last showed a sign of life (null: never seen). Behind = the larger. Notice from queue_notice, important (spoken)
     * from queue_important; cleared under queue_clear.
     */
    public static function queue(array $s, ?int $waiting, ?int $silent, int $now): array
    {
        $q = ($s['queue'] ?? []) + ['level' => null];
        $behind = max($waiting ?? 0, $silent ?? 0);
        $level = $behind >= self::c('queue_important') ? 'important' : ($behind >= self::c('queue_notice') ? 'notice' : null);
        $out = [];
        $url = Notify::link('/monitor');
        $rank = ['notice' => 1, 'important' => 2];
        if ($level && ($rank[$level] > ($rank[$q['level']] ?? 0))) {
            $for = self::minutes(intdiv($behind, 60) * 60 ?: $behind);
            $why = array_filter([$waiting !== null ? 'the oldest job has waited '.self::minutes($waiting) : null,
                $silent !== null && $silent >= 10 ? 'the worker was last seen '.self::minutes($silent).' ago' : null]);
            $out[] = self::cond('queue-behind', $level, "The queue has been behind for {$for}", ['icon' => 'hourglass',
                'expression' => $level === 'important' ? 'worried' : 'thinking', 'text' => ucfirst(implode('; ', $why)).'.',
                'speak' => $level === 'important' ? "The queue has been behind for {$for}." : null, 'voice' => 'alert', 'url' => $url]);
            $q['level'] = $level;
        } elseif ($q['level'] && $behind < self::c('queue_clear')) {
            $out[] = self::clear('queue-behind');
            $out[] = ['level' => 'notice', 'title' => 'The queue has caught up', 'icon' => 'check', 'expression' => 'pleased', 'url' => $url,
                'speak' => $q['level'] === 'important' ? 'The queue has caught up.' : null, 'voice' => 'calm'];
            $q['level'] = null;
        }
        $s['queue'] = $q;

        return [$s, $out];
    }

    /** Jobs whose failure already sends its own notice (Notify::failed), so the batch notice leaves them out. */
    public const OWN_NOTICE = ['ProduceBroadcast', 'ProducePlaceReports', 'ProduceLongWay', 'ProduceHourly'];

    /**
     * $failures: [[job name, failed at]] newer than $s['failed']['seen'] (the command asks for them). One notice per batch,
     * at most every failed_every minutes: "2 jobs failed in the last hour: WriteStories".
     */
    public static function failed(array $s, array $failures, int $now): array
    {
        $f = ($s['failed'] ?? []) + ['seen' => $now, 'last' => 0, 'pending' => []];
        foreach ($failures as [$name, $at]) {
            if ($at > $f['seen']) {
                $f['seen'] = $at;
                in_array($name, self::OWN_NOTICE, true) || $f['pending'][] = $name;
            }
        }
        $out = [];
        if ($f['pending'] && $now - $f['last'] >= self::c('failed_every') * 60) {
            $n = count($f['pending']);
            $names = collect($f['pending'])->countBy()->map(fn ($c, $name) => $c > 1 ? "{$name} ×{$c}" : $name)->values()->implode(', ');
            $out[] = ['level' => 'notice', 'title' => ($n === 1 ? '1 job' : "{$n} jobs").' failed in the last hour: '.$names, 'icon' => 'cross',
                'expression' => 'annoyed', 'url' => Notify::link('/monitor')];
            $f['last'] = $now;
            $f['pending'] = [];
        }
        $s['failed'] = $f;

        return [$s, $out];
    }

    // ---------------------------------------------------------------------------------------------------------------
    // 3. Editions that should exist and do not

    /** Every scheduled news slot of the days around $now: [key "Y-m-d:edition", edition, date, at]. */
    public static function slots(array $editions, string $tz, int $from, int $to): array
    {
        $out = [];
        $day = Carbon::createFromTimestamp($from, $tz)->startOfDay()->subDay();
        $last = Carbon::createFromTimestamp($to, $tz)->endOfDay();
        for (; $day->lte($last); $day = $day->addDay()) {
            foreach ($editions as $name => $hm) {
                $at = $day->setTimeFromTimeString($hm)->getTimestamp();
                if ($at >= $from && $at <= $to) {
                    $out[] = ['key' => $day->toDateString().":{$name}", 'edition' => $name, 'date' => $day->toDateString(), 'at' => $at];
                }
            }
        }
        usort($out, fn ($a, $b) => $a['at'] <=> $b['at']);

        return $out;
    }

    /** What became of a slot: ready | producing | failed | none (a stuck "producing" counts as failed). */
    public static function outcome(array $slot, array $broadcasts, int $now): string
    {
        $mine = array_filter($broadcasts, fn ($b) => $b['edition'] === $slot['edition'] && $b['date'] === $slot['date']);
        $st = array_column($mine, 'status');
        if (in_array('ready', $st, true)) {
            return 'ready';
        }
        foreach ($mine as $b) {
            if ($b['status'] === 'producing' && $now - $b['created'] < self::c('stuck_after') * 60) {
                return 'producing';
            }
        }

        return $mine ? 'failed' : 'none';
    }

    /**
     * $in: tz, editions (name => 'HH:MM'), broadcasts ([edition, date, status, created] of the news, last two days),
     * model (the language model reachable now), busy (an edition is being produced or waits in the queue), on (the system switch).
     * Returns [state, messages, editions to produce late].
     */
    public static function editions(array $s, array $in, int $now): array
    {
        $e = ($s['editions'] ?? []) + ['since' => $now, 'off_until' => 0, 'raised' => [], 'catchups' => []];
        $out = [];
        $late = [];
        if (! ($in['on'] ?? true)) {
            $e['off_until'] = $now;
            $s['editions'] = $e;

            return [$s, $out, $late];
        }
        $url = Notify::link('/shows');
        $after = self::c('missed_after') * 60;
        $missed = [];
        foreach (self::slots($in['editions'], $in['tz'], $now - 86400, $now - $after) as $slot) {
            $k = $slot['key'];
            // only slots after the first run (no false alarm about the past) and not produced while the system was off
            if ($slot['at'] < $e['since'] || $e['off_until'] > $slot['at'] - 3600) {
                continue;
            }
            $what = Broadcast::named($slot['edition']);   // "nightly" for the key `overnight`
            $result = self::outcome($slot, $in['broadcasts'], $now);
            if ($result === 'ready' || $result === 'producing') {
                if ($result === 'ready' && ($e['raised'][$k]['open'] ?? false)) {
                    $out[] = self::clear("edition-missed:{$k}");   // the late edition's own ta-da says it is ready
                    $e['raised'][$k]['open'] = false;
                }

                continue;
            }
            if (! isset($e['raised'][$k])) {
                $e['raised'][$k] = ['at' => $now, 'open' => true];
                // a failure was already said by the job itself (Notify::failed): the condition is shown, not said again
                $out[] = self::cond("edition-missed:{$k}", 'important', $result === 'failed' ? "The {$what} edition failed" : "The {$what} edition did not run",
                    ['icon' => 'tv', 'expression' => 'sad', 'url' => $url, 'ttl' => self::c('missed_keep') * 60, 'voice' => 'alert',
                        'text' => $result === 'failed' ? 'It failed while being produced; see the Shows page.' : 'No edition was produced for '.Carbon::createFromTimestamp($slot['at'], $in['tz'])->format('g:i a').'.',
                        'speak' => $result === 'none' ? "The {$what} edition did not run." : null]);
            }
            if ($now - $slot['at'] < self::c('catch_up_within') * 60) {
                $missed[] = $slot;
            }
        }
        // one late edition at most: the latest missed slot, once, only while the model answers and nothing else is produced,
        // and not when the next edition is about to be produced anyway (its own job would be refused while ours runs)
        $slot = end($missed) ?: null;
        if ($slot && self::c('catch_up') && ($in['model'] ?? false) && ! ($in['busy'] ?? false) && ! isset($e['catchups'][$slot['key']])) {
            $next = self::slots($in['editions'], $in['tz'], $now, $now + 86400)[0]['at'] ?? PHP_INT_MAX;
            if ($next - 25 * 60 - $now > self::c('catch_up_clear') * 60) {
                foreach ($missed as $m) {
                    $e['catchups'][$m['key']] = $now;   // the older ones are given up: never more than one per slot
                }
                $late[] = $slot['edition'];
                $out[] = ['level' => 'notice', 'title' => "The {$slot['edition']} edition is running late: started now", 'icon' => 'hourglass',
                    'expression' => 'thinking', 'speak' => "The {$slot['edition']} edition is running late: started now.", 'voice' => 'calm', 'url' => $url];
            }
        }
        // a missed edition stays on the face for missed_keep minutes at most; forget slots after two days
        foreach ($e['raised'] as $k => $r) {
            if ($r['open'] && $now - $r['at'] >= self::c('missed_keep') * 60) {
                $out[] = self::clear("edition-missed:{$k}");
                $e['raised'][$k]['open'] = false;
            }
            if ($now - $r['at'] > 2 * 86400) {
                unset($e['raised'][$k]);
            }
        }
        $e['catchups'] = array_filter($e['catchups'], fn ($t) => $now - $t < 2 * 86400);
        $s['editions'] = $e;

        return [$s, $out, $late];
    }

    // ---------------------------------------------------------------------------------------------------------------
    // 4. The feeds

    /**
     * $sources: [key, name, failures (consecutive), last_success (ts|null), created (ts), polled (ts|null)] of the enabled
     * sources. One failing for feed_day minutes: a notice (once, then weekly), cleared silently when it works; many at once
     * (feeds_ratio of those polled in 30 min, at least feeds_min, on two checks in a row): important and spoken.
     */
    public static function feeds(array $s, array $sources, int $now, bool $on = true): array
    {
        $first = ! isset($s['feeds']);
        $f = ($s['feeds'] ?? []) + ['down' => [], 'many' => false, 'hits' => 0];
        $out = [];
        $url = Notify::link('/status');

        // many at once
        $polled = array_filter($sources, fn ($x) => ($x['polled'] ?? 0) >= $now - 1800);
        $failing = array_filter($polled, fn ($x) => $x['failures'] > 0);
        $ratio = $polled ? count($failing) / count($polled) : 0;
        $many = count($failing) >= self::c('feeds_min') && $ratio >= self::c('feeds_ratio');
        $f['hits'] = $many ? $f['hits'] + 1 : 0;
        if (! $f['many'] && $f['hits'] >= 2) {
            $f['many'] = true;
            $out[] = self::cond('feeds-failing', 'important', 'Many feeds are failing at once', ['icon' => 'warning', 'expression' => 'worried',
                'text' => sprintf('%d of the %d feeds polled in the last 30 minutes failed.', count($failing), count($polled)),
                'speak' => 'Many feeds are failing at once. It is probably the network or DNS, not the sources.', 'voice' => 'alert', 'url' => $url]);
        } elseif ($f['many'] && (count($failing) < self::c('feeds_min') / 2 || $ratio < self::c('feeds_ratio') / 2)) {
            $f['many'] = false;
            $out[] = self::clear('feeds-failing');
            $out[] = ['level' => 'notice', 'title' => 'The feeds are working again', 'speak' => 'The feeds are working again.', 'voice' => 'calm',
                'icon' => 'check', 'expression' => 'pleased', 'url' => $url];
        }

        // none polled at all (2026-12-03: a poll run stuck in a fetch during a DNS switch froze polling for 20 hours, and
        // the check above saw 0 failures of 0 polled): important and spoken on the second check in a row. Not while the
        // system is switched off on the admin page (then nothing is meant to poll).
        $stalled = $sources !== [] && $polled === [] && $on;
        $f['stall_hits'] = $stalled ? ($f['stall_hits'] ?? 0) + 1 : 0;
        if (! ($f['stalled'] ?? false) && $f['stall_hits'] >= 2) {
            $f['stalled'] = true;
            $out[] = self::cond('feeds-stalled', 'important', 'No feed has been fetched for half an hour', ['icon' => 'warning', 'expression' => 'worried',
                'text' => 'Not one of the '.count($sources).' feeds was polled in the last 30 minutes: the scheduler\'s feed runs are not finishing.',
                'speak' => 'No feed has been fetched for half an hour. The scheduler may need a restart.', 'voice' => 'alert', 'url' => $url]);
        } elseif (($f['stalled'] ?? false) && ! $stalled) {
            $f['stalled'] = false;
            $out[] = self::clear('feeds-stalled');
            $out[] = ['level' => 'notice', 'title' => 'The feeds are being fetched again', 'speak' => 'The feeds are being fetched again.', 'voice' => 'calm',
                'icon' => 'check', 'expression' => 'pleased', 'url' => $url];
        }

        // one source for a day
        $day = self::c('feed_day') * 60;
        $dayDown = [];
        foreach ($sources as $x) {
            if ($x['failures'] >= 2 && ($x['last_success'] ?? $x['created']) <= $now - $day) {
                $dayDown[$x['key']] = $x;
            }
        }
        $new = array_diff_key($dayDown, $f['down']);
        $summary = $first || count($new) > 3;
        foreach ($new as $k => $x) {
            $f['down'][$k] = $now;
            $out[] = self::cond("feed-down:{$k}", $summary ? 'ambient' : 'notice', "{$x['name']} has failed for a day",
                ['icon' => 'warning', 'expression' => 'annoyed', 'url' => $url]);
        }
        if ($summary && $new) {
            $out[] = ['level' => 'notice', 'title' => count($new).' feed'.(count($new) > 1 ? 's have' : ' has').' failed for a day or more',
                'text' => implode(', ', array_column($new, 'name')), 'icon' => 'warning', 'expression' => 'annoyed', 'url' => $url];
        }
        $still = [];
        foreach ($f['down'] as $k => $told) {
            if (! isset($dayDown[$k])) {
                unset($f['down'][$k]);
                $out[] = self::clear("feed-down:{$k}");   // working again: cleared silently
            } elseif ($now - $told >= self::c('feed_repeat') * 60) {
                $f['down'][$k] = $now;
                $days = intdiv($now - ($dayDown[$k]['last_success'] ?? $dayDown[$k]['created']), 86400);
                $still[] = "{$dayDown[$k]['name']} ({$days} days)";
            }
        }
        if ($still) {
            $out[] = ['level' => 'notice', 'title' => (count($still) === 1 ? explode(' (', $still[0])[0].' is' : count($still).' feeds are').' still failing',
                'text' => implode(', ', $still), 'icon' => 'warning', 'expression' => 'annoyed', 'url' => $url];
        }
        $s['feeds'] = $f;

        return [$s, $out];
    }

    /**
     * Categories with no new headline for unusually long: $times = category => ascending timestamps (stored, last 7 days).
     * Quiet when the silence is longer than twice the category's longest gap in the week (and quiet_floor minutes), for
     * categories with at least quiet_min_items headlines that week. Returns category => [silence, longest gap] in minutes.
     */
    public static function quietCategories(array $times, int $now): array
    {
        $out = [];
        foreach ($times as $cat => $ts) {
            if (count($ts) < self::c('quiet_min_items')) {
                continue;
            }
            $gap = 0;
            for ($i = 1; $i < count($ts); $i++) {
                $gap = max($gap, $ts[$i] - $ts[$i - 1]);
            }
            $silence = $now - end($ts);
            if ($silence > max(self::c('quiet_floor') * 60, 2 * $gap)) {
                $out[$cat] = [intdiv($silence, 60), intdiv($gap, 60)];
            }
        }

        return $out;
    }

    /** A notice (not spoken) per newly quiet category; cleared silently when it speaks again. First run: beads only. */
    public static function quiet(array $s, array $quiet, array $labels): array
    {
        $first = ! isset($s['quiet']);
        $known = $s['quiet'] ?? [];
        $out = [];
        foreach ($quiet as $cat => [$silence, $gap]) {
            if (! isset($known[$cat])) {
                $label = $labels[$cat] ?? ucfirst(str_replace('_', ' ', $cat));
                $out[] = self::cond("category-quiet:{$cat}", $first || ($s['feeds']['many'] ?? false) ? 'ambient' : 'notice',
                    "No new {$label} headlines for ".self::minutes(intdiv($silence, 60) * 60 ?: $silence), ['icon' => 'clock', 'expression' => 'curious',
                        'text' => 'Its longest quiet spell in the week before was '.self::minutes($gap).'. A feed may have changed its format.',
                        'url' => Notify::link('/status')]);
            }
        }
        foreach (array_diff_key($known, $quiet) as $cat => $_) {
            $out[] = self::clear("category-quiet:{$cat}");
        }
        $s['quiet'] = array_map(fn () => true, $quiet);

        return [$s, $out];
    }

    // ---------------------------------------------------------------------------------------------------------------
    // 5. The voice studio

    /** $ok: the studio answered the probe and voicing has not failed voice_speak_failures times in a row. */
    public static function voice(array $s, bool $ok, int $now): array
    {
        $v = ($s['voice'] ?? []) + ['fails' => 0, 'since' => null, 'raised' => false, 'spells' => []];
        $out = [];
        $url = Notify::link('/studio/voices');
        if (! $ok) {
            $v['fails']++;
            $v['since'] ??= $now;
            if (! $v['raised'] && $v['fails'] >= self::c('voice_after')) {
                $v['raised'] = true;
                // not spoken: it is the voice that is missing (a receiver would say it in its backup voice)
                $out[] = self::cond('voice-down', 'important', 'The voice studio is not answering', ['icon' => 'warning',
                    'expression' => 'worried', 'text' => 'Broadcasts cannot be voiced until it is back.', 'url' => $url]);
            }
        } else {
            if ($v['raised']) {
                $v['spells'][] = [$v['since'], $now];
                $out[] = self::clear('voice-down');
                $out[] = ['level' => 'notice', 'title' => 'The voice studio is back', 'text' => 'Down for '.self::minutes(max(1, intdiv($now - $v['since'], 60))).'.',
                    'icon' => 'check', 'expression' => 'pleased', 'url' => $url];
            }
            $v = ['fails' => 0, 'since' => null, 'raised' => false, 'spells' => $v['spells']];
        }
        $v['spells'] = array_values(array_filter($v['spells'], fn ($p) => $p[1] > $now - 3 * 86400));
        $s['voice'] = $v;

        return [$s, $out];
    }

    // ---------------------------------------------------------------------------------------------------------------
    // 6. Official warnings at Here (and the places in health.here_also)

    /** Hurricane or tropical storm (watch or warning), in English or Spanish. */
    public static function tropical(string $text): bool
    {
        return (bool) preg_match('/hurricane|tropical storm|tropical cyclone|huracán|huracan|tormenta tropical|ciclón tropical|ciclon tropical/iu', $text);
    }

    /**
     * $active: Hourly::activeWarnings() for Here and health.here_also, each with place (name), here (bool), text (the line to say),
     * end (the line when it ends), tropical (bool) and spoken (Watches/Escalate already says it aloud as critical).
     * New or upgraded: important and spoken (a tropical storm or hurricane: critical), keyed by the warning's id; ended:
     * a notice, not spoken. The first run only learns what is already out.
     */
    public static function warnings(array $s, array $active, int $now): array
    {
        $w = ($s['warnings'] ?? []) + ['seeded' => false, 'known' => []];
        $out = [];
        if (! $w['seeded']) {
            foreach ($active as $k => $a) {
                $w['known'][$k] = ['id' => $a['id'], 'level' => $a['level'], 'key' => 'warning:'.substr(sha1($a['id']), 0, 12), 'end' => $a['end']];
            }
            $w['seeded'] = true;
            $s['warnings'] = $w;

            return [$s, $out];
        }
        foreach ($active as $k => $a) {
            $old = $w['known'][$k] ?? null;
            if ($old && $a['level'] <= $old['level']) {
                $w['known'][$k]['end'] = $a['end'];

                continue;
            }
            $key = $old['key'] ?? 'warning:'.substr(sha1($a['id']), 0, 12);
            $w['known'][$k] = ['id' => $a['id'], 'level' => $a['level'], 'key' => $key, 'end' => $a['end']];
            $level = $a['spoken'] ? 'ambient' : ($a['tropical'] ? 'critical' : 'important');
            $out[] = self::cond($key, $level, $a['text'], ['icon' => 'warning', 'expression' => 'worried', 'url' => $a['url'] ?? null,
                'text' => $a['detail'] ?? null, 'speak' => $a['spoken'] ? null : $a['text'], 'voice' => 'alert']);
        }
        foreach (array_diff_key($w['known'], $active) as $k => $old) {
            unset($w['known'][$k]);
            $out[] = self::clear($old['key']);
            $out[] = ['level' => 'notice', 'title' => $old['end'], 'icon' => 'check', 'expression' => 'calm'];
        }
        $s['warnings'] = $w;

        return [$s, $out];
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Signs of life written by the rest of the newsroom (cache; survives restarts with the database cache store)

    /** The queue worker is alive (AppServiceProvider: on each loop and each finished job; written at most once a minute). */
    public static function beat(): void
    {
        static $last = 0;
        if (time() - $last >= 60) {
            $last = time();
            Cache::put('health:queue:beat', $last, 86400 * 3);
        }
    }

    /** A model job dropped by Middleware\Fresh: stale | offline | shed. Counted per hour, kept three days. */
    public static function dropped(string $reason): void
    {
        $k = "health:dropped:{$reason}:".gmdate('YmdH', now()->getTimestamp());
        Cache::add($k, 0, 86400 * 3);
        Cache::increment($k);
    }

    /** Jobs dropped per reason in the whole hours from $from to $to. */
    public static function droppedBetween(int $from, int $to): array
    {
        $out = ['stale' => 0, 'offline' => 0, 'shed' => 0];
        for ($h = intdiv($from, 3600) * 3600; $h < $to; $h += 3600) {
            foreach ($out as $r => $n) {
                $out[$r] += (int) Cache::get("health:dropped:{$r}:".gmdate('YmdH', $h), 0);
            }
        }

        return $out;
    }

    /** The voice studio failed (or worked) when asked to speak (Services\Narrator::speak). */
    public static function voiced(bool $ok): void
    {
        if ($ok) {
            Cache::get('health:voice:fails') && Cache::forget('health:voice:fails');
        } else {
            Cache::add('health:voice:fails', 0, 86400);
            Cache::increment('health:voice:fails');
        }
    }
}
