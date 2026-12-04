<?php

namespace App\Watches;

use App\Models\Watch;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * What happens when a watch reaches a level for the first time:
 *  heads_up  shown on Today and the kiosks; pushed only if engine.watches.push_level is heads_up
 *  urgent    pushed to the phone through ntfy (priority high), and the kiosks interrupt, the host's face urgent
 * A watch is pushed once per level, never again for the same level.
 */
class Escalate
{
    public static function maybe(Watch $w): void
    {
        $min = Watch::LEVELS[config('engine.watches.push_level', 'urgent')] ?? 2;
        $already = Watch::LEVELS[$w->notified_level ?? ''] ?? -1;
        if ($w->rank() <= $already) {
            return;
        }
        if ($w->rank() >= $min) {
            self::push($w);
        }
        // the notices: urgent is critical (spoken, until acknowledged), heads-up a notice
        if (in_array($w->level, ['urgent', 'heads_up'], true)) {
            \App\Support\Notify::send(['source' => 'watches', 'level' => $w->level === 'urgent' ? 'critical' : 'notice',
                'title' => $w->title, 'text' => $w->detail ? mb_strimwidth((string) $w->detail, 0, 300, '…') : null,
                'speak' => $w->level === 'urgent' ? 'Urgent: '.rtrim($w->title, '.').'.' : null,
                'icon' => 'warning', 'expression' => $w->level === 'urgent' ? 'worried' : 'curious', 'url' => \App\Support\Notify::link('/watches')]);
        }
        $w->update(['notified_level' => $w->level, 'notified_at' => now()]);
    }

    public static function push(Watch $w): bool
    {
        $url = rtrim((string) config('engine.watches.ntfy_url'), '/');
        $topic = config('engine.watches.ntfy_topic');
        if (! $url || ! $topic) {
            return false;
        }
        try {
            return Http::timeout(10)->withHeaders([
                'Title' => mb_strimwidth(($w->level === 'urgent' ? '⚠ ' : '').$w->title, 0, 200, '…'),
                'Priority' => $w->level === 'urgent' ? 'high' : 'default',
                'Tags' => $w->kind,
                'Click' => rtrim((string) config('app.url'), '/').'/watches',
            ])->withBody(trim(($w->detail ?? '')."\n".($w->why ? 'Why it matters: '.$w->why : '')), 'text/plain')
                ->post("{$url}/{$topic}")->successful();
        } catch (Throwable) {
            return false;
        }
    }
}
