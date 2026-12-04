<?php

namespace App\Support;

use App\Models\Location;

/**
 * Where the newsroom is at home: the home place's time zone, else the pack's (config newsroom.timezone); and how
 * prompts and labels name home. Each name comes from the home place (php artisan locations:add <name> --home), and a
 * pack may word it its own way (config newsroom.home: local, region, country, area, about).
 *
 *   name()     the home place                                   "Lisbon"
 *   local()    the label on local news ("[Lisbon] …")           the pack's, else name()
 *   region()   its region                                       "Lisbon" (the place's region)
 *   country()  its country, in English                          "Portugal"
 *   area()     the area viewers live in ("viewers near …")      local(), region()
 *   about()    where the reader is ("a reader in …")            name(), region(), country()
 */
class Home
{
    private static ?string $tz = null;

    private static ?array $place = null;

    public static function name(): string
    {
        return self::place()['name'] ?: 'home';
    }

    public static function local(): string
    {
        return (string) (config('newsroom.home.local') ?: self::name());
    }

    public static function region(): string
    {
        return (string) (config('newsroom.home.region') ?: self::place()['region']);
    }

    public static function country(): string
    {
        return (string) (config('newsroom.home.country') ?: self::place()['country']);
    }

    public static function area(): string
    {
        return (string) (config('newsroom.home.area') ?: self::join(self::local(), self::region()));
    }

    public static function about(): string
    {
        return (string) (config('newsroom.home.about') ?: self::join(self::name(), self::region(), self::country()));
    }

    /** "a, b, c" without the empty ones or repeats ("Lisbon, Lisbon, Portugal" → "Lisbon, Portugal"). */
    public static function join(string ...$parts): string
    {
        return implode(', ', array_unique(array_filter(array_map('trim', $parts), fn ($p) => $p !== '')));
    }

    /** @return array{name: string, region: string, country: string} */
    private static function place(): array
    {
        if (self::$place === null || app()->runningUnitTests()) {
            try {
                $loc = Location::where('is_home', true)->first(['name', 'region', 'country']);
            } catch (\Throwable) {
                $loc = null;   // no database yet
            }
            $country = (string) ($loc->country ?? '');
            if (preg_match('/^[A-Z]{2}$/', $country) && class_exists(\Locale::class)) {
                $country = \Locale::getDisplayRegion('-'.$country, 'en') ?: $country;
            }
            self::$place = ['name' => (string) ($loc->name ?? ''), 'region' => (string) ($loc->region ?? ''), 'country' => $country];
        }

        return self::$place;
    }

    /** A schedule entry's zone: 'home' is the newsroom's own (config engine.schedule), anything else as given. */
    public static function zone(?string $tz): string
    {
        return $tz === null ? 'UTC' : ($tz === 'home' ? self::tz() : $tz);
    }

    public static function tz(): string
    {
        if (self::$tz === null || app()->runningUnitTests()) {
            try {
                self::$tz = Location::where('is_home', true)->value('timezone') ?: null;
            } catch (\Throwable) {
                self::$tz = null;   // no database yet (install, config:cache)
            }
            self::$tz ??= (string) config('newsroom.timezone', 'UTC');
        }

        return self::$tz;
    }
}
