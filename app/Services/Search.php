<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Headline;
use App\Models\Setting;
use App\Models\Story;
use App\Models\StoryFact;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Full-text search over everything written down: headlines with their feed summaries, kept articles, facts and
 * stories, in each database's own full-text search: SQLite FTS5 (word stems: quake, quakes; accents ignored; bm25
 * ranking), PostgreSQL tsvector (English stems, ts_rank); MySQL/MariaDB match words with LIKE (word parts, so quake
 * finds quakes; case and accents ignored by their collation), ranked by where the words are: InnoDB's FULLTEXT index
 * sees only committed rows and matches whole words only. `index()` keeps it up to date (every 10 minutes, only what changed); `find()` searches;
 * `terms()` gives a story's distinctive words: frequent in it, rare elsewhere.
 */
class Search
{
    public const KINDS = ['headline', 'article', 'fact', 'story'];

    /** Bring the index up to date. Returns rows written per kind. */
    public function index(bool $all = false): array
    {
        if ($all) {
            DB::statement('DELETE FROM search_index');
            Setting::put('search_indexed_at', null);
        }
        $since = Setting::get('search_indexed_at');
        $from = $since ? Carbon::parse($since)->subMinute() : Carbon::createFromTimestamp(0);
        $started = now();
        $n = array_fill_keys(self::KINDS, 0);

        Headline::where('updated_at', '>=', $from)->orderBy('id')->chunk(1000, function ($rows) use (&$n) {
            $this->write('headline', $rows->map(fn (Headline $h) => [$h->id, $h->englishTitle(), mb_strlen((string) $h->summary) >= 40 ? $h->summary : '', $h->published_at]));
            $n['headline'] += $rows->count();
        });
        Article::where('updated_at', '>=', $from)->orderBy('id')->chunk(200, function ($rows) use (&$n) {
            $this->write('article', $rows->map(fn (Article $a) => [$a->id, $a->title, $a->text, $a->published_at]));
            $n['article'] += $rows->count();
        });
        StoryFact::where('updated_at', '>=', $from)->orderBy('id')->chunk(1000, function ($rows) use (&$n) {
            $this->write('fact', $rows->map(fn (StoryFact $f) => [$f->id, '', $f->text, $f->created_at]));
            $n['fact'] += $rows->count();
        });
        Story::where('updated_at', '>=', $from)->orderBy('id')->chunk(500, function ($rows) use (&$n) {
            $live = $rows->whereNull('merged_into');
            $this->forget('story', $rows->whereNotNull('merged_into')->pluck('id')->all());
            $this->write('story', $live->map(fn (Story $s) => [$s->id, $s->title, implode(' ', $s->known ?? []), $s->last_seen_at]));
            $n['story'] += $live->count();
        });
        // what was pruned from the tables leaves the index too
        foreach (['headline' => 'headlines', 'article' => 'articles', 'fact' => 'story_facts', 'story' => 'stories'] as $kind => $table) {
            $ref = DB::getDriverName() === 'sqlite' ? 'CAST(ref AS INTEGER)' : 'ref';
            DB::statement("DELETE FROM search_index WHERE kind = ? AND {$ref} NOT IN (SELECT id FROM {$table})", [$kind]);
        }
        Setting::put('search_indexed_at', $started->toIso8601String());

        return $n;
    }

    /**
     * Search. Words are all required; if nothing has them all, any of them ($any = false: all or nothing, for callers
     * that would rather find nothing than something with one word in common). Newest and most relevant first.
     *
     * @return array<int, array{kind: string, ref: int, title: string, snippet: string, at: ?string, score: float}>
     */
    public function find(string $q, ?array $kinds = null, int $limit = 20, ?\Carbon\CarbonInterface $since = null, bool $any = true): array
    {
        $words = $this->words($q);
        if (! $words) {
            return [];
        }
        foreach ($any ? [true, false] : [true] as $all) {
            [$where, $bind, $score, $snippet, $selectBind] = $this->matching($words, $all);
            $rows = DB::table('search_index')
                ->selectRaw("kind, ref, title, body, at, {$snippet} AS snippet, {$score} AS score", $selectBind)
                ->whereRaw($where, $bind)
                ->when($kinds, fn ($x) => $x->whereIn('kind', $kinds))
                ->when($since, fn ($x) => $x->where('at', '>=', $since->toDateTimeString()))
                ->orderByDesc('score')->limit($limit)->get();
            if ($rows->isNotEmpty()) {
                break;
            }
        }

        return $rows->map(fn ($r) => ['kind' => $r->kind, 'ref' => (int) $r->ref, 'title' => $r->title,
            'snippet' => $r->snippet ?? self::snippet((string) $r->body, $words), 'at' => $r->at, 'score' => round((float) $r->score, 2)])->all();
    }

