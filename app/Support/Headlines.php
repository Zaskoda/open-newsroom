<?php

namespace App\Support;

use Illuminate\Support\Collection;

/** Small helpers for working with headline text. */
class Headlines
{
    /** Rough "same story" test: share at least 45% of their meaningful words. */
    public static function similar(string $a, string $b): bool
    {
        $words = fn ($s) => collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s)))
            ->filter(fn ($w) => mb_strlen($w) >= 4)->unique();
        [$x, $y] = [$words($a), $words($b)];
        if ($x->isEmpty() || $y->isEmpty()) {
            return false;
        }

        return $x->intersect($y)->count() / min($x->count(), $y->count()) >= 0.45;
    }

    /** Drop near-duplicates of an earlier item (same story, different outlet). */
    public static function dedupe(Collection $titles): Collection
    {
        $kept = collect();
        foreach ($titles as $t) {
            if (! $kept->contains(fn ($k) => self::similar($k, $t))) {
                $kept->push($t);
            }
        }

        return $kept->values();
    }
}
