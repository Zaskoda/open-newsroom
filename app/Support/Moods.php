<?php

namespace App\Support;

use App\Models\Story;

/**
 * The reporters' moods (resources/js/components/reporter/moods.js): there is no neutral face, and every line
 * a reporter reads has a mood. Chosen at three levels, in this order of trust:
 *
 *   1. the story's own mood (Story::mood, set by the analyst when it writes the story; see WriteStories);
 *   2. the story's kind and state (breaking → urgent, crime → stern, science → curious…);
 *   3. standout words in each SENTENCE, so the face moves through a line: "killed" turns her grave, "a record"
 *      excites her, "claims" makes her skeptical. A sentence only moves her to a heavier mood than the line's,
 *      or to a light one when the line itself is light: amused on a story with victims is the worst mistake.
 *
 * Also the small gestures for a line (emphasis on numbers, a nod on confirmation, a shake on a denial), and the
 * clothes tags (live, rain, cold) from data we trust, never guessed from headlines.
 */
class Moods
{
    public const ALL = ['level', 'warm', 'amused', 'excited', 'curious', 'surprised', 'concerned', 'skeptical', 'stern', 'grave', 'urgent'];

    /** Heavier = higher. When two could apply, the heavier wins. */
    public const WEIGHT = ['amused' => 0, 'warm' => 1, 'excited' => 2, 'curious' => 3, 'level' => 4, 'surprised' => 5, 'skeptical' => 6,
        'concerned' => 7, 'stern' => 8, 'urgent' => 9, 'grave' => 10];

    /** The moods that must never meet a light one (the kit switches off playful gestures for them too). */
    private const HEAVY = ['grave', 'stern', 'concerned', 'urgent'];

    /** Standout words → mood, heaviest first (the first match in a sentence wins). */
    private const WORDS = [
        'grave' => '/\b(kill(s|ed|ing)?|dead|deaths?|died|dies|dying|massacre|genocide|bodies|victims?|casualt(y|ies)|fatal(ly|ities)?|murder(s|ed)?|famine|atrocit(y|ies)|war\b|bomb(ing|ed|s)?|airstrikes?|strikes? on|hostages?|executions?|wounded|injured)/i',
        'urgent' => '/\b(breaking|just in|under way|underway|evacuat(e|ion|ing)|emergency|developing)/i',
        'stern' => '/\b(convicted|guilty|charged|indicted|sentenced|court|ruling|ruled|judge|jury|fraud|corruption|arrested|detained|sanctions?|investigat(ion|ed|ing)|probe|accused|violat(ed|ion|ions)|expels?|expelled|illegal|smuggl)/i',
        'concerned' => '/\b(warnings?|alert|risk|threat(en)?s?|fears?|worr(y|ies|ied)|shortages?|outbreak|ebola|disease|inflation|rising prices|flood(s|ing)?|drought|heat ?wave|bleaching|storms?|surge in|crisis|unstable|contamination|toxic|danger(ous)?|poor air|unhealthy)/i',
        'skeptical' => '/\b(claims?|claimed|alleg(ed|es|ation|ations)|unproven|disputed|says? (it|they)|denie[sd]|insists?|bets?|bettors|odds|rumou?rs?|unverified|according to|spin)/i',
        'surprised' => '/\b(unexpected(ly)?|surprise|surprising(ly)?|upset|stunn(ed|ing)|twist|suddenly|sudden|first time in|out of nowhere|shock)/i',
        'excited' => '/\b(record|wins?|won|victory|breakthrough|launch(es|ed)?|historic|first ever|first mother|crowned|milestone|approv(ed|es)|rescued all|celebrat(e|es|ed|ion))/i',
        'curious' => '/\b(scientists?|study|research(ers)?|discover(y|ed|ies)|telescope|asteroid|satellites?|space|planet|species|why|how|mystery|explain|aurora|solar)/i',
        'warm' => '/\b(community|families|volunteers?|helps?|helped|recover(y|ed|ing)|reunit(ed|e)|donat(e|ed|ion)|holiday|thanksgiving|christmas|festival|welcome|celebrates? (her|his|their))/i',
        'amused' => '/\b(odd|quirky|funny|bizarre|curious case|beauty queen|pageant|meme|viral)/i',
    ];

    /** The mood of a story: its saved mood, or one from its kind, state and words. */
    public static function forStory(Story $s): string
    {
        if ($s->mood && in_array($s->mood, self::ALL, true)) {
            return $s->mood;
        }
        if ($s->status === 'breaking') {
            return 'urgent';
        }
        $text = $s->title.' '.implode(' ', $s->known ?? []);
        $byKind = match ($s->kind) {
            'conflict', 'disaster' => 'grave',
            'crime' => 'stern',
            'health', 'climate' => 'concerned',
            'science', 'tech' => 'curious',
            'cyber' => 'concerned',
            'economy' => 'level',
            'culture', 'society', 'local' => 'warm',
            'politics' => 'stern',
            default => 'level',
        };
        $byWords = self::fromWords($text);

        return self::heavier($byKind, $byWords, light: ! in_array($byKind, self::HEAVY, true));
    }