    /**
     * The database's own matching: [where, its bindings, the score expression (higher is better), the snippet
     * expression ('NULL': made in PHP), the select's bindings]. Words are letters and digits only (words()), and
     * still go in as bindings.
     */
    private function matching(array $words, bool $all): array
    {
        switch (DB::getDriverName()) {
            case 'sqlite':
                return ['search_index MATCH ?', [implode($all ? ' ' : ' OR ', array_map(fn ($w) => '"'.$w.'"', $words))],
                    '-bm25(search_index, 4.0, 1.0)', "snippet(search_index, 1, '[', ']', ' … ', 18)", []];
            case 'pgsql':
                $q = implode($all ? ' & ' : ' | ', $words);

                return ["doc @@ to_tsquery('english', ?)", [$q], "ts_rank(doc, to_tsquery('english', ?)) * 10",
                    "ts_headline('english', body, to_tsquery('english', ?), 'StartSel=[, StopSel=], MaxWords=18, MinWords=6, MaxFragments=1, FragmentDelimiter=\" … \"')", [$q, $q]];
            default:
                $likes = array_map(fn ($w) => '%'.addcslashes(self::stem($w), '%_\\').'%', $words);
                $where = implode($all ? ' AND ' : ' OR ', array_fill(0, count($words), '(title LIKE ? OR body LIKE ?)'));
                $score = implode(' + ', array_fill(0, count($words), '(CASE WHEN title LIKE ? THEN 4 ELSE 0 END) + (CASE WHEN body LIKE ? THEN 1 ELSE 0 END)'));
                $pairs = array_merge(...array_map(fn ($l) => [$l, $l], $likes));

                return ["({$where})", $pairs, "({$score})", 'NULL', $pairs];
        }
    }

    /** A light English stem for LIKE matching (a word part is enough): earthquakes → earthquak, stories → stor. */
    public static function stem(string $w): string
    {
        if (mb_strlen($w) < 5) {
            return $w;
        }

        return preg_replace('/(ies|ing|ed|es|s)$/u', '', $w, 1) ?: $w;
    }

    /** A snippet made in PHP (for databases without one): about 18 words around the first match, matches in [ ]. */
    public static function snippet(string $text, array $words, int $size = 18): string
    {
        $tokens = preg_split('/\s+/u', trim($text)) ?: [];
        if (! $tokens || $tokens === ['']) {
            return '';
        }
        $stems = array_map([self::class, 'stem'], $words);
        $hit = function ($t) use ($stems) {
            $t = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $t));

