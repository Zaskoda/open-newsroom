<?php

namespace App\Support;

use App\Models\Source;

/**
 * What KIND of source something is, which decides how the newsroom treats it:
 *
 *   firsthand        the actor speaking for itself (governments, the UN/WHO, projects' releases and blogs)  full treatment
 *   reporting        journalism (outlets doing their own reporting)                                           full treatment
 *   curated          checked, sourced digests (Wikipedia Current events, editor newsletters)                  full treatment
 *   aggregator       links to others' reporting (Google News searches, link sites)                           signal: echo
 *   meta_aggregator  an aggregator of aggregators (Upstract)                                                 signal: echo
 *   social           what people share, vote on and discuss (Hacker News, Bluesky, Nostr, forums)            signal: sharing
 *   attention        searches, page views, bets                                                              signal: numbers
 *   data             measurements and official data feeds (quakes, weather, markets, status pages)           data
 *
 * "Full treatment" = read word for word (fact cards), can start a story, counts as an outlet. Signal sources
 * show what's spreading but never start stories or count as outlets. Roles default from the category; the
 * exceptions are listed here or as 'role' on a source in config/engine.php.
 */
class Sources
{
    /** @var array<string, array>|null the list in force, memoised for a minute (queue workers live long) */
    private static ?array $all = null;

    private static int $at = 0;

    /**
     * Every source in force: key => definition (class, name, category, poll_minutes, url, …). The pack's list
     * (config engine.sources, from packs/<name>/sources.php) is the base; the owner's changes in the `sources`
     * table go over it: origin 'user' adds a source or replaces a pack one, 'removed' takes a pack one away.
     * Whether a source is switched on is the table's `enabled`, as before.
     */
    public static function all(): array
    {
        if (self::$all !== null && time() - self::$at < 60 && ! app()->runningUnitTests()) {
            return self::$all;
        }
        $all = (array) config('engine.sources', []);
        try {
            foreach (Source::whereIn('origin', ['user', 'removed'])->get(['key', 'origin', 'definition']) as $row) {
                if ($row->origin === 'removed') {
                    unset($all[$row->key]);
                } elseif (is_array($d = json_decode((string) $row->definition, true)) && isset($d['class'], $d['name'], $d['category'])) {
                    $all[$row->key] = $d + ['poll_minutes' => 60];
                }
            }
        } catch (\Throwable) {
            // no table yet (a fresh install before migrating): the pack's list
        }
        self::$at = time();

        return self::$all = $all;
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** After a change to the table (the sources:* commands, later the admin page). */
    public static function flush(): void
    {
        self::$all = null;
    }

    public const FULL = ['firsthand', 'reporting', 'curated'];

    public const ECHO = ['aggregator', 'meta_aggregator'];

    private const BY_CATEGORY = ['news' => 'reporting', 'local' => 'reporting', 'cyber' => 'reporting', 'tech' => 'reporting',
        'interests' => 'reporting', 'cyber_products' => 'reporting', 'official' => 'firsthand', 'aggregator' => 'meta_aggregator',
        'web' => 'aggregator', 'attention' => 'attention'];

    public const LABELS = ['firsthand' => 'Firsthand', 'reporting' => 'Reporting', 'curated' => 'Curated', 'aggregator' => 'Aggregator',
        'meta_aggregator' => 'Aggregator of aggregators', 'social' => 'Social', 'attention' => 'Attention', 'data' => 'Data',
        'preprint' => 'Preprint (not peer-reviewed)'];

    public static function role(string $key): string
    {
        $s = self::get($key);

        return $s['role'] ?? self::BY_CATEGORY[$s['category'] ?? ''] ?? 'data';   // a source's own role, else its category's
    }

    /** Source keys with one of these roles (and, optionally, one of these categories). */
    public static function keys(array $roles, ?array $categories = null): array
    {
        return array_keys(array_filter(self::all(), fn ($s, $k) => in_array(self::role($k), $roles, true)
            && ($categories === null || in_array($s['category'], $categories, true)), ARRAY_FILTER_USE_BOTH));
    }

    public static function full(string $key): bool
    {
        return in_array(self::role($key), self::FULL, true);
    }
}