    /** The mood of any text with no story behind it (the weather, a market wrap, a note). */
    public static function forText(string $text, string $fallback): string
    {
        return self::heavier($fallback, self::fromWords($text), light: ! in_array($fallback, self::HEAVY, true));
    }

    /**
     * The moods a line moves through, as [[fraction of the line, mood], …], one per sentence (merged when equal).
     * Each sentence starts from the line's mood and may move heavier; on a light line it may also move lighter.
     */
    public static function beats(string $text, string $base): array
    {
        $sentences = self::sentences($text);
        $total = max(1, mb_strlen($text));
        $pos = 0;
        $out = [];
        foreach ($sentences as $s) {
            $mood = self::heavier($base, self::fromWords($s), light: ! in_array($base, self::HEAVY, true));
            if (! $out || end($out)[1] !== $mood) {
                $out[] = [round($pos / $total, 3), $mood];
            }
            $pos += mb_strlen($s);
        }

        return $out ?: [[0, $base]];
    }

    /** Beats for a line made of parts that each carry their own mood (the anchor's headlines). */
    public static function beatsOf(array $parts): array
    {
        $total = max(1, array_sum(array_map(fn ($p) => mb_strlen($p[0]) + 1, $parts)));
        $pos = 0;
        $out = [];
        foreach ($parts as [$text, $mood]) {
            if (! $out || end($out)[1] !== $mood) {
                $out[] = [round($pos / $total, 3), $mood];
            }
            $pos += mb_strlen($text) + 1;
        }

        return $out;
    }

    /**
     * Small gestures over the mood, as [[fraction, name], …]: emphasize on a sentence with a number, nod on a
     * confirmation, shake on a denial. None of the light ones on a heavy line. At most one per sentence.
     */
    public static function gestures(string $text, string $base): array
    {
        $out = [];
        $pos = 0;
        $total = max(1, mb_strlen($text));
        foreach (self::sentences($text) as $s) {
            $at = round(($pos + mb_strlen($s) * 0.45) / $total, 3);
            $g = match (true) {
                (bool) preg_match('/\b(denie[sd]|rejects?|rules? out|not true|no evidence|acquitted)\b/i', $s) => 'shake',
                (bool) preg_match('/\b(confirm(s|ed)?|agreed|approved|says it will|will)\b/i', $s) && ! in_array($base, self::HEAVY, true) => 'nod',
                (bool) preg_match('/\d/', $s) => 'emphasize',
                default => null,
            };
            if ($g) {
                $out[] = [$at, $g];
            }
            $pos += mb_strlen($s);
        }

        return $out;
    }

    /** Clothes tags from data we trust: 'live' for a breaking story. Weather tags come from the forecast. */
    public static function tagsForStory(Story $s): array
    {
        return $s->status === 'breaking' ? ['live'] : [];
    }

    /** Weather tags from the forecast itself: rain (40%+ chance or a rain code), cold (a low under 8 °C). */
    public static function tagsForWeather(?array $current, array $days): array
    {
        $t = [];
        $today = $days[0] ?? null;
        if (($today['rain'] ?? 0) >= 40 || in_array((int) ($current['code'] ?? 0), [51, 53, 55, 61, 63, 65, 80, 81, 82, 95, 96, 99], true)) {
            $t[] = 'rain';
        }
        if (($today['min'] ?? 99) < 8) {
            $t[] = 'cold';
        }

        return $t;
    }

    private static function fromWords(string $text): ?string
    {
        foreach (self::WORDS as $mood => $re) {
            if (preg_match($re, $text)) {
                return $mood;
            }
        }

        return null;
    }

    /** The heavier of two moods; a lighter one only when allowed (the base is light). */
    private static function heavier(string $base, ?string $other, bool $light): string
    {
        if (! $other) {
            return $base;
        }
        if (self::WEIGHT[$other] >= self::WEIGHT[$base]) {
            return $other;
        }

        return $light ? $other : $base;
    }

    private static function sentences(string $text): array
    {
        // a sentence ends at . ! or ? followed by a space and a capital (so "1.4 percent" and "U.S." stay whole);
        // the trailing space stays with the sentence, so the lengths add up to the line's
        $parts = preg_split('/(?<=[.!?]|[.!?]["”\'])(\s+)(?=["“]?[A-Z0-9¿¡])/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = [];
        for ($i = 0; $i < count($parts); $i += 2) {
            $out[] = $parts[$i].($parts[$i + 1] ?? '');
        }

        return array_values(array_filter($out, fn ($s) => trim($s) !== ''));
    }
}
