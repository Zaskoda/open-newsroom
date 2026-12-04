<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The reader's "topics of interest" (edited on the admin page). Qwen gives these extra weight:
 * headlines that match are marked ★ and need a lower bar, market/search signals that match use
 * lower thresholds, and the daily notes get a "Your topics" section.
 * Matching ignores case and accents ("bogota" matches "Bogotá") and respects word boundaries.
 */
class Topics
{
    /** The pack's starting topics (config newsroom.topics), until the owner saves their own. */
    public static function defaults(): array
    {
        return array_values((array) config('newsroom.topics', []));
    }

    public static function all(): array
    {
        return Setting::get('topics_of_interest', self::defaults());
    }

    /**
     * Accepts "a, b, c" or one per line. Saves them alphabetically (ignoring case and accents), with duplicates
     * merged: "Bogotá", "bogota" and "BOGOTA" are one topic (the first spelling typed is kept).
     * Returns ['list' => saved, 'merged' => [[dropped, kept]…], 'skipped' => [too long or over the limit]].
     */
    public static function save(string $input): array
    {
        $kept = [];
        $merged = [];
        $skipped = [];
        foreach (preg_split('/[,\n]+/', $input) as $t) {
            $t = trim(preg_replace('/\s+/', ' ', $t));
            if ($t === '') {
                continue;
            }
            if (mb_strlen($t) > 60) {
                $skipped[] = $t;

                continue;
            }
            $k = self::norm($t);
            if (isset($kept[$k])) {
                $merged[] = [$t, $kept[$k]];

                continue;
            }
            $kept[$k] = $t;
        }
        ksort($kept, SORT_STRING);   // keys are lower-case, accent-free: true alphabetical order
        $list = array_values($kept);
        if (count($list) > 60) {
            $skipped = array_merge($skipped, array_slice($list, 60));
            $list = array_slice($list, 0, 60);
        }
        Setting::put('topics_of_interest', $list);

        return ['list' => $list, 'merged' => $merged, 'skipped' => $skipped];
    }

    /** Topics that appear in $text. */
    public static function matches(string $text): array
    {
        $hay = self::norm($text);

        return array_values(array_filter(self::all(), fn ($t) =>
            preg_match('/(?<![\p{L}\p{N}])'.preg_quote(self::norm($t), '/').'(?![\p{L}\p{N}])/u', $hay)));
    }

    public static function promptLine(): string
    {
        return implode(', ', self::all());
    }

    private static function norm(string $s): string
    {
        $s = \Normalizer::normalize(mb_strtolower($s), \Normalizer::FORM_D);

        return preg_replace('/\p{Mn}+/u', '', $s);   // strip accents
    }
}
