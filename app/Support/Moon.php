<?php

namespace App\Support;

/** Moon phase from the date (same maths as resources/js/lib/moon.ts). */
class Moon
{
    private const SYNODIC = 29.530588853;

    private const NAMES = [[1.84566, 'new moon'], [5.53699, 'waxing crescent'], [9.22831, 'first quarter'], [12.91963, 'waxing gibbous'],
        [16.61096, 'full moon'], [20.30228, 'waning gibbous'], [23.99361, 'last quarter'], [27.68493, 'waning crescent'], [29.6, 'new moon']];

    /** @return array{age: float, illumination: float, waxing: bool, name: string, next_full: int, next_new: int} timestamps in seconds */
    public static function phase(?int $at = null): array
    {
        $at ??= time();
        $ref = gmmktime(18, 14, 0, 1, 6, 2000) / 86400;
        $age = fmod(fmod($at / 86400 - $ref, self::SYNODIC) + self::SYNODIC, self::SYNODIC);
        $half = self::SYNODIC / 2;
        $name = 'new moon';
        foreach (self::NAMES as [$limit, $n]) {
            if ($age < $limit) {
                $name = $n;
                break;
            }
        }

        return [
            'age' => $age, 'illumination' => (1 - cos(2 * M_PI * $age / self::SYNODIC)) / 2, 'waxing' => $age < $half, 'name' => $name,
            'next_full' => (int) ($at + ($age < $half ? $half - $age : self::SYNODIC - $age + $half) * 86400),
            'next_new' => (int) ($at + (self::SYNODIC - $age) * 86400),
        ];
    }
}
