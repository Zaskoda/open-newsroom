<?php

namespace App\Services;

use App\Models\Advice;
use App\Models\FactCard;
use App\Models\Headline;
use App\Models\Story;
use App\Models\StoryEntity;
use App\Models\StoryEvent;
use App\Models\StoryFact;
use App\Models\StoryItem;
use App\Models\StoryScope;
use App\Models\StoryScopeChange;
use App\Support\Gazetteer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * SCOPES: what each story covers and what it does not, written down (piece 4 of the plan).
 *
 * The owner: "A story will never have clear boundaries; everything is connected somehow. But to do coherent story telling we
 * have to put boundaries in some reasonable place." Without a stated boundary every judgement re-derives it, and the
 * model gave two nearly identical pairs of Spain-election stories different answers. So each story gets a scope:
 *
 *  - CODE builds most of it from the evidence (who and where from the fact cards, dates from cards, measurements and
 *    first sighting, distinctive words from Search). Names are compared folded: "Sánchez" = "sanchez".
 *  - THE MODEL answers one narrow question (task `stories.scope`) when a story is first confirmed with evidence, and
 *    again only when the scope must widen (after a merge, or a development): one sentence for the event, and up to
 *    four short phrases each for what is inside and outside. Code checks the answer, one retry, else the title.
 *  - A field edited BY HAND is locked: neither code nor the model overwrites it.
 *  - A scope only widens deliberately (a merge unions who/where/terms and takes the earlier start), and every change
 *    is logged in `story_scope_changes`.
 *
 * fits() is the membership test: pure code, a score (how much in common: outside below `release`) and a specificity
 * weighted by rarity (whether it is THIS story: inside), with reasons. Used in three places, all in advisory mode first
 * (`engine.stories.scope.mode`): attaching new headlines (Stories::build), flagging strays (strays()), and
 * proposing and judging pairs of stories (StoryLinks).
 */
class Scopes
{
    public const PIECE = 'scopes';

    /**
     * THE MEMBERSHIP SCORE: how much a text has in common with a scope. Points add up; below `stories.scope.release`
     * (1.0) a headline is OUTSIDE (a stray). Whether it is INSIDE is decided by SPECIFIC below, not by these points:
     * a common name, a country and the dates add up to 3.5 for any Trump headline.
     *   "Sánchez resigns after Spain election defeat"  = who 2 + country 1 + dates 0.5 + terms 1 (election, resign) = 4.5
     *   "Portugal election: socialists win"             = wrong place −2 + dates 0.5 + term 0.5 = −1 outside
     */
    public const SCORE = [
        'who' => 2.0, 'who_more' => 0.5, 'who_max' => 3.0,   // names one of `who` (a person also by surname); each more +0.5
        'place' => 1.5,          // names a specific place of `where` (a city, a region)
        'country' => 1.0,        // ...or only a country that agrees
        'wrong_place' => -2.0,   // names countries, none of them the scope's, and none of its places
        'dates' => 0.5,          // inside the time window (a day of slack each side)
        'outside_dates' => -4.0, // outside it: the same people a month earlier are another event
        'term' => 0.5, 'terms_max' => 2.0,   // each distinctive word shared with the scope's terms
        'includes' => 1.0,       // all the words of an `includes` phrase
        'excludes' => -4.0,      // all the words of an `excludes` phrase: stated as outside
    ];

    /**
     * WHAT MAKES A HEADLINE INSIDE: specific reasons, weighted by rarity (2026-11-30, from 1,711 production "would attach"
     * suggestions, most of them wrong: "names donald trump + country US + inside the dates" was enough for any Trump
     * headline to join a story about Zelenskyy). A name or place is worth what it says about WHICH story a headline
     * belongs to, so its weight falls with the number of live stories that hold it (story_entities, like an inverse
     * document frequency): `rare` maps "in at most N live stories" to a weight; in more than the last N, nothing.
     * Inside needs `attach` (2.0) of them, at least `anchor` from names and places, and one of them in the TITLE (a
     * roundup's summary names everything). Dates are a gate, never a reason.
     *   names one of `who`             the weight of its rarity (a surname alone: × surname); each distinct name adds
     *   names a specific place of `where` (a city, a region)   the weight of its rarity (the best one only)
     *   ...or a country of the scope    half its weight, at most country_max (Spain in 11 stories: nothing)
     *   each distinctive word shared with `terms` that is not one of its names or a country   term, at most terms_max
     *   all the words of an `includes` phrase   includes
     */
    public const SPECIFIC = [
        'rare' => [1 => 1.5, 2 => 1.25, 3 => 1.0, 5 => 0.5],   // in at most 1 live story 1.5 … at most 5: 0.5; in 6 or more: 0
        'surname' => 0.75, 'country_max' => 0.5, 'term' => 0.5, 'terms_max' => 1.0, 'includes' => 1.0,
        'anchor' => 1.0,      // names and places must give at least this (words alone never decide)
        'ambiguous' => 0.5,   // best(): a second story inside by nearly as much (within this) → attach to neither
    ];

    /** A group of people, not a name ("Police", "Houthi fighters", "US lawmakers", "Russian authorities"). */
    private const GENERIC = '/^(the\s+)?([\p{L}.\'’-]+\s+){0,2}?(police|protesters?|hackers?|forecasters|migrants?|officials?|authorities|residents|scientists|lawmakers|voters|rebels|troops|forces|militants|government|military|army|medics|fighters|rescuers|coast ?guard|man|woman|people)$/iu';

    /** A news outlet or wire is the messenger, not who the story is about. */
    private const OUTLET = '/\b(news|times|post|daily|journal|herald|tribune|gazette|reuters|cnn|bbc|npr|jazeera|diario|associated press|afp|bloomberg|guardian|telegraph|wafa|broadcaster|outlets?|media)\b/i';

    /** Regions too wide to say where a story is. */
    private const BROAD = '/^(the\s+)?(europe|asia|africa|americas?|middle east|north america|south america|latin america|central america|(south|north)?east asia|south asia|central asia|(eastern|western) europe|gulf|persian gulf|mediterranean( sea)?|pacific|atlantic|arctic|antarctica|balkans|baltics?|caribbean|scandinavia|oceania|european union|abroad|overseas|worldwide|space|home)$/i';

    /** Words an organisation's name has (anything else with two or three capitalised words is taken for a person). */
    private const ORG = '/\b(party|ministry|ministers?|inc|corp|corporation|company|co|ltd|agency|council|union|bank|court|army|police|department|commission|association|group|university|committee|parliament|government|federation|organi[sz]ation|institute|forces|league|office|authority|service|foundation|fund|board|club|network|news|times|post|airlines?|airways|reserve|senate|congress|assembly|cabinet|front|movement|alliance|coalition|guard|navy|tribunal|church|press|media|labs?|technologies|systems|motors|energy|oil|electric|nato|un|eu|who|fbi|cia|imf|opec|psoe|pp|vox)\b/i';

