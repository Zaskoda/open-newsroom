<?php

namespace App\Support;

/**
 * The order a show visits its places in, as a sensible trip (docs/SHOWS.md, "The route"): the owner found the old
 * orders (nearest-to-home first; west to east) jumped about. Pure and deterministic, so a test can pin it.
 *
 * Two levels, so places in the same region stay together (the Colorado ski areas one after another, never Colorado,
 * Washington, Colorado):
 *   1. the regions (country + region) are ordered as a trip between their centres, starting with the start's region;
 *   2. inside each region the places are ordered as a trip starting at the place nearest where the last region ended
 *      (the start itself in its own region).
 * Each trip: nearest neighbour by great-circle distance, then 2-opt (reverse a stretch whenever that shortens the
 * path) until nothing improves. An open path: the start is fixed, the end is free. Ties go to the earlier point.
 *
 *   Trip::order($points, $startKey)   $points: [['key' => any, 'lat', 'lon', 'group' => region|null], …]
 */
class Trip
{
    /** Points in trip order (the start first; null start: the first point given). */
    public static function order(array $points, mixed $startKey = null): array
    {
        $points = array_values($points);
        if (count($points) < 2) {
            return $points;
        }
        $start = $startKey === null ? 0 : (array_search($startKey, array_column($points, 'key'), true) ?: 0);
        $groups = [];
        foreach ($points as $i => $p) {
            $groups[(string) ($p['group'] ?? "#{$i}")][] = $p;
        }
        $first = (string) ($points[$start]['group'] ?? "#{$start}");
        // 1. the regions, by their centres
        $centres = [];
        foreach ($groups as $g => $ps) {
            $centres[] = ['key' => $g, 'lat' => array_sum(array_column($ps, 'lat')) / count($ps), 'lon' => self::meanLon(array_column($ps, 'lon'))];
        }
        $regions = self::trip($centres, array_search($first, array_column($centres, 'key'), true));
        // 2. inside each region, from where the trip is
        $out = [];
        $at = $points[$start];
        foreach ($regions as $r) {
            $ps = $groups[$r['key']];
            $i = $r['key'] === $first ? array_search($at['key'], array_column($ps, 'key'), true) : self::nearest($ps, $at);
            $out = [...$out, ...self::trip($ps, (int) $i)];
            $at = end($out);
        }

        return $out;
    }

    /** Total length of a path (km). */
    public static function length(array $ps): float
    {
        $km = 0.0;
        for ($i = 1; $i < count($ps); $i++) {
            $km += self::d($ps[$i - 1], $ps[$i]);
        }

        return $km;
    }

    /** One open path from $start: nearest neighbour, then 2-opt. */
    private static function trip(array $ps, int $start): array
    {
        $ps = array_values($ps);
        $n = count($ps);
        if ($n < 3) {
            return $start === 0 ? $ps : array_reverse($ps);
        }
        $left = $ps;
        $path = [$left[$start]];
        unset($left[$start]);
        while ($left) {
            $next = self::nearest($left, end($path));
            $path[] = $left[$next];
            unset($left[$next]);
        }
        // 2-opt on an open path: reversing path[i..j] swaps the edges (i-1, i) and (j, j+1) for (i-1, j) and (i, j+1);
        // at the free end there is no edge after j
        for ($round = 0, $better = true; $better && $round < 50; $round++) {
            $better = false;
            for ($i = 1; $i < $n - 1; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $before = self::d($path[$i - 1], $path[$i]) + ($j + 1 < $n ? self::d($path[$j], $path[$j + 1]) : 0);
                    $after = self::d($path[$i - 1], $path[$j]) + ($j + 1 < $n ? self::d($path[$i], $path[$j + 1]) : 0);
                    if ($after < $before - 1e-6) {
                        array_splice($path, $i, $j - $i + 1, array_reverse(array_slice($path, $i, $j - $i + 1)));
                        $better = true;
                    }
                }
            }
        }

        return $path;
    }

    /** The index (key of $ps) of the point nearest $p; the first on a tie. */
    private static function nearest(array $ps, array $p): int|string
    {
        $best = null;
        $bestD = INF;
        foreach ($ps as $k => $q) {
            $d = self::d($p, $q);
            if ($d < $bestD - 1e-9) {
                [$best, $bestD] = [$k, $d];
            }
        }

        return $best;
    }

    private static function d(array $a, array $b): float
    {
        return Geo::km((float) $a['lat'], (float) $a['lon'], (float) $b['lat'], (float) $b['lon']);
    }

    /** The mean of longitudes, across the date line too. */
    private static function meanLon(array $lons): float
    {
        $x = $y = 0.0;
        foreach ($lons as $l) {
            $x += cos(deg2rad($l));
            $y += sin(deg2rad($l));
        }

        return rad2deg(atan2($y, $x));
    }
}
