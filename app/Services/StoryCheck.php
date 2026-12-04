<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Code checks on a story the analyst has just written, against exactly what it was shown (the headlines and fact
 * cards). The local model is weak at judgement but takes correction well: each problem is one plain sentence that is
 * sent back to it for a single retry (`Jobs\WriteStories`).
 *
 * HARD problems mean the text may be false or mis-filed (a number that is in no source, a category that does not
 * fit, a title unrelated to its own bullets, the aggregator named as a source). SOFT ones are worth a retry but not
 * worth throwing the answer away (a name that is in no source: it may be a correct paraphrase).
 */
class StoryCheck
{
    /** A kind is only believable when the text has at least one word that belongs to it. */
    private const KIND_NEEDS = [
        'disaster' => 'quake|storm|flood|fire|blaze|crash|explo|erupt|collaps|kill|dead|death|dies|tsunami|accident|derail|landslide|hurricane|cyclone|typhoon|tornado|sink|capsiz|avalanche|drought|rescue|evacuat|wreck|injur',
        'crime' => 'court|trial|arrest|charg|convict|sentenc|police|murder|fraud|guilty|appeal|prosecut|lawsuit|sued?\b|indict|jail|prison|shot|shoot|stabb|robb|theft|kidnap|smuggl|traffick|brib|corrupt|judge|verdict|detain|suspect|crime|criminal|assault|abus|rape|cartel|gang|extradit|femicid|homicid|hijack|pirat|gunm|violence|attack',
        'tech' => 'chip|software|\bai\b|\bapp\b|satellite|data cent|internet|robot|comput|phone|starlink|spacex|nvidia|apple|google|microsoft|openai|meta\b|amazon|tesla|tech|digital|online|semiconductor|browser|cloud|model|startup|device|platform|social media|linux|open.source',
        'science' => 'study|research|scientist|space|astronaut|nasa|telescope|species|fossil|physic|discover|mission|orbit|planet|moon|mars|genome|experiment|laborator|astronom|biolog|chemi|archaeolog|rocket|launch|probe|comet|asteroid',
        'cyber' => 'hack|cyber|breach|ransomware|malware|outage|vulnerab|phishing|leak|exploit|ddos|botnet|spyware|zero.day|offline',
        'sports' => 'match|\bcup\b|league|team|championship|olympic|tournament|player|coach|\bgoal|score|football|soccer|tennis|formula|grand prix|cricket|\bnba\b|\bnfl\b|fifa|medal|\brace\b|rugby|golf|boxing|baseball|basketball|athlet|stadium|season|final\b',
        'health' => 'health|disease|virus|outbreak|vaccin|hospital|patient|drug|medic|cancer|infect|epidemic|pandemic|\bwho\b|doctor|clinic|mental|diet|treatment|surg|flu\b|measles|cholera|ebola',
        'economy' => 'econom|bank|market|trade|tariff|inflation|price|stock|shares|compan|business|export|import|\bgdp\b|invest|job|unemploy|budget|debt|currency|dollar|euro\b|oil|merger|profit|sales|tax|wage|strike|industry|rate',
        'climate' => 'climate|weather|storm|heat|rain|snow|flood|drought|emission|carbon|warming|el ni|la ni|temperature|glacier|sea level|hurricane|cyclone|typhoon|tide|wildfire|forecast|cop\d',
    ];

