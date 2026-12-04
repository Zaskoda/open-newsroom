<?php

namespace App\Support;

/**
 * The newsroom pack (packs/<name>/pack.php): the values that make an engine one particular newsroom. Loaded once, when
 * the app starts, over the config files: a keyed array merges into the config of the same key, a list replaces it.
 */
class Pack
{
    public static function path(string $file = ''): string
    {
        return base_path('packs/'.config('newsroom.pack').($file !== '' ? '/'.ltrim($file, '/') : ''));
    }

    /** Overlay the pack on the config. Safe to run twice (a cached config already holds the pack's values). */
    public static function load(): void
    {
        $file = self::path('pack.php');
        // a cached config (php artisan config:cache) already holds the pack, read when it was cached; reading it again
        // now would put env() values from the pack file back as null (.env is not loaded when the config is cached)
        if (app()->configurationIsCached()) {
            return;
        }
        foreach (is_file($file) ? (array) require $file : [] as $key => $values) {
            config()->set($key, self::merge(config($key, []), $values));
        }
        // show titles and series carry the newsroom's name: "{newsroom} News" is "Open Newsroom News"
        config()->set('shows', self::named((array) config('shows', []), (string) config('newsroom.name', 'Open Newsroom')));
    }

    /** Every "{newsroom}" in the strings of $values, as $name. */
    public static function named(array $values, string $name): array
    {
        array_walk_recursive($values, function (&$v) use ($name) {
            if (is_string($v)) {
                $v = str_replace('{newsroom}', $name, $v);
            }
        });

        return $values;
    }

    public static function merge(mixed $base, mixed $over): mixed
    {
        if (! is_array($base) || ! is_array($over) || array_is_list($over)) {
            return $over;
        }
        foreach ($over as $k => $v) {
            $base[$k] = array_key_exists($k, $base) ? self::merge($base[$k], $v) : $v;
        }

        return $base;
    }
}