            return $t !== '' && array_filter($stems, fn ($s) => str_starts_with($t, $s)) !== [];
        };
        $first = 0;
        foreach ($tokens as $i => $t) {
            if ($hit($t)) {
                $first = $i;
                break;
            }
        }
        $from = max(0, $first - intdiv($size, 3));
        $part = array_map(fn ($t) => $hit($t) ? "[{$t}]" : $t, array_slice($tokens, $from, $size));

        return ($from > 0 ? '… ' : '').implode(' ', $part).($from + $size < count($tokens) ? ' …' : '');
    }

    /** How many indexed texts have this word (any form of it). */
    public function count(string $word, ?array $kinds = null): int
    {
        $w = $this->words($word);

        if (! $w) {
            return 0;
        }
        [$where, $bind] = $this->matching([$w[0]], true);

        return DB::table('search_index')->whereRaw($where, $bind)->when($kinds, fn ($x) => $x->whereIn('kind', $kinds))->count();
    }

    /**
     * A story's distinctive words, heaviest first: [word => weight 0-1, …]. A word counts for how often the story's
     * own texts use it (its headlines, summaries, articles and facts) and against how common it is everywhere else.
     */
    public function terms(Story $s, int $n = 24): array
    {
        return Cache::remember("story_terms:{$s->id}:".$s->updated_at?->getTimestamp(), 3600, function () use ($s, $n) {
            $heads = $s->headlines()->get(['id', 'title', 'title_en', 'summary']);
            $text = $s->title.' '.implode(' ', $s->known ?? []).' '.$heads->map(fn ($h) => $h->englishTitle().' '.(mb_strlen((string) $h->summary) >= 40 ? $h->summary : ''))->implode(' ')
                .' '.Article::whereIn('headline_id', $heads->pluck('id'))->pluck('text')->implode(' ').' '.$s->facts()->pluck('text')->implode(' ');
            $tf = [];
            foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(\Illuminate\Support\Str::ascii($text))) as $w) {
                if (mb_strlen($w) >= 4 && ! is_numeric($w) && ! isset(self::STOP[$w])) {
                    $tf[$w] = ($tf[$w] ?? 0) + 1;
                }
            }
            arsort($tf);
            $total = max(1, (int) DB::table('search_index')->count());
            $scored = [];
            foreach (array_slice($tf, 0, 70, true) as $w => $c) {
                if ($c < 2) {
                    continue;
                }
                $scored[$w] = (1 + log($c)) * log($total / (1 + $this->count($w)));
            }
            arsort($scored);
            $top = array_slice($scored, 0, $n, true);
            $max = max(1e-9, ...array_values($top ?: [1]));

            return array_map(fn ($v) => round(max(0, $v) / $max, 2), $top);
        });
    }

    /** Words everyone uses, that say nothing about a story. */
    private const STOP = ['that' => 1, 'this' => 1, 'with' => 1, 'from' => 1, 'have' => 1, 'were' => 1, 'been' => 1, 'their' => 1, 'they' => 1, 'which' => 1, 'would' => 1,
        'about' => 1, 'after' => 1, 'before' => 1, 'there' => 1, 'what' => 1, 'when' => 1, 'where' => 1, 'will' => 1, 'more' => 1, 'than' => 1, 'also' => 1, 'said' => 1,
        'says' => 1, 'into' => 1, 'over' => 1, 'could' => 1, 'other' => 1, 'some' => 1, 'most' => 1, 'such' => 1, 'only' => 1, 'while' => 1, 'since' => 1, 'being' => 1,
        'those' => 1, 'these' => 1, 'them' => 1, 'then' => 1, 'were' => 1, 'year' => 1, 'years' => 1, 'last' => 1, 'first' => 1, 'told' => 1, 'according' => 1, 'news' => 1,
        'report' => 1, 'reports' => 1, 'reported' => 1, 'people' => 1, 'just' => 1, 'many' => 1, 'much' => 1, 'made' => 1, 'make' => 1, 'does' => 1, 'during' => 1,
        'against' => 1, 'between' => 1, 'through' => 1, 'under' => 1, 'still' => 1, 'should' => 1, 'because' => 1, 'including' => 1, 'monday' => 1, 'tuesday' => 1,
        'wednesday' => 1, 'thursday' => 1, 'friday' => 1, 'saturday' => 1, 'sunday' => 1, 'para' => 1, 'como' => 1, 'esta' => 1, 'este' => 1, 'pero' => 1, 'sobre' => 1,
        'entre' => 1, 'desde' => 1, 'tras' => 1, 'ante' => 1, 'have' => 1, 'your' => 1, 'here' => 1, 'time' => 1, 'week' => 1, 'days' => 1, 'both' => 1, 'even' => 1];

    private function words(string $q): array
    {
        return array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($q)), fn ($w) => mb_strlen($w) >= 2));
    }

    /** @param  iterable<array{0: int, 1: string, 2: string, 3: mixed}>  $rows */
    private function write(string $kind, iterable $rows): void
    {
        $rows = collect($rows);
        if ($rows->isEmpty()) {
            return;
        }
        DB::transaction(function () use ($kind, $rows) {
            $this->forget($kind, $rows->pluck(0)->all());
            foreach ($rows as [$id, $title, $body, $at]) {
                DB::insert('INSERT INTO search_index (title, body, kind, ref, at) VALUES (?, ?, ?, ?, ?)',
                    [(string) $title, (string) $body, $kind, $this->ref($id), $at ? Carbon::parse($at)->utc()->toDateTimeString() : null]);
            }
        });
    }

    private function forget(string $kind, array $ids): void
    {
        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('search_index')->where('kind', $kind)->whereIn('ref', array_map([$this, 'ref'], $chunk))->delete();
        }
    }

    /** ref as the index stores it: text in SQLite's FTS5 table, a number elsewhere. */
    private function ref(int|string $id): int|string
    {
        return DB::getDriverName() === 'sqlite' ? (string) $id : (int) $id;
    }
}