    private const WORDS = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9,
        'ten' => 10, 'eleven' => 11, 'twelve' => 12, 'dozen' => 12, 'twenty' => 20, 'thirty' => 30, 'forty' => 40, 'fifty' => 50, 'hundred' => 100, 'thousand' => 1000,
        'first' => 1, 'second' => 2, 'third' => 3, 'fourth' => 4, 'fifth' => 5, 'sixth' => 6, 'seventh' => 7, 'eighth' => 8, 'ninth' => 9, 'tenth' => 10];

    /** Capitalised words that need no source: days, months, and words a sentence may start with after a colon or quote. */
    private const PLAIN = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday', 'january', 'february', 'march', 'april', 'may', 'june',
        'july', 'august', 'september', 'october', 'november', 'december', 'the', 'this', 'that', 'these', 'there', 'they', 'officials', 'police', 'authorities',
        'president', 'prime', 'minister', 'government', 'parliament', 'congress', 'senate', 'house', 'court', 'reports', 'according', 'several', 'some', 'more', 'about'];

    /** Facts the comprehensiveness check looks at: the first ones given (measurements, then the newest). */
    public const FACTS_LOOKED_AT = 6;

    /** ...and the part of them the bullets must reflect. */
    public const FACTS_SHARE = 0.5;

    /**
     * @param  array{title: string, known: string[], kind: string}  $c  the analyst's answer
     * @param  string  $sources  what it was shown: the headlines and the fact cards
     * @param  string[]|null  $facts  the story's facts as shown, most important first (null: the story has none, and
     *                                the fact checks are skipped: callers without facts get exactly the old checks)
     * @param  string|null  $evidence  what it was shown WITHOUT the headlines (facts, fact cards, outlets' summaries)
     * @return array{hard: string[], soft: string[]}
     */
    public function problems(array $c, string $sources, ?array $facts = null, ?string $evidence = null): array
    {
        $hard = $soft = [];
        $title = (string) ($c['title'] ?? '');
        $known = array_values(array_filter(array_map('strval', $c['known'] ?? [])));
        $text = $title.'. '.implode(' ', $known);
        $src = $this->fold($sources);

        // 1. every number must be in the sources (as digits or as a word)
        $have = $this->numbers($src);
        foreach ($this->numbers($this->fold($text), false) as $n => $as) {
            if (! isset($have[$n])) {
                $hard[] = "The number {$as} is not in the headlines or fact cards. Use only numbers given there, exactly as written.";
            }
        }

        // 2. names (capitalised words that do not start a sentence) should be in the sources
        $missing = [];
        foreach ([$title, ...$known] as $i => $line) {
            preg_match_all('/(?<![.!?:;"“(]\s)(?<!^)\b\p{Lu}[\p{L}\'’-]{3,}/u', $line, $m);
            foreach ($m[0] as $w) {
                $f = preg_replace('/(\'|’)s$/', '', $this->fold($w));
                if ($i === 0 && $this->titleCase($title)) {
                    continue;   // a Title Cased Headline capitalises everything
                }
                if (in_array($f, self::PLAIN, true) || str_contains($src, $f) || (strlen($f) > 5 && str_contains($src, substr($f, 0, 5)))) {
                    continue;
                }
                $missing[$f] = $w;
            }
        }
        if ($missing) {
            $soft[] = 'These names are not in the headlines or fact cards: '.implode(', ', array_slice(array_values($missing), 0, 5)).'. Use only names given there, spelled as written.';
        }

        // 3. the title and the bullets must be about the same thing
        $t = Stories::words($title);
        if (count($t) >= 3 && $known && count(array_intersect_key($t, Stories::words(implode(' ', $known)))) < 2) {
            $hard[] = 'The title and the bullets do not match: the title must state what the first bullets say, in the same terms.';
        }

        // 4. the kind must fit the words
        $kind = $c['kind'] ?? null;
        if (isset(self::KIND_NEEDS[$kind]) && ! preg_match('/'.self::KIND_NEEDS[$kind].'/i', $this->fold($text))) {
            $hard[] = "The kind \"{$kind}\" does not fit: nothing in your title or bullets is about that. Choose the kind by what the story IS (a visit, vote or resignation is politics; a death of an artist is culture; a company's troubles are economy or tech).";
        }

        // 5. house rules
        if (stripos($text, 'upstract') !== false) {
            $hard[] = 'Upstract is an aggregator and must never be named: name the original outlet or just state the fact.';
        }
        if (count($known) !== count(array_unique(array_map(fn ($k) => Str::limit($this->fold($k), 60, ''), $known)))) {
            $soft[] = 'Two bullets say the same thing: each bullet must add a different fact.';
        }
        foreach ($known as $k) {
            if (mb_strlen($k) > 320) {
                $soft[] = 'A bullet is too long: one sentence each.';
                break;
            }
        }

        // 6. against the FACTS, when the story has them (the house style: every fact of value once, none twice, and a
        // headline is a sign of coverage, not evidence). All soft: worth the retry, never worth throwing an answer away.
        $facts = array_values(array_filter(array_map(fn ($f) => trim((string) $f), $facts ?? [])));
        if ($facts && $known) {
            $soft = [...$soft, ...$this->factProblems($text, $known, $facts, $src, $evidence)];
        }

        return ['hard' => array_values(array_unique($hard)), 'soft' => array_values(array_unique($soft))];
    }

    /**
     * Comprehensive, pithy, grounded. "Reflects" is deliberately lenient when looking for a missing fact and strict when
     * looking for one told twice, so that each problem raised is a likely one: a false correction costs a model call.
     */
    private function factProblems(string $text, array $known, array $facts, string $src, ?string $evidence): array
    {
        $out = [];
        // comprehensive: the bullets reflect at least half of the first facts (measurements, then the newest)
        if (count($facts) >= 3) {
            $top = array_slice($facts, 0, self::FACTS_LOOKED_AT);
            $missing = array_values(array_filter($top, fn ($f) => ! array_filter($known, fn ($k) => $this->reflects($k, $f) > 0)));
            if (count($top) - count($missing) < (int) ceil(count($top) * self::FACTS_SHARE)) {
                $out[] = 'The bullets leave out facts you were given. Add these, one bullet each: '
                    .implode('; ', array_map(fn ($f) => '"'.Str::limit($f, 90, '…').'"', array_slice($missing, 0, 3))).'.';
            }
        }
        // pithy: no fact told in two bullets
        foreach ($facts as $f) {
            $in = array_keys(array_filter($known, fn ($k) => $this->reflects($k, $f) === 2));
            if (count($in) >= 2) {
                $out[] = 'Two bullets tell the same fact ("'.Str::limit($f, 70, '…').'"): bullet '.($in[0] + 1).' ("'.Str::limit($known[$in[0]], 50, '…')
                    .'") and bullet '.($in[1] + 1).' ("'.Str::limit($known[$in[1]], 50, '…').'"). Tell it once and use the other bullet for a different fact.';
                break;
            }
        }
        // grounded: a number only a headline has is a sign, not a fact
        if ($evidence !== null) {
            $strong = $this->numbers($this->fold($evidence));
            $all = $this->numbers($src);
            foreach ($this->numbers($this->fold($text), false) as $n => $as) {
                if (isset($all[$n]) && ! isset($strong[$n])) {
                    $out[] = "Only a headline says {$as}: state it only if a fact supports it (headlines are signs of coverage, not evidence).";
                }
            }
        }

        return $out;
    }

    /**
     * How a bullet reflects a fact: 2 = clearly (a distinctive number in common, or 3+ distinctive words that are most
     * of the fact's), 1 = loosely (2+ words that are half of the fact's), 0 = not.
     */
    private function reflects(string $bullet, string $fact): int
    {
        $num = fn ($s) => array_filter($this->numbers($this->fold($s), false), fn ($as, $n) => strlen((string) $n) >= 2 && abs((int) $n - now()->year) > 1, ARRAY_FILTER_USE_BOTH);
        if (array_intersect_key($num($bullet), $num($fact))) {
            return 2;
        }
        $f = Stories::words($fact);
        if (! $f) {
            return 0;
        }
        $shared = count(array_intersect_key($f, Stories::words($bullet)));
        $ratio = $shared / count($f);

        return $shared >= 3 && $ratio >= 0.6 ? 2 : ($shared >= 2 && $ratio >= 0.5 ? 1 : 0);
    }

    /** Numbers in $text that are nowhere in $sources (as digits or words): [as written, …]. For checking one fact against its article. */
    public function unsupportedNumbers(string $text, string $sources): array
    {
        $have = $this->numbers($this->fold($sources));

        return array_values(array_filter($this->numbers($this->fold($text), false), fn ($as, $n) => ! isset($have[$n]), ARRAY_FILTER_USE_BOTH));
    }

    /** The correction sent back for the retry. */
    public function correction(array $problems): string
    {
        return "YOUR ANSWER HAD PROBLEMS. Write it again with these fixed, and change nothing that was right:\n- "
            .implode("\n- ", [...$problems['hard'], ...$problems['soft']]);
    }

    private function fold(string $s): string
    {
        return mb_strtolower(Str::ascii($s));
    }

    private function titleCase(string $title): bool
    {
        $w = preg_split('/\s+/', trim($title));
        $caps = count(array_filter($w, fn ($x) => preg_match('/^\p{Lu}/u', $x)));

        return count($w) >= 4 && $caps / count($w) >= 0.7;
    }

    /** Numbers in a text as [normalised => as written]; from sources, number words count too, and the years around now. */
    private function numbers(string $s, bool $generous = true): array
    {
        $out = [];
        // a clock time is one token ("18:31"), never two numbers: the sources carry each headline's time stamp, and its
        // minutes once let an invented "31 killed" pass as supported (found 2026-11-30 at 20:31)
        if (preg_match_all('/\b([01]?\d|2[0-3]):[0-5]\d\b/', $s, $t)) {
            foreach ($t[0] as $time) {
                $out[$time] = $time;
            }
            $s = preg_replace('/\b([01]?\d|2[0-3]):[0-5]\d\b/', ' ', $s);
        }
        preg_match_all('/\d[\d,]*(?:\.\d+)?/', $s, $m);
        foreach ($m[0] as $raw) {
            $n = rtrim(str_replace(',', '', $raw), '.');
            $n = str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : $n;
            $out[$n] = $raw;
        }
        if ($generous) {
            foreach (self::WORDS as $w => $n) {
                if (preg_match('/\b'.$w.'s?\b/', $s)) {
                    $out[(string) $n] = $w;
                }
            }
            foreach ([-1, 0, 1] as $d) {
                $out[(string) (now()->year + $d)] = 'year';
            }
            $out[(string) now()->day] = 'today';   // "on November 30" when the sources only say "today"
        }

        return $out;
    }
}
