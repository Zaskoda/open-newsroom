<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Location;
use App\Models\Point;
use Illuminate\Support\Collection;

/** Distances, and "what is near here?" over both stores: events (things that happen) and points (things that stay put). */
class Geo
{
    public static function km(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = M_PI / 180;
        $a = sin(($lat2 - $lat1) * $r / 2) ** 2 + cos($lat1 * $r) * cos($lat2 * $r) * sin(($lon2 - $lon1) * $r / 2) ** 2;

        return 6371 * 2 * asin(min(1, sqrt($a)));
    }

    /** Compass direction from A to B ("NE"). */
    public static function bearing(float $lat1, float $lon1, float $lat2, float $lon2): string
    {
        $r = M_PI / 180;
        $y = sin(($lon2 - $lon1) * $r) * cos($lat2 * $r);
        $x = cos($lat1 * $r) * sin($lat2 * $r) - sin($lat1 * $r) * cos($lat2 * $r) * cos(($lon2 - $lon1) * $r);
        $deg = fmod(atan2($y, $x) / $r + 360, 360);

        return ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'][(int) round($deg / 45) % 8];
    }

    /** Latitude/longitude box around a point, for a cheap indexed pre-filter before the exact distance. */
    private static function box(float $lat, float $lon, float $km): array
    {
        $dLat = $km / 111.0;
        $dLon = $km / max(1.0, 111.0 * cos(deg2rad($lat)));

        return [$lat - $dLat, $lat + $dLat, $lon - $dLon, $lon + $dLon];
    }

    /**
     * Events within $km of a spot in the last $hours (optionally of some kinds), nearest first,
     * each with ->km and ->dir (direction from the spot).
     */
    public static function events(float $lat, float $lon, float $km, int $hours = 72, ?array $kinds = null): Collection
    {
        [$a, $b, $c, $d] = self::box($lat, $lon, $km);

        return Event::whereBetween('latitude', [$a, $b])->whereBetween('longitude', [$c, $d])
            ->where('occurred_at', '>=', now()->subHours($hours))
            ->when($kinds, fn ($q) => $q->whereIn('kind', $kinds))->get()
            ->each(fn ($e) => [$e->km = self::km($lat, $lon, (float) $e->latitude, (float) $e->longitude), $e->dir = self::bearing($lat, $lon, (float) $e->latitude, (float) $e->longitude)])
            ->filter(fn ($e) => $e->km <= $km)->sortBy('km')->values();
    }

    /** Points (buoys, nodes, airports…) within $km, nearest first. */
    public static function points(float $lat, float $lon, float $km, ?array $kinds = null): Collection
    {
        [$a, $b, $c, $d] = self::box($lat, $lon, $km);

        return Point::whereBetween('latitude', [$a, $b])->whereBetween('longitude', [$c, $d])
            ->when($kinds, fn ($q) => $q->whereIn('kind', $kinds))->get()
            ->each(fn ($p) => [$p->km = self::km($lat, $lon, $p->latitude, $p->longitude), $p->dir = self::bearing($lat, $lon, $p->latitude, $p->longitude)])
            ->filter(fn ($p) => $p->km <= $km)->sortBy('km')->values();
    }

    /** The watched place (Here + Regulars) nearest a spot, with its distance: [Location, km] or null. */
    public static function nearestPlace(float $lat, float $lon, ?callable $filter = null): ?array
    {
        $best = null;
        foreach (Location::watched()->get() as $loc) {
            if ($filter && ! $filter($loc)) {
                continue;
            }
            $km = self::km($lat, $lon, $loc->latitude, $loc->longitude);
            if (! $best || $km < $best[1]) {
                $best = [$loc, $km];
            }
        }

        return $best;
    }
}
