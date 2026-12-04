<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * A feed's date, read in the feed's own time zone when the date does not say one.
 *
 * Most feeds write an offset ("19:45 +0800", "GMT", "Z") and those are exact. A few write a bare local time or only a
 * day ("2026-11-30"); read as UTC, those would be hours off. A source can name its zone (`timezone` in its config);
 * a local outlet's zone is the natural default (a city paper writes its city's time).
 */
class FeedDate
{
    /** An explicit zone at the end of the date: Z, +08:00, +0800, GMT, UTC, EST… */
    private const ZONE = '/(Z|[+-]\d{2}:?\d{2}|\b(GMT|UTC|UT|[A-Z]{2,4}T)\b)\s*$/i';

    public static function parse(?string $raw, ?string $tz = null): ?Carbon
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match(self::ZONE, $raw)) {
            return Carbon::parse($raw);
        }

        return Carbon::parse($raw, $tz ?: 'UTC');
    }

    /** The zone a source's bare dates are in: its own setting, else UTC. */
    public static function zoneOf(array $source): ?string
    {
        return $source['timezone'] ?? null;
    }
}