    /**
     * Titles and roles. A name made only of them is not a name ("Spanish Prime Minister"); a name after them is the name
     * ("Spanish Prime Minister Pedro Sanchez" is Pedro Sanchez).
     */
    private const ROLES = '/\b(prime|minister|president|vice|chancellor|premier|king|queen|prince|princess|mr|mrs|ms|dr|sir|senator|governor|mayor|secretary|spokes(?:man|woman|person)|leader|chair(?:man|woman)?|ceo|pope|general|judge|lawyer|attorney|ambassador|envoy|commissioner|sheikh|emir|deputy|candidate)\b\.?/i';

    /** A "place" that is a building or an office is not a place of the story: PP headquarters, the ministry. */
    private const VENUE = '/\b(headquarters|hq|offices?|building|embassy|ministry)\b/i';

    /**
     * WHO AND WHERE, how many and how strong: a name is kept when at least `min_mentions` independent sources mention it
     * (outlets' fact cards and facts, the title, "what we know"); when none does, the `fallback` strongest. At most `max`.
     */
    public const NAMES = ['min_mentions' => 2, 'fallback' => 3, 'who_max' => 8, 'where_max' => 6];

    /** Small words ignored in includes/excludes phrases (all the rest must appear for the phrase to hit). */
    private const PHRASE_STOP = ['the', 'and', 'for', 'with', 'from', 'its', 'his', 'her', 'their', 'about', 'over', 'into', 'not', 'any', 'other',
        'than', 'that', 'this', 'are', 'was', 'were', 'has', 'have', 'had', 'new', 'own', 'one'];

    // --- names ---------------------------------------------------------------------------------------------------

