<?php

namespace App\Support;

/**
 * Lunar eclipses, computed with the method in Jean Meeus, "Astronomical Algorithms" (ch. 54):
 * for each full moon near a lunar node, the eclipse's gamma and magnitudes give its type.
 * Accurate to a few minutes — plenty for "total lunar eclipse on the night of March 3".
 */
class LunarEclipses
{
    /** @return array<int, array{at: int, type: string, umbral: float, penumbral: float}> eclipses between two unix times */
    public static function between(int $from, int $to): array
    {
        $out = [];
        $year = 2000 + ($from / 86400 - 10957) / 365.25;
        $k = floor(($year - 2000) * 12.3685) - 1 + 0.5;   // full moons are k + 0.5
        for ($i = 0; $i < 200; $i++, $k++) {
            $e = self::at($k);
            if ($e === null) {
                continue;
            }
            if ($e['at'] > $to) {
                break;
            }
            if ($e['at'] >= $from) {
                $out[] = $e;
            }
        }

        return $out;
    }

    private static function at(float $k): ?array
    {
        $r = M_PI / 180;
        $T = $k / 1236.85;
        $jde = 2451550.09766 + 29.530588861 * $k + 0.00015437 * $T ** 2 - 0.000000150 * $T ** 3 + 0.00000000073 * $T ** 4;
        $M = (2.5534 + 29.10535670 * $k - 0.0000014 * $T ** 2 - 0.00000011 * $T ** 3) * $r;
        $Mp = (201.5643 + 385.81693528 * $k + 0.0107582 * $T ** 2 + 0.00001238 * $T ** 3 - 0.000000058 * $T ** 4) * $r;
        $F = (160.7108 + 390.67050284 * $k - 0.0016118 * $T ** 2 - 0.00000227 * $T ** 3 + 0.000000011 * $T ** 4) * $r;
        $Om = (124.7746 - 1.56375588 * $k + 0.0020672 * $T ** 2 + 0.00000215 * $T ** 3) * $r;
        if (abs(sin($F)) > 0.36) {
            return null;   // too far from a node: no eclipse
        }
        $E = 1 - 0.002516 * $T - 0.0000074 * $T ** 2;
        $F1 = $F - 0.02665 * $r * sin($Om);
        $A1 = (299.77 + 0.107408 * $k - 0.009173 * $T ** 2) * $r;
        $jde += -0.4065 * sin($Mp) + 0.1727 * $E * sin($M) + 0.0161 * sin(2 * $Mp) - 0.0097 * sin(2 * $F1)
            + 0.0073 * $E * sin($Mp - $M) - 0.0050 * $E * sin($Mp + $M) - 0.0023 * sin($Mp - 2 * $F1)
            + 0.0021 * $E * sin(2 * $M) + 0.0012 * sin($Mp + 2 * $F1) + 0.0006 * $E * sin(2 * $Mp + $M)
            - 0.0004 * sin(3 * $Mp) - 0.0003 * $E * sin($M + 2 * $F1) + 0.0003 * sin($A1)
            - 0.0002 * $E * sin($M - 2 * $F1) - 0.0002 * $E * sin(2 * $Mp - $M) - 0.0002 * sin($Om);
        $P = 0.2070 * $E * sin($M) + 0.0024 * $E * sin(2 * $M) - 0.0392 * sin($Mp) + 0.0116 * sin(2 * $Mp)
            - 0.0073 * $E * sin($Mp + $M) + 0.0067 * $E * sin($Mp - $M) + 0.0118 * sin(2 * $F1);
        $Q = 5.2207 - 0.0048 * $E * cos($M) + 0.0020 * $E * cos(2 * $M) - 0.3299 * cos($Mp)
            - 0.0060 * $E * cos($Mp + $M) + 0.0041 * $E * cos($Mp - $M);
        $W = abs(cos($F1));
        $gamma = ($P * cos($F1) + $Q * sin($F1)) * (1 - 0.0048 * $W);
        $u = 0.0059 + 0.0046 * $E * cos($M) - 0.0182 * cos($Mp) + 0.0004 * cos(2 * $Mp) - 0.0005 * cos($M + $Mp);
        $pen = (1.5573 + $u - abs($gamma)) / 0.5450;
        $umb = (1.0128 - $u - abs($gamma)) / 0.5450;
        if ($pen <= 0) {
            return null;
        }
        $type = $umb >= 1 ? 'total' : ($umb > 0 ? 'partial' : 'penumbral');
        $unix = (int) round(($jde - 2440587.5) * 86400 - 69);   // JDE → UTC (ΔT ≈ 69 s)

        return ['at' => $unix, 'type' => $type, 'umbral' => round($umb, 3), 'penumbral' => round($pen, 3)];
    }
}
