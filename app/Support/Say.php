<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Small pieces of spoken English shared by the shows written from data (The Rounds, The Long Way Round, On the Hour):
 * numbers for the ear, lists, temperatures, "a"/"an", times, and a picker that never says the same way twice in a row
 * (the `MarketTalk::pick` idiom). docs/SHOWS-BIBLE.md, "House rules".
 */
class Say
{
    private array $used = [];

    private const ONES = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve',
        'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const TENS = [2 => 'twenty', 3 => 'thirty', 4 => 'forty', 5 => 'fifty', 6 => 'sixty', 7 => 'seventy', 8 => 'eighty', 9 => 'ninety'];

    /** One of several ways to say the same thing, never the one used last ($avoid: also skip these, e.g. last edition's). */
    public function pick(array $ways, array $avoid = []): string
    {
        $last = $this->used ? [end($this->used)] : [];
        $fresh = array_values(array_diff($ways, $this->used, $avoid))
            ?: (array_values(array_diff($ways, $avoid, $last)) ?: (array_values(array_diff($ways, $last)) ?: $ways));
        $w = $fresh[mt_rand(0, count($fresh) - 1)];
        $this->used[] = $w;

        return $w;
    }

    /** 41 → "forty-one" (0–999; larger numbers stay digits). */
    public static function words(int $n): string
    {
        if ($n < 0) {
            return 'minus '.self::words(-$n);
        }
        if ($n < 20) {
            return self::ONES[$n];
        }
        if ($n < 100) {
            return self::TENS[intdiv($n, 10)].($n % 10 ? '-'.self::ONES[$n % 10] : '');
        }
        if ($n < 1000) {
            return self::ONES[intdiv($n, 100)].' hundred'.($n % 100 ? ' and '.self::words($n % 100) : '');
        }

        return number_format($n);
    }

    /** At the start of a sentence: "Forty-one". */
    public static function capWords(int $n): string
    {
        return ucfirst(self::words($n));
    }

    /** A temperature as said: 3 → "3", -4 → "minus 4". */
    public static function temp(float $t): string
    {
        $n = (int) round($t);

        return $n < 0 ? 'minus '.abs($n) : (string) $n;
    }

    /** "3 degrees", "minus 1 degree". */
    public static function degrees(float $t): string
    {
        return self::temp($t).(abs((int) round($t)) === 1 ? ' degree' : ' degrees');
    }

    /** "a" or "an" before a word said aloud. */
    public static function a(string $word): string
    {
        return (preg_match('/^(?:[aeiou]|8|11|18|hour|honest)/i', $word) && ! preg_match('/^(?:uni|use|eu|one)/i', $word) ? 'an ' : 'a ').$word;
    }

    /** "A, B and C". */
    public static function list(array $parts, string $and = 'and'): string
    {
        $parts = array_values(array_filter($parts, fn ($p) => $p !== '' && $p !== null));

        return count($parts) > 1 ? implode(', ', array_slice($parts, 0, -1))." {$and} ".end($parts) : (string) ($parts[0] ?? '');
    }

    /** A sky in words for "{temp} and {sky}": "clear", "overcast", "light rain". */
    public static function sky(?int $code): string
    {
        return strtolower(preg_replace('/^A /', '', WeatherCodes::label((int) $code)));
    }

    /** A time said for a place: "8 pm", "noon", "8 pm tomorrow", "Sunday at noon". */
    public static function until(CarbonInterface $t, CarbonInterface $now): string
    {
        $t = $t->copy()->tz($now->getTimezone());
        $clock = match (true) {
            $t->format('H:i') === '12:00' => 'noon',
            $t->format('H:i') === '00:00' => 'midnight',
            default => $t->format($t->minute ? 'g:i a' : 'g a'),
        };
        if ($t->isSameDay($now)) {
            return $clock;
        }
        if ($t->isSameDay($now->copy()->addDay())) {
            return $clock === 'midnight' ? 'midnight tomorrow' : "{$clock} tomorrow";
        }

        return $t->format('l').' at '.$clock;
    }

    /** The part of the day a time falls in: "morning", "afternoon", "evening", "tonight". */
    public static function partOf(CarbonInterface $t): string
    {
        $h = $t->hour;

        return $h < 5 ? 'overnight' : ($h < 12 ? 'morning' : ($h < 17 ? 'afternoon' : ($h < 21 ? 'evening' : 'tonight')));
    }

    /** One decimal when it matters: 2.0 → "2", 1.46 → "1.5". */
    public static function num(float $v, int $dp = 1): string
    {
        return rtrim(rtrim(number_format($v, $dp, '.', ''), '0'), '.');
    }

    /**
     * A sentence of at most $max words, cut at a clause (a comma, a colon, a dash, "as", "after", "amid"…), never
     * mid-phrase. When no clause boundary fits, the whole first sentence is kept.
     */
    public static function sentence(string $text, int $max = 18): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text));
        // the first sentence only
        if (preg_match('/^(.+?[.!?])(\s+[A-Z"“]|$)/u', $text, $m)) {
            $text = $m[1];
        }
        $text = rtrim($text, '.!? ');
        if (str_word_count($text) > $max) {
            $cuts = [];
            if (preg_match_all('/\s*(?:[,;:]\s|\s[-–—]\s|\s(?:as|after|amid|while|despite|following|with|in a move|because)\s)/u', $text, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as [$sep, $pos]) {
                    $head = substr($text, 0, $pos);
                    if (str_word_count($head) >= 4 && str_word_count($head) <= $max) {
                        $cuts[] = $head;
                    }
                }
            }
            if ($cuts) {
                $text = end($cuts);
            }
        }

        return rtrim($text, ',;: ').'.';
    }
}
