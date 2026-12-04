<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Notices to whatever listens (config newsroom.notify: a webhook): a new edition, a show that failed, urgent and
 * heads-up watches, what the analyst is working on. Fire and forget: a second at most, and never an error for the
 * newsroom if the listener is down.
 */
class Notify
{
    /**
     * A notice: source, level (ambient | notice | important | urgent), kind and key (a lasting condition), title, text,
     * speak (a line to say aloud), voice, icon, expression, ttl, clear, and url: the newsroom page that helps (self::link()).
     */
    public static function send(array $m): void
    {
        $url = (string) config('newsroom.notify.url');
        if (! $url) {
            return;
        }
        try {
            // a notice's voice is a meaning (alert: something is wrong; calm: it is fine again); the pack may map it to
            // its receiver's own voice names (newsroom.notify.voices)
            if (isset($m['voice'])) {
                $m['voice'] = config('newsroom.notify.voices', [])[$m['voice']] ?? $m['voice'];
            }
            Http::timeout(2)->connectTimeout(1)->withToken((string) config('newsroom.notify.token'))
                ->post($url, ['source' => config('newsroom.notify.source', 'newsroom')] + $m);
        } catch (Throwable) {
        }
    }

    /** A newsroom page's full address for a notice's `url` ('/monitor' → https://news.example/monitor), from APP_URL. */
    public static function link(string $path): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }

    /**
     * A show's production (when an episode starts and when it is done):
     * started (a notice, spoken once), ready (a notice; the news has its own "important" ta-da in ProduceBroadcast),
     * failed (important, worried: someone should look).
     */
    public static function started(string $what): void
    {
        self::send(['source' => 'shows', 'level' => 'notice', 'icon' => 'hourglass', 'expression' => 'thinking',
            'title' => "Production has started: {$what}", 'speak' => "Production has started on {$what}.", 'voice' => 'alert']);
    }

    public static function ready(string $what, bool $aloud = true, ?string $text = null): void
    {
        self::send(['source' => 'shows', 'level' => 'notice', 'icon' => 'tv', 'expression' => 'pleased', 'title' => "{$what} is ready",
            'text' => $text, 'url' => self::link('/shows'), 'speak' => $aloud ? "{$what} is ready." : null, 'voice' => 'calm']);
    }

    public static function failed(string $what, string $why): void
    {
        self::send(['source' => 'shows', 'level' => 'important', 'icon' => 'cross', 'expression' => 'worried', 'title' => "{$what} failed",
            'text' => mb_substr($why, 0, 200), 'url' => self::link('/shows'), 'speak' => "{$what} failed to produce.", 'voice' => 'alert']);
    }

    /**
     * What the analyst (the model worker) is working on, as a lasting condition, or nothing when it rests. Sent only
     * when it changes, at most every 15 s, so a busy job doesn't flood the listener.
     */
    public static function analyst(?string $doing): void
    {
        $doing = $doing ? mb_strimwidth($doing, 0, 90, '…') : null;
        $last = Cache::get('notify:analyst');
        if ($doing === $last || ($doing && $last && Cache::has('notify:analyst:recent'))) {
            return;
        }
        Cache::put('notify:analyst', $doing, 3600);
        Cache::put('notify:analyst:recent', 1, 15);
        $key = (string) config('newsroom.notify.analyst_key', 'analyst');
        self::send($doing ? ['kind' => 'condition', 'key' => $key, 'level' => 'ambient', 'title' => $doing, 'ttl' => 1800]
            : ['kind' => 'condition', 'key' => $key, 'clear' => true]);
    }
}