    /** A name folded for comparison: lower case, no accents, no punctuation, no leading "the". */
    public static function norm(string $s): string
    {
        $s = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($s))));

        return preg_replace('/^the /', '', $s);
    }

    /** person | org, by the look of the name (no model call: an occasional wrong kind costs nothing here). */
    public static function kind(string $name): string
    {
        $words = preg_split('/\s+/', trim($name));
        if (preg_match(self::ORG, $name) || preg_match('/^[A-Z0-9&.\-]{2,7}$/', $name) || count($words) === 1 || count($words) > 4) {
            return 'org';
        }

        return collect($words)->every(fn ($w) => preg_match('/^(\p{Lu}[\p{L}\'’.-]*|de|del|da|di|van|von|der|la|le|bin|al|el)$/u', $w)) ? 'person' : 'org';
    }

    /** The name without a role in front ("U.S. Ambassador Ron Johnson" → Ron Johnson); '' when it is only a role ("Israel's president"). */
    public static function withoutRole(string $name): string
    {
        $clean = trim(preg_replace('/\s*\(.*?\)\s*/', ' ', $name));
        if (! preg_match_all(self::ROLES, $clean, $r, PREG_OFFSET_CAPTURE)) {
            return $clean;
        }
        $last = end($r[0]);
        $rest = trim(preg_replace(['/^\s*[\'’]s\b/u', '/^\s*(of|for|to)\b.*$/i'], '', substr($clean, $last[1] + strlen($last[0]))), ' ,.');
        if ($rest === '') {
            return '';
        }

        return count(preg_split('/\s+/', $rest)) >= 2 && self::kind($rest) === 'person' ? $rest : $clean;
    }

    /** Not a name of the story: lower case ("cargo vessel", "migrants"), a group ("Police"), a news outlet. */
    public static function notAName(string $name): bool
    {
        $name = trim($name);

        return $name === '' || ! preg_match('/^[\p{Lu}\d]/u', $name) || preg_match(self::GENERIC, $name) || preg_match(self::OUTLET, $name);
    }

    /**
     * Is a `where` entry a specific place? A city or region the Gazetteer knows is; otherwise it must be capitalised and
     * not an organisation, an acronym ("CNN", "PSOE"), a building or office, an outlet, or a region as wide as "Europe".
     */
    public static function isPlace(string $p): bool
    {
        $p = trim($p);
        if (Gazetteer::place($p)) {
            return true;
        }

        return preg_match('/^\p{Lu}/u', $p) && ! preg_match(self::ORG, $p) && ! preg_match(self::VENUE, $p) && ! preg_match('/^[A-Z.\-]{2,6}$/', $p)
            && ! preg_match(self::BROAD, $p) && ! preg_match(self::OUTLET, $p);
    }

    // --- building ----------------------------------------------------------------------------------------------------

    /**
     * What code can say about a story's scope from its evidence alone: [who, where, from_date, terms, weights].
     *
     * Why weighted: one article quoting a voter or a lawyer once must not define the story (the Spain-election scope had
     * twelve names, half of them from a single article). Each name counts the INDEPENDENT sources that mention it: the
     * outlets whose fact cards list it or whose facts name it (two cards from one outlet are one source), the title, and
     * "what we know". Variants are one name: "Prime Minister Pedro Sanchez" = "Pedro Sánchez", "Vox party" = "Vox",
     * "People's Party (PP)" = "Partido Popular (PP)", "Sanchez" alone = Pedro Sanchez; a bare role is dropped. Where
     * keeps places only: a name that is in `who`, or looks like an organisation or a building ("PSOE", "PP headquarters"),
     * is not one. The story's own places and countries always stay. from = the earliest date anything gives (cards'
     * "happened", measurements, the first report). weights = mentions by folded name (also each variant).
     */
    public function built(Story $s): array
    {
        $cards = FactCard::where('story_id', $s->id)->get(['id', 'who', 'where', 'happened_on', 'source_name']);
        $facts = StoryFact::where('story_id', $s->id)->get(['id', 'text', 'claimed_by', 'source_name']);
        $who = $where = ['groups' => [], 'keys' => []];
        foreach ($cards as $c) {
            $src = $c->source_name ? self::norm($c->source_name) : "card {$c->id}";
            foreach ($c->who ?? [] as $x) {
                if (self::norm((string) $x) !== self::norm((string) $c->source_name)) {   // an outlet listing itself
                    $this->person($who, $where, (string) $x, $src);
                }
            }
            foreach ($c->where ?? [] as $x) {
                foreach (explode(',', (string) $x) as $part) {
                    $this->name($where, $part, $src);
                }
            }
        }
        foreach ($facts->whereNotNull('claimed_by') as $f) {
            $this->person($who, $where, $f->claimed_by, $f->source_name ? self::norm($f->source_name) : "fact {$f->id}");
        }
        foreach ($s->places ?? [] as $x) {
            foreach (explode(',', (string) $x) as $part) {
                $this->name($where, $part, 'story', false, true);
            }
        }
        foreach (array_slice($s->countries ?? [], 0, 3) as $x) {
            $this->name($where, $x, 'story', false, true);
        }
        $this->surnames($who);
        // mentions in text: the title, what we know, each outlet's facts
        $texts = ['title' => (string) $s->title, 'known' => implode(' . ', $s->known ?? [])];
        foreach ($facts as $f) {
            $k = $f->source_name ? self::norm($f->source_name) : "fact {$f->id}";
            $texts[$k] = ($texts[$k] ?? '').' . '.$f->text;
        }
        foreach ([&$who, &$where] as &$set) {
            foreach ($set['groups'] as &$g) {
                foreach ($texts as $src => $t) {
                    if ($t !== '' && $this->mentions($g, ' '.self::norm($t).' ')) {
                        $g['sources'][$src] = true;
                    }
                }
            }
            unset($g);
        }
        unset($set);
        // where: places only
        foreach ($where['groups'] as $i => $g) {
            $name = $this->display($g);
            $inWho = (bool) array_intersect_key($g['keys'], $who['keys']);
            if (! $g['own'] && ! Gazetteer::countries($name) && ($inWho || ! self::isPlace($name))) {
                unset($where['groups'][$i]);
            }
        }
        $c = self::NAMES;
        // the story's own places are always kept; they are not a mention by themselves
        $weight = fn (array $g) => count($g['sources']) - (isset($g['sources']['story']) ? 1 : 0);
        $pick = function (array $set, int $max) use ($c, $weight) {
            $w = collect($set['groups'])->map($weight)->sortDesc();   // id => mentions, strongest first (stable)
            $others = $w->reject(fn ($n, $id) => $set['groups'][$id]['own']);
            $strong = $others->filter(fn ($n) => $n >= $c['min_mentions']);
            $keep = ($strong->isEmpty() ? $others->take($c['fallback']) : $strong)->take($max);

            return $w->filter(fn ($n, $id) => $keep->has($id) || $set['groups'][$id]['own'])->keys()->map(fn ($id) => $set['groups'][$id]);
        };
        $whoPicked = $pick($who, $c['who_max']);
        $wherePicked = $pick($where, $c['where_max']);
        $weights = [];
        foreach ([...array_values($who['groups']), ...array_values($where['groups'])] as $g) {
            $w = $weight($g);
            foreach (array_keys($g['keys']) as $k) {
                $weights[$k] = max($weights[$k] ?? 0, $w);
            }
            $weights[self::norm($this->display($g))] = max($weights[self::norm($this->display($g))] ?? 0, $w);
        }

        $events = StoryEvent::where('story_id', $s->id)->with('event:id,occurred_at')->get()->map(fn ($l) => $l->event?->occurred_at)->filter();
        $from = collect([$cards->pluck('happened_on')->filter()->min(), $s->happened_on, $s->first_seen_at, $events->min()])
            ->filter()->map(fn ($d) => Carbon::parse($d)->startOfDay())->min();
        try {
            $terms = array_keys(app(Search::class)->terms($s, 12));
        } catch (Throwable) {
            $terms = [];
        }

        return ['who' => $whoPicked->map(fn ($g) => $this->display($g))->values()->all(), 'where' => $wherePicked->map(fn ($g) => $this->display($g))->values()->all(),
            'from_date' => $from?->toDateString(), 'terms' => $terms, 'weights' => $weights];
    }

    /**
     * One mention of a name, into its group. Groups are joined by any key they share: the folded name, the name after its
     * role ("Prime Minister Pedro Sanchez" → pedro sanchez), an acronym in brackets ("People's Party (PP)" → pp), the name
     * without a trailing "party" when one word is left ("Vox party" → vox).
     */
    private function name(array &$set, string $raw, string $source, bool $person = false, bool $own = false): void
    {
        $acronym = preg_match('/\(\s*([A-Z][A-Za-z]{1,6})\s*\)/', $raw, $m) ? self::norm($m[1]) : null;
        $clean = trim(preg_replace('/\s*\(.*?\)\s*/', ' ', $raw));
        $clean = trim(Str::before($clean, ','), " .;:-\"'");
        $n = self::norm($clean);
        $caps = (bool) preg_match('/^[A-Z]{2}$/', $clean);   // PP, UN: short, but names
        if ((strlen($n) < 3 && ! $caps) || mb_strlen($clean) > 60 || ctype_digit(str_replace(' ', '', $n))) {
            return;
        }
        $core = $clean;
        if ($person && preg_match_all(self::ROLES, $clean, $r, PREG_OFFSET_CAPTURE)) {
            $last = end($r[0]);
            $rest = trim(preg_replace(['/^\s*[\'’]s\b/u', '/^\s*(of|for|to)\b.*$/i'], '', substr($clean, $last[1] + strlen($last[0]))), ' ,.');
            if ($rest === '') {
                return;   // a role with no name: "Spanish Prime Minister"
            }
            if (count(preg_split('/\s+/', $rest)) >= 2 && self::kind($rest) === 'person') {
                $core = $rest;
            }
        }
        $keys = array_filter([self::norm($core) => true, $n => true, $acronym => (bool) $acronym]);
        if (preg_match('/^(\S{3,}) party$/', self::norm($core), $p)) {
            $keys[$p[1]] = true;
        }
        $hit = array_values(array_unique(array_filter(array_map(fn ($k) => $set['keys'][$k] ?? null, array_keys($keys)), fn ($x) => $x !== null)));
        $id = $hit[0] ?? ($set['next'] = ($set['next'] ?? 0) + 1);
        $set['groups'][$id] ??= ['names' => [], 'keys' => [], 'sources' => [], 'own' => false, 'person' => false];
        foreach (array_slice($hit, 1) as $other) {
            $this->join($set, $other, $id);
        }
        $g = &$set['groups'][$id];
        $g['names'][$core] = ($g['names'][$core] ?? 0) + ($own ? 100 : 1);   // the story's own spelling wins
        $g['keys'] += $keys;
        $g['sources'][$source] = true;
        $g['own'] = $g['own'] || $own;
        $g['person'] = $g['person'] || ($person && self::kind($core) === 'person' && str_contains(trim($core), ' '));
        foreach ($keys as $k => $_) {
            $set['keys'][$k] = $id;
        }
    }

    /**
     * A name a card gives as `who`: a country or a place the Gazetteer knows is a place ("Iran", "Kyiv", "United States"
     * go to where); a group or an outlet ("Police", "Reuters") is not a name at all; anything else is a person or an org.
     */
    private function person(array &$who, array &$where, string $raw, string $source): void
    {
        if (Gazetteer::place(trim(preg_replace('/\s*\(.*?\)\s*/', ' ', $raw)))) {
            $this->name($where, $raw, $source);
        } elseif (! self::notAName(self::withoutRole($raw))) {
            $this->name($who, $raw, $source, true);
        }
    }

    /** Fold group $from into group $into. */
    private function join(array &$set, int $from, int $into): void
    {
        if ($from === $into || ! isset($set['groups'][$from])) {
            return;
        }
        $f = $set['groups'][$from];
        $g = &$set['groups'][$into];
        foreach ($f['names'] as $k => $v) {
            $g['names'][$k] = ($g['names'][$k] ?? 0) + $v;
        }
        $g['keys'] += $f['keys'];
        $g['sources'] += $f['sources'];
        $g['own'] = $g['own'] || $f['own'];
        $g['person'] = $g['person'] || $f['person'];
        foreach ($f['keys'] as $k => $_) {
            $set['keys'][$k] = $into;
        }
        unset($set['groups'][$from]);
    }

    /** A surname alone ("Sanchez", "President Trump" → trump) is the one person of that surname, when there is exactly one. */
    private function surnames(array &$set): void
    {
        $bySurname = [];
        foreach ($set['groups'] as $id => $g) {
            if ($g['person']) {
                foreach (array_keys($g['keys']) as $k) {
                    if (str_contains($k, ' ')) {
                        $bySurname[Str::afterLast($k, ' ')][$id] = true;
                    }
                }
            }
        }
        foreach ($set['groups'] as $id => $g) {
            if ($g['person'] || ! isset($set['groups'][$id])) {
                continue;
            }
            foreach (array_keys($g['keys']) as $k) {
                $last = Str::afterLast($k, ' ');
                if (strlen($last) >= 4 && count($bySurname[$last] ?? []) === 1 && (! str_contains($k, ' ') || preg_match(self::ROLES, $k))) {
                    $this->join($set, $id, (int) array_key_first($bySurname[$last]));
                    break;
                }
            }
        }
    }

    /** Does a folded, space-padded text mention a group: any of its keys, or a person's surname? */
    private function mentions(array $g, string $text): bool
    {
        foreach (array_keys($g['keys']) as $k) {
            if (strlen($k) >= 3 && str_contains($text, " {$k} ")) {
                return true;
            }
            if ($g['person'] && str_contains($k, ' ') && strlen($last = Str::afterLast($k, ' ')) >= 4 && str_contains($text, " {$last} ")) {
                return true;
            }
        }

        return false;
    }

    /** A group's name: its most used spelling (the story's own first); on a tie the shorter (PSOE), then the accented. */
    private function display(array $g): string
    {
        $names = $g['names'];
        uksort($names, fn ($a, $b) => [$names[$b], -mb_strlen($b), (int) ($b !== Str::ascii($b))] <=> [$names[$a], -mb_strlen($a), (int) ($a !== Str::ascii($a))]);

        return (string) array_key_first($names);
    }

    /**
     * Bring a story's scope up to date from its evidence. A new scope starts with the title as its event (code's own,
     * until the model writes one). Who and where are what the evidence supports NOW (built(): weighted, so a name from
     * one side article falls away as the story's own names gather mentions); what is added or dropped is logged. Locked
     * fields are left alone. $save = false: work it out, write nothing.
     */
    public function refresh(Story $s, bool $save = true): StoryScope
    {
        $scope = StoryScope::firstOrNew(['story_id' => $s->id]);
        $b = $this->built($s);
        $new = ! $scope->exists;
        $added = [];
        foreach (['who', 'where'] as $f) {
            if ($scope->isLocked($f)) {
                continue;
            }
            $old = $scope->$f ?? [];
            $had = array_map([self::class, 'norm'], $old);
            $now = array_map([self::class, 'norm'], $b[$f]);
            if ($had !== $now || $new) {
                $more = array_values(array_filter($b[$f], fn ($x) => ! in_array(self::norm($x), $had, true)));
                $less = array_values(array_filter($old, fn ($x) => ! in_array(self::norm($x), $now, true)));
                $scope->$f = $b[$f];
                $added[$f] = $more;
                if ($less) {
                    $added["dropped_{$f}"] = $less;
                }
            }
        }
        if (! $scope->isLocked('from_date') && $b['from_date'] && (! $scope->from_date || $b['from_date'] < $scope->from_date->toDateString())) {
            if (! $new) {
                $added['from_date'] = $b['from_date'];
            }
            $scope->from_date = $b['from_date'];
        }
        if (! $scope->isLocked('terms') && $b['terms']) {
            $scope->terms = $b['terms'];   // derived words, not the boundary: replaced, not logged
        }
        if ($new) {
            $scope->fill(['event' => $s->title, 'includes' => [], 'excludes' => [], 'by' => 'code']);
        }
        $scope->built_at = now();
        if ($save) {
            $scope->save();
            if ($new) {
                $this->log($s->id, 'created', 'code', ['who' => $scope->who, 'where' => $scope->where, 'from' => $scope->from_date?->toDateString()]);
            } elseif (array_filter($added)) {
                $this->log($s->id, 'grew', 'code', array_filter($added));
            }
            $this->entities($scope, $b['weights']);
        }

        return $scope;
    }

    /** Has the story's evidence changed since its scope was built? (Saves rebuilding a few hundred scopes every run.) */
    public function stale(Story $s, ?StoryScope $scope): bool
    {
        if (! $scope || ! $scope->built_at) {
            return true;
        }
        $at = $scope->built_at;

        return $s->last_seen_at > $at || ($s->developed_at && $s->developed_at > $at)
            || FactCard::where('story_id', $s->id)->where('updated_at', '>', $at)->exists()
            || StoryFact::where('story_id', $s->id)->where('updated_at', '>', $at)->exists();
    }

    /**
     * The scope's who and where as graph nodes (`story_entities`), rebuilt with the scope. weight = the independent
     * sources that mention the name (built()'s weights; worked out again when not given); a name no evidence mentions
     * (set by hand, or brought in by a merge) weighs 1.
     */
    public function entities(StoryScope $scope, ?array $weights = null): void
    {
        $weights ??= ($s = Story::find($scope->story_id)) ? $this->built($s)['weights'] : [];
        StoryEntity::where('story_id', $scope->story_id)->delete();
        if ($rows = $this->entityRows($scope, $weights)) {
            StoryEntity::insert($rows);
        }
    }

    /** The `story_entities` rows of a scope (not written): its people, organisations and places, each once. */
    public function entityRows(StoryScope $scope, array $weights = []): array
    {
        $rows = [];
        foreach (['who' => $scope->who ?? [], 'where' => $scope->where ?? []] as $f => $names) {
            foreach (array_values($names) as $name) {
                $name = $f === 'who' && ! Gazetteer::place($name) ? self::withoutRole($name) : $name;   // "Prime Minister Pedro Sanchez" is Pedro Sanchez
                $norm = self::norm($name);
                if ($norm === '' || isset($rows[$norm]) || ($f === 'who' ? ! Gazetteer::place($name) && self::notAName(self::withoutRole($name))
                    : ! Gazetteer::countries($name) && ! self::isPlace($name))) {
                    continue;   // an outlet, a group, an office: not a node that says what a story is about
                }
                $rows[$norm] = ['story_id' => $scope->story_id, 'kind' => $f === 'where' || Gazetteer::place($name) ? 'place' : self::kind($name), 'name' => Str::limit($name, 250, ''),
                    'norm' => $norm, 'weight' => (float) max(1, $weights[$norm] ?? 1)];
            }
        }

        return array_values($rows);
    }

    /**
     * A merge widens the surviving story's scope, deliberately: the union of who, where and terms, the earlier start,
     * and the excluded phrases that the merged story itself would hit are dropped. Logged, and the model is asked
     * again for the event (`widened_at`).
     */
    public function widen(Story $from, Story $into): void
    {
        $a = StoryScope::where('story_id', $into->id)->first();
        $b = StoryScope::where('story_id', $from->id)->first();
        if (! $a && ! $b) {
            return;
        }
        $a ??= $this->refresh($into);
        $added = [];
        foreach (['who', 'where', 'terms'] as $f) {
            if ($a->isLocked($f) || ! $b) {
                continue;
            }
            $have = array_flip(array_map([self::class, 'norm'], $a->$f ?? []));
            $more = array_values(array_filter($b->$f ?? [], fn ($x) => ! isset($have[self::norm($x)])));
            if ($more) {
                $a->$f = array_slice([...($a->$f ?? []), ...$more], 0, $f === 'terms' ? 24 : 20);
                if ($f !== 'terms') {
                    $added[$f] = $more;
                }
            }
        }
        if (! $a->isLocked('from_date') && $b?->from_date && (! $a->from_date || $b->from_date->lt($a->from_date))) {
            $a->from_date = $b->from_date;
            $added['from_date'] = $b->from_date->toDateString();
        }
        $dropped = [];
        if (! $a->isLocked('excludes')) {
            $merged = $from->title.' '.($b?->event ?? '');
            foreach ($a->excludes ?? [] as $x) {
                if ($this->phraseHits(self::phrase($x), ' '.self::norm($merged).' ')) {
                    $dropped[] = $x;
                }
            }
            $a->excludes = array_values(array_diff($a->excludes ?? [], $dropped));
        }
        $a->widened_at = now();
        $a->save();
        $this->entities($a);
        StoryEntity::where('story_id', $from->id)->delete();
        $this->log($into->id, 'merge', 'code', array_filter(['from' => $from->id, 'from_title' => $from->title] + $added + ['dropped_excludes' => $dropped]));
    }

    /**
     * A merge undone (Stories::unmerge): the surviving story's scope is rebuilt from its own evidence again (who, where,
     * terms, and the start date when the merge had moved it), the excluded phrases the merge dropped come back, and the
     * story given back its own coverage gets a scope of its own again. Locked fields are left alone. Logged.
     */
    public function unwiden(Story $from, ?Story $into): void
    {
        if ($into && ($a = StoryScope::where('story_id', $into->id)->first())) {
            $merge = StoryScopeChange::where('story_id', $into->id)->where('change', 'merge')->latest('id')->get()
                ->first(fn ($c) => (int) ($c->detail['from'] ?? 0) === $from->id);
            $back = $merge->detail['dropped_excludes'] ?? [];
            if ($back && ! $a->isLocked('excludes')) {
                $a->excludes = array_values(array_unique([...($a->excludes ?? []), ...$back]));
            }
            if (isset($merge->detail['from_date']) && ! $a->isLocked('from_date')) {
                $a->from_date = $this->built($into)['from_date'];
            }
            $a->save();
            $this->refresh($into);
            $this->log($into->id, 'unmerge', 'hand', array_filter(['from' => $from->id, 'excludes_back' => $back]));
        }
        if ($from->confirmed_at || StoryScope::where('story_id', $from->id)->exists()) {
            $this->refresh($from);
        }
    }

    /** Edit a scope by hand: the fields given are set and locked (code and the model leave them alone from now on). */
    public function edit(Story $s, array $fields, string $why = ''): StoryScope
    {
        $scope = StoryScope::where('story_id', $s->id)->first() ?? $this->refresh($s);
        $fields = array_intersect_key($fields, array_flip(['event', 'who', 'where', 'from_date', 'until_date', 'includes', 'excludes', 'terms']));
        $scope->fill($fields);
        $scope->locked = array_values(array_unique([...($scope->locked ?? []), ...array_keys($fields)]));
        if (isset($fields['event'])) {
            $scope->by = 'hand';
        }
        $scope->save();
        $this->entities($scope);
        $this->log($s->id, 'hand', 'hand', ['fields' => $fields, 'why' => $why]);

        return $scope;
    }

    private function log(int $storyId, string $change, ?string $by, array $detail): void
    {
        StoryScopeChange::create(['story_id' => $storyId, 'change' => $change, 'by' => $by, 'detail' => $detail]);
    }

    // --- the membership test -----------------------------------------------------------------------------------------

    /**
     * Does a text (a headline, its summary) fall inside a scope? Pure code, two measures with their reasons:
     *  - `score`, the points of SCORE: how much the text has in common with the scope; below `release` it is OUTSIDE.
     *  - `specific`, the weights of SPECIFIC: how much of that says it is THIS story; INSIDE needs `attach` of it, at least
     *    `anchor` from names and places, a name or place in the title ($title; the whole text when not given), no
     *    country of another place, no excluded phrase, and a date inside the window.
     * Otherwise unsure. Rarity is the number of live stories holding each name (frequency(); 1 when unknown).
     *
     * @return array{score: float, specific: float, reasons: string[], verdict: string}
     */
    public function fits(StoryScope $scope, string $text, mixed $date = null, ?array $countries = null, ?string $title = null): array
    {
        $p = $scope->prepared();
        $r = self::SCORE;
        $sp = self::SPECIFIC;
        $c = config('engine.stories.scope');
        $norm = ' '.self::norm($text).' ';
        $head = $title === null ? $norm : ' '.self::norm($title).' ';
        $score = $specific = $anchor = 0.0;
        $why = $parts = [];
        $veto = false;
        $inTitle = false;

        // names: one weight per thing named ("Huang" names Alice and Jensen Huang once); the longer wins ("vox party" over "vox")
        $hits = [];
        foreach ($p['who'] as $full => $surname) {
            $token = str_contains($norm, " {$full} ") ? $full : ($surname && str_contains($norm, " {$surname} ") ? $surname : null);
            if ($token !== null) {
                $w = $this->rarity($full) * ($token === $full ? 1 : $sp['surname']);
                $hits[$token] = isset($hits[$token]) && $hits[$token][1] >= $w ? $hits[$token] : [$full, $w];
            }
        }
        $hits = array_filter($hits, fn ($h, $t) => ! collect(array_keys($hits))->contains(fn ($o) => $o !== $t && str_contains(" {$o} ", " {$t} ")), ARRAY_FILTER_USE_BOTH);
        if ($hits) {
            $score += min($r['who_max'], $r['who'] + $r['who_more'] * (count($hits) - 1));
            $why[] = 'names '.implode(', ', array_slice(array_column($hits, 0), 0, 3));
            foreach ($hits as $t => [$full, $w]) {
                $anchor += $w;
                $parts[$full] = $w;
                $inTitle = $inTitle || str_contains($head, " {$t} ");
            }
        }
        $place = collect($p['places'])->filter(fn ($x) => str_contains($norm, " {$x} "))->sortByDesc(fn ($x) => $this->rarity($x))->values()->all();
        $countries ??= Gazetteer::countries($text);
        $agree = array_values(array_intersect($countries, $p['countries']));
        if ($place) {
            $score += $r['place'];
            $why[] = 'place '.$place[0];
            $anchor += $parts[$place[0]] = $this->rarity($place[0]);
            $inTitle = $inTitle || collect($place)->contains(fn ($x) => str_contains($head, " {$x} "));
        } elseif ($countries && $p['countries']) {
            if ($agree) {
                $score += $r['country'];
                $why[] = 'country '.$agree[0];
            } else {
                $score += $r['wrong_place'];
                $why[] = 'wrong place: '.implode(', ', array_slice($countries, 0, 2));
                $veto = true;
            }
        }
        if ($agree && ($w = min($sp['country_max'], $this->rarity(self::norm($agree[0])) / 2)) > 0) {
            $parts[$agree[0]] = $w;
        }
        if ($date) {
            $d = Carbon::parse($date)->startOfDay();
            $slack = (int) ($c['slack_days'] ?? 1);
            if (($scope->from_date && $d->lt($scope->from_date->copy()->subDays($slack))) || ($scope->until_date && $d->gt($scope->until_date->copy()->addDays($slack)))) {
                $score += $r['outside_dates'];
                $why[] = 'outside the dates ('.$d->format('M j').')';
                $veto = true;
            } else {
                $score += $r['dates'];
                $why[] = 'inside the dates';
            }
        }
        $words = array_keys(Stories::words($text));
        if ($shared = array_values(array_intersect($p['terms'], $words))) {
            $score += min($r['terms_max'], $r['term'] * count($shared));
            $why[] = 'shares '.implode(', ', array_slice($shared, 0, 4));
            // a term that is one of the scope's names or a country is the same reason again, not another one
            $own = array_filter($shared, fn ($w) => ! isset($p['names'][$w]) && ! Gazetteer::place($w));
            if ($own) {
                $parts['terms'] = min($sp['terms_max'], $sp['term'] * count($own));
            }
        }
        foreach ($p['includes'] as [$phrase, $ws]) {
            if ($this->phraseHits($ws, $norm)) {
                $score += $r['includes'];
                $why[] = "includes \"{$phrase}\"";
                $parts['includes'] = $sp['includes'];
                break;
            }
        }
        foreach ($p['excludes'] as [$phrase, $ws]) {
            if ($this->phraseHits($ws, $norm)) {
                $score += $r['excludes'];
                $why[] = "EXCLUDED \"{$phrase}\"";
                $veto = true;
                break;
            }
        }
        $score = round($score, 2);
        $specific = round(array_sum($parts), 2);
        if ($parts) {
            $why[] = "specific {$specific} (".implode(', ', array_map(fn ($k, $v) => "{$k} ".round($v, 2), array_keys($parts), $parts)).')'
                .($hits || $place ? ($inTitle ? '' : '; none in the title') : '');
        }
        $inside = ! $veto && $specific >= $c['attach'] && $anchor >= $sp['anchor'] && $inTitle;

        return ['score' => $score, 'specific' => $specific, 'reasons' => $why ?: ['nothing in common'],
            'verdict' => $inside ? 'inside' : ($score < $c['release'] ? 'outside' : 'unsure')];
    }

    /**
     * What a name or place says about which story a headline belongs to: SPECIFIC['rare'] by the number of live
     * stories that hold it (1.5 when only one does; nothing when 6 or more do: Donald Trump, the United States, Israel).
     */
    public function rarity(string $norm): float
    {
        $n = max(1, $this->frequency()[$norm] ?? 1);
        foreach (self::SPECIFIC['rare'] as $max => $w) {
            if ($n <= $max) {
                return $w;
            }
        }

        return 0.0;
    }

    /** In how many live, confirmed stories each entity is: [norm => stories]. Worked out once per instance (one run). */
    public function frequency(): array
    {
        return $this->df ??= StoryEntity::whereIn('story_id', Story::live()->whereNotNull('confirmed_at')->select('id'))
            ->selectRaw('norm, count(distinct story_id) n')->groupBy('norm')->pluck('n', 'norm')->map(fn ($n) => (int) $n)->all();
    }

    /** Use these entity counts instead (the replay of real samples, which has no database of its own). */
    public function useFrequency(?array $df): static
    {
        $this->df = $df;

        return $this;
    }

    private ?array $df = null;

    /** A phrase as the words that must all appear ("the 2023 election" → 2023, election). */
    public static function phrase(string $phrase): array
    {
        return array_values(array_filter(explode(' ', self::norm($phrase)), fn ($w) => strlen($w) >= 3 && ! in_array($w, self::PHRASE_STOP, true)));
    }

    private function phraseHits(array $words, string $paddedNorm): bool
    {
        return $words && collect($words)->every(fn ($w) => str_contains($paddedNorm, " {$w} ") || (strlen($w) >= 5 && str_contains($paddedNorm, " {$w}")));
    }

    // --- use 1: attaching new headlines (called from Stories::build) -------------------------------------------------

    /**
     * The scopes of live, confirmed stories with a word index (who, places, terms → story ids), so the grouping can
     * test each unassigned headline against the few scopes it could belong to instead of all of them.
     *
     * @return array{scopes: Collection<int, StoryScope>, index: array<string, int[]>}
     */
    public function live(): array
    {
        $ids = Story::live()->whereNotNull('confirmed_at')->pluck('id');
        $this->df = null;   // counted again for this run

        return $this->indexed(StoryScope::whereIn('story_id', $ids)->get()->keyBy('story_id'));
    }

    /** Scopes (keyed by story id) with their word index, as live() gives them. */
    public function indexed(Collection $scopes): array
    {
        $index = [];
        foreach ($scopes as $id => $scope) {
            foreach ($scope->prepared()['keys'] as $k) {
                $index[$k][] = $id;
            }
        }

        return ['scopes' => $scopes, 'index' => $index];
    }

    /**
     * The live story whose scope a headline is inside: [story id, fit] or null. When a second story is inside nearly as
     * specifically (within SPECIFIC['ambiguous']), neither: the headline names what several stories share (three
     * Spain-election stories, two Gaza stories), and which one it belongs to is the merge's question, not this one's.
     */
    public function best(array $live, string $text, mixed $date, ?array $countries = null, array $excluded = [], ?string $title = null): ?array
    {
        $hits = [];
        foreach (array_keys(Stories::words($text)) as $w) {
            foreach ($live['index'][$w] ?? [] as $id) {
                $hits[$id] = ($hits[$id] ?? 0) + 1;
            }
        }
        $inside = [];
        $countries ??= $hits ? Gazetteer::countries($text) : [];   // once per headline, not once per scope
        foreach (array_keys($hits) as $id) {
            if (in_array($id, $excluded, true)) {
                continue;
            }
            $fit = $this->fits($live['scopes'][$id], $text, $date, $countries, $title);
            if ($fit['verdict'] === 'inside') {
                $inside[] = [$id, $fit];
            }
        }
        usort($inside, fn ($a, $b) => [$b[1]['specific'], $b[1]['score']] <=> [$a[1]['specific'], $a[1]['score']]);
        if (count($inside) > 1 && $inside[1][1]['specific'] >= $inside[0][1]['specific'] - self::SPECIFIC['ambiguous']) {
            return null;
        }

        return $inside[0] ?? null;
    }

    public static function acting(): bool
    {
        return \App\Support\Modes::acting(self::PIECE);   // the review page's switch, else STORIES_SCOPE_MODE
    }

    // --- use 2: strays -------------------------------------------------------------------------------------------------

    /**
     * Headlines inside a story that clearly fall outside its scope. Pinned ones (placed by a merge or by hand) are
     * never strays. When more than half of a story would go, the scope is more likely wrong than the story: nothing is
     * flagged, and that is returned as `suspect` instead.
     *
     * @return array{strays: array<int, array{headline: Headline, fit: array}>, suspect: bool, total: int}
     */
    public function strays(Story $s, StoryScope $scope): array
    {
        $pinned = StoryItem::where('story_id', $s->id)->where('item_type', 'headline')->where('pinned', true)->pluck('item_id')->flip();
        $heads = $s->headlines()->get(['id', 'title', 'title_en', 'summary', 'published_at']);
        $out = [];
        foreach ($heads as $h) {
            if (isset($pinned[$h->id])) {
                continue;
            }
            $fit = $this->fits($scope, $this->text($h), $h->published_at, null, $h->englishTitle());
            if ($fit['verdict'] === 'outside') {
                $out[] = ['headline' => $h, 'fit' => $fit];
            }
        }
        $suspect = $heads->count() >= 2 && count($out) > $heads->count() / 2;

        return ['strays' => $suspect ? [] : $out, 'suspect' => $suspect, 'total' => $heads->count()];
    }

    /** What of a headline is tested against a scope: its title and, when there is one, its feed summary. */
    public function text(Headline $h): string
    {
        return $h->englishTitle().(mb_strlen((string) $h->summary) >= 40 ? '. '.Str::limit($h->summary, 400, '') : '');
    }

    // --- the code part of a run (stories:scopes) -------------------------------------------------------------------

    /**
     * Bring scopes up to date for the live, confirmed stories (code only, no model), then flag the strays: in advise
     * mode recorded in `advice` (piece scopes, action release), in act mode released (never a pinned item).
     * $dry: work everything out, write nothing.
     */
    public function run(bool $dry = false): array
    {
        $c = config('engine.stories.scope');
        $act = self::acting() && ! $dry;
        $stories = Story::live()->whereNotNull('confirmed_at')->where('importance', '>', 0)->orderByDesc('importance')->limit($c['among'])->get();
        $scopes = StoryScope::whereIn('story_id', $stories->pluck('id'))->get()->keyBy('story_id');
        $n = ['stories' => $stories->count(), 'built' => 0, 'created' => 0, 'strays' => 0, 'released' => 0, 'suspect' => 0];
        $lines = [];
        foreach ($stories as $s) {
            $scope = $scopes[$s->id] ?? null;
            if ($this->stale($s, $scope)) {
                $n['created'] += $scope ? 0 : 1;
                $scope = $this->refresh($s, ! $dry);
                $n['built']++;
            }
            $st = $this->strays($s, $scope);
            if ($st['suspect']) {
                $n['suspect']++;
                $lines[] = "story {$s->id}: most headlines fall outside its scope; the scope is suspect, nothing flagged";
                $dry || Advice::note(self::PIECE, 'scope_suspect', 'story', $s->id, ['story' => $s->title, 'event' => $scope->event, 'headlines' => $st['total']]);

                continue;
            }
            $gone = 0;
            foreach ($st['strays'] as ['headline' => $h, 'fit' => $fit]) {
                $n['strays']++;
                $lines[] = "release {$h->id} from story {$s->id} ({$fit['score']}: ".implode('; ', $fit['reasons']).'): '.mb_substr($h->englishTitle(), 0, 80);
                if ($dry) {
                    continue;
                }
                $detail = ['story_id' => $s->id, 'story' => $s->title, 'headline' => $h->englishTitle(), 'score' => $fit['score'], 'reasons' => $fit['reasons']];
                $release = $act && ! Advice::rejected(self::PIECE, 'release', 'headline', $h->id, $detail);   // never what was rejected on /review
                if ($release) {
                    Stories::release($h->id);
                    $n['released']++;
                    $gone++;
                }
                Advice::note(self::PIECE, 'release', 'headline', $h->id, $detail, $release);
            }
            if ($gone) {
                $s->update(['written_at' => null]);   // told again without them
            }
        }

        return ['mode' => $dry ? 'dry' : ($act ? 'act' : 'advise')] + $n + ['lines' => $lines];
    }

    // --- the model's part (Jobs\ScopeStories) ------------------------------------------------------------------------

    /** Scopes the model should write (again): first confirmed with evidence, or widened since it last wrote. Most important first. */
    public function due(int $n): Collection
    {
        return StoryScope::join('stories', 'stories.id', '=', 'story_scopes.story_id')->whereNull('stories.merged_into')->whereNotNull('stories.confirmed_at')
            ->where('stories.last_seen_at', '>=', now()->subHours(72))
            ->where(fn ($q) => $q->whereNull('story_scopes.asked_at')->orWhereColumn('story_scopes.widened_at', '>', 'story_scopes.asked_at')
                ->orWhereColumn('stories.developed_at', '>', 'story_scopes.asked_at'))
            ->orderByDesc('stories.importance')->select('story_scopes.*')->limit($n * 4)->get()
            ->filter(fn (StoryScope $sc) => ! ($sc->isLocked('event') && $sc->isLocked('includes') && $sc->isLocked('excludes'))
                && (StoryFact::where('story_id', $sc->story_id)->exists() || FactCard::where('story_id', $sc->story_id)->exists()))
            ->take($n)->values();
    }

    /** Ask the model about the scopes that are due (at most `per_run`). Never throws. Returns how many were written. */
    public function ask(Analyst $llm, ?int $max = null): int
    {
        $done = 0;
        foreach ($this->due($max ?? config('engine.stories.scope.per_run')) as $scope) {
            try {
                $done += $this->askOne($llm, $scope) ? 1 : 0;
            } catch (Throwable $e) {
                logger()->warning("scope {$scope->story_id}: ".$e->getMessage());   // asked again next run
            }
        }

        return $done;
    }

    /**
     * One narrow question: given what code knows (who, where, dates) and the evidence, write the event in one sentence
     * and up to four short phrases each for inside and outside. Checked by code, one retry, else the title stays.
     */
    public function askOne(Analyst $llm, StoryScope $scope): bool
    {
        $s = Story::find($scope->story_id);
        if (! $s) {
            return false;
        }
        $why = ! $scope->asked_at ? 'first' : ($scope->widened_at && $scope->widened_at > $scope->asked_at ? 'merge' : 'development');
        $facts = $s->facts()->orderByRaw("tier = 'data' desc")->latest()->limit(10)->pluck('text');
        $cards = $s->cards()->latest()->limit(4)->pluck('summary');
        $heads = $s->headlines()->orderByDesc('published_at')->limit(8)->get()->map->englishTitle();
        $user = 'WHO (from the articles): '.(implode('; ', $scope->who ?? []) ?: 'none listed')."\n"
            .'WHERE: '.(implode('; ', $scope->where ?? []) ?: 'none listed')."\n"
            .'DATES: from '.($scope->from_date?->format('Y-m-d') ?? 'unknown').($scope->until_date ? ' until '.$scope->until_date->format('Y-m-d') : ', still open')."\n"
            .'TITLE: '.$s->title."\n"
            .($s->known ? "WHAT WE KNOW:\n- ".implode("\n- ", $s->known)."\n" : '')
            .($facts->isNotEmpty() ? "FACTS:\n- ".$facts->implode("\n- ")."\n" : '')
            .($cards->isNotEmpty() ? "FROM ARTICLES:\n- ".$cards->implode("\n- ")."\n" : '')
            ."HEADLINES:\n- ".$heads->implode("\n- ");
        $system = 'You set the BOUNDARY of one news story, so later questions about it can be checked against what you write. '
            .'event = ONE sentence (at most 30 words) saying what this story is about: the one event and its direct developments '
            .'(who did what, where), using only names and numbers that appear in the material. '
            .'includes = up to 4 short phrases (2 to 6 words) for what belongs inside it (its direct developments and reactions to it). '
            .'excludes = up to 4 short phrases for nearby things that are NOT this story (an earlier or different event, the same people '
            .'doing something else, the wider situation). Phrases, not sentences.';
        $schema = ['type' => 'object', 'required' => ['event', 'includes', 'excludes'], 'properties' => [
            'event' => ['type' => 'string'], 'includes' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 4],
            'excludes' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 4]]];

        $r = $llm->ask('stories.scope', $system, $user, 220, $schema, 0.1);
        $a = json_decode($r['content'] ?? '', true);
        $problems = $this->problems($a, $user);
        if ($problems) {
            $r2 = $llm->ask('stories.scope', $system, $user."\n\nYOUR PREVIOUS ANSWER:\n".json_encode($a, JSON_UNESCAPED_UNICODE)
                ."\n\nYOUR ANSWER HAD PROBLEMS. Write it again with these fixed, and change nothing that was right:\n- ".implode("\n- ", $problems), 220, $schema, 0.1);
            $a2 = json_decode($r2['content'] ?? '', true);
            $second = $this->problems($a2, $user);
            if (is_array($a2) && count($second) <= count($problems)) {
                [$a, $r, $problems] = [$a2, $r2, $second];
            }
        }
        $a = is_array($a) ? $a : [];
        $eventOk = ! $this->eventProblems((string) ($a['event'] ?? ''), $user);
        $keep = fn ($list) => array_values(array_slice(array_filter(array_map(fn ($x) => trim((string) $x, " .;\"'"), is_array($list) ? $list : []),
            fn ($x) => $this->phraseOk($x)), 0, 4));
        $set = [];
        if (! $scope->isLocked('event')) {
            $set['event'] = $eventOk ? trim($a['event']) : $s->title;   // a bad answer: the code-built event (the title)
            $set['by'] = $eventOk ? ($r['model'] ?? $llm->lastModel ?? 'model') : 'code';
        }
        foreach (['includes', 'excludes'] as $f) {
            if (! $scope->isLocked($f)) {
                $set[$f] = $keep($a[$f] ?? []);
            }
        }
        $scope->fill($set + ['asked_at' => now()])->save();
        $this->log($s->id, $why === 'development' ? 'development' : 'model', $set['by'] ?? 'code', array_filter(['reason' => $why, 'event' => $set['event'] ?? null,
            'includes' => $set['includes'] ?? null, 'excludes' => $set['excludes'] ?? null, 'problems' => $problems ?: null, 'fallback' => $eventOk ? null : true]));

        return true;
    }

    /** What is wrong with a scope answer, as sentences the model can act on (empty = fine). */
    public function problems(mixed $a, string $evidence): array
    {
        if (! is_array($a) || ! isset($a['event'])) {
            return ['Answer with JSON: event (one sentence), includes and excludes (lists of short phrases).'];
        }
        $out = $this->eventProblems((string) $a['event'], $evidence);
        foreach (['includes', 'excludes'] as $f) {
            $list = is_array($a[$f] ?? null) ? $a[$f] : [];
            if (count($list) > 4) {
                $out[] = "Give at most 4 {$f}.";
            }
            foreach ($list as $x) {
                if (! $this->phraseOk((string) $x)) {
                    $out[] = '"'.Str::limit((string) $x, 60)."\" in {$f} is not a short phrase: use 2 to 6 words.";
                }
            }
        }
        $both = array_intersect(array_map([self::class, 'norm'], (array) ($a['includes'] ?? [])), array_map([self::class, 'norm'], (array) ($a['excludes'] ?? [])));
        if ($both) {
            $out[] = 'The same phrase cannot be both inside and outside: '.implode(', ', $both).'.';
        }

        return $out;
    }

    private function eventProblems(string $event, string $evidence): array
    {
        $event = trim($event);
        $out = [];
        if ($event === '' || str_word_count($event) > 40 || preg_match_all('/[.!?](\s+\p{Lu}|\s*$)/u', $event) > 1) {
            $out[] = 'The event must be ONE sentence of at most 30 words.';
        }
        foreach ((new StoryCheck)->unsupportedNumbers($event, $evidence) as $n) {
            $out[] = "The number {$n} is not in the material. Use only numbers given there.";
        }
        if ($names = $this->unknownNames($event, $evidence)) {
            $out[] = 'These names are not in the material: '.implode(', ', $names).'. Use only names given there.';
        }

        return $out;
    }

    private function phraseOk(string $x): bool
    {
        $w = str_word_count(Str::ascii($x));

        return $w >= 1 && $w <= 8 && mb_strlen($x) <= 60;
    }

    /** Capitalised words of $text (not starting a sentence) that $sources does not have (the first five letters are enough). */
    public function unknownNames(string $text, string $sources): array
    {
        $src = strtolower(Str::ascii($sources));
        preg_match_all('/(?<![.!?:;"“(]\s)(?<!^)\b\p{Lu}[\p{L}\'’-]{3,}/u', trim($text), $m);
        $out = [];
        foreach ($m[0] as $w) {
            $f = preg_replace('/(\'|’)s$/', '', strtolower(Str::ascii($w)));
            if (! str_contains($src, $f) && ! (strlen($f) > 5 && str_contains($src, substr($f, 0, 5)))) {
                $out[] = $w;
            }
        }

        return array_values(array_unique($out));
    }
}
