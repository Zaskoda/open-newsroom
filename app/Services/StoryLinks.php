<?php

namespace App\Services;

use App\Models\Advice;
use App\Models\Story;
use App\Models\StoryLink;
use App\Models\StoryScope;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Finds stories that may be the same event told twice, asks the analyst once per pair, and merges the ones it
 * calls the same. The grouping joins headlines by shared words, so two angles on one event ("the conservatives
 * win", "the prime minister resigns") become two stories that are then told separately and contradict each other.
 *
 * Code proposes (cheap, and it never merges by itself); the model only answers one small question per pair; the
 * answer is kept in `story_links`, so no pair is asked twice and the "related" answers map how stories connect.
 */
class StoryLinks
{
    public const RELATIONS = ['same', 'related', 'unrelated'];

    private ?Scopes $scopes = null;   // one per run: it counts the entities' rarity once

    /**
     * Pairs worth asking about, most alike first: live, confirmed stories seen within two days of each other that
     * share a country (when both name one) and a good part of their wording, and have not been judged before.
     *
     * @return Collection<int, array{a: Story, b: Story, overlap: float}>
     */
    public function candidates(int $n = 3, int $among = 60): Collection
    {
        $c = config('engine.stories.merge');
        $stories = Story::live()->whereNotNull('confirmed_at')->where('importance', '>', 1)->orderByDesc('importance')->limit($among)->get();
        $words = $stories->mapWithKeys(fn (Story $s) => [$s->id => Stories::words($s->title.' '
            .$s->headlines()->orderByDesc('published_at')->limit(8)->get()->map->englishTitle()->implode(' '))]);
        // every pair already judged, either way (a bears question answered "no" does not stop this one)
        $known = StoryLink::whereIn('story_a', $stories->pluck('id'))->where('relation', '!=', 'no_bearing')->get()->mapWithKeys(fn ($l) => ["{$l->story_a}-{$l->story_b}" => true]);
        $scopes = StoryScope::whereIn('story_id', $stories->pluck('id'))->get()->keyBy('story_id');
        $act = Scopes::acting();
        $pairs = collect();
        foreach ($stories as $i => $a) {
            foreach ($stories->slice($i + 1) as $b) {
                [$lo, $hi] = [min($a->id, $b->id), max($a->id, $b->id)];
                if (isset($known["$lo-$hi"]) || abs($a->last_seen_at->diffInHours($b->last_seen_at)) > 48) {
                    continue;
                }
                if ($a->countries && $b->countries && ! array_intersect($a->countries, $b->countries)) {
                    continue;
                }
                $shared = count(array_intersect_key($words[$a->id], $words[$b->id]));
                $overlap = $shared / max(1, min(count($words[$a->id]), count($words[$b->id])));
                if ($shared >= $c['min_shared'] && $overlap >= $c['min_overlap']) {
                    $pairs->push(['a' => $a, 'b' => $b, 'overlap' => round($overlap, 2)]);
                } elseif (isset($scopes[$a->id], $scopes[$b->id]) && ($why = $this->scopesOverlap($scopes[$a->id], $scopes[$b->id], $a, $b))) {
                    // worded differently, but the same people in the same place at the same time (Services\Scopes)
                    if (Advice::rejected(Scopes::PIECE, 'propose_pair', 'story', $lo, ['with' => $hi])) {
                        continue;   // rejected on the review page
                    }
                    if ($act) {
                        $pairs->push(['a' => $a, 'b' => $b, 'overlap' => round($overlap, 2), 'scope' => $why]);
                    } else {
                        Advice::note(Scopes::PIECE, 'propose_pair', 'story', $lo, ['with' => $hi, 'a' => $a->title, 'b' => $b->title, 'shared' => $why]);
                    }
                }
            }
        }

        // pairs accepted on the review page (advice propose_pair, done by hand) are asked first, whatever their wording
        $asked = $pairs->map(fn ($p) => min($p['a']->id, $p['b']->id).'-'.max($p['a']->id, $p['b']->id))->flip();
        foreach ($this->accepted() as [$lo, $hi]) {
            if (! isset($known["$lo-$hi"]) && ! isset($asked["$lo-$hi"]) && ! StoryLink::between($lo, $hi)
                && ($a = Story::live()->find($lo)) && ($b = Story::live()->find($hi))) {
                $pairs->push(['a' => $a, 'b' => $b, 'overlap' => 0.0, 'accepted' => true]);
            }
        }

        // a pair proposed by scope has little wording in common by definition: it is given a fair place in the queue
        return $pairs->sortByDesc(fn ($p) => $p['overlap'] + (isset($p['scope']) ? 0.3 : 0) + (isset($p['accepted']) ? 10 : 0))->take($n)->values();
    }

    /**
     * Pairs proposed (by data facts or by scope) and accepted on the review page in the last four days: [lo, hi] ids.
     *
     * @return array<int, array{0: int, 1: int}>
     */
    public function accepted(): array
    {
        return Advice::where('action', 'propose_pair')->where('status', 'done')->whereNotNull('reviewed_at')->where('reviewed_at', '>=', now()->subDays(4))
            ->get()->map(fn (Advice $a) => [min($a->subject_id, (int) ($a->detail['with'] ?? 0)), max($a->subject_id, (int) ($a->detail['with'] ?? 0))])
            ->filter(fn ($p) => $p[0] > 0)->unique(fn ($p) => "{$p[0]}-{$p[1]}")->values()->all();
    }

    /**
     * Do two scopes overlap: a shared name (who) that is not common, a shared place (or country), and time windows that
     * meet (with a day of slack)? Returns what they share, or null. Names are read as fits() reads them (a country in
     * who is the country, an outlet is no name), and a name in more than 5 live stories (Donald Trump) shares nothing:
     * Scopes::rarity.
     */
    public function scopesOverlap(StoryScope $x, StoryScope $y, Story $a, Story $b): ?array
    {
        $this->scopes ??= app(Scopes::class);
        $who = array_values(array_filter(array_intersect(array_keys($x->prepared()['who']), array_keys($y->prepared()['who'])), fn ($n) => $this->scopes->rarity($n) > 0));
        $where = array_values(array_intersect($x->prepared()['places'], $y->prepared()['places']))
            ?: array_values(array_intersect($x->countries(), $y->countries()));
        if (! $who || ! $where) {
            return null;
        }
        $start = fn (StoryScope $s, Story $st) => ($s->from_date ?? $st->first_seen_at)->copy()->startOfDay()->subDay();
        $end = fn (StoryScope $s, Story $st) => ($s->until_date ?? $st->last_seen_at)->copy()->endOfDay()->addDay();
        if ($start($x, $a) > $end($y, $b) || $start($y, $b) > $end($x, $a)) {
            return null;
        }

        return ['who' => array_slice($who, 0, 3), 'where' => array_slice($where, 0, 2)];
    }

    /** Ask about the likeliest pairs and merge the ones that are the same event. Never throws. Returns stories merged away. */
    public function check(Analyst $llm, ?int $max = null): int
    {
        $c = config('engine.stories.merge');
        if (! $c['enabled']) {
            return 0;
        }
        $merged = 0;
        $gone = [];
        try {
            foreach ($this->candidates($max ?? $c['per_run']) as $p) {
                [$a, $b] = [$p['a'], $p['b']];
                if (isset($gone[$a->id]) || isset($gone[$b->id])) {
                    continue;   // one of them was merged a moment ago: next run sees the result
                }
                $relation = $this->judge($llm, $a, $b);
                if ($relation === null) {
                    continue;
                }
                StoryLink::record($a->id, $b->id, $relation, $p['overlap'], $llm->lastModel);
                if ($relation === 'same') {
                    [$keep, $fold] = $this->keeper($a, $b);
                    Stories::merge($fold, $keep);
                    $keep->update(['written_at' => null]);   // told again from all the coverage
                    $gone[$fold->id] = true;
                    $merged++;
                    logger()->info("stories merged: {$fold->id} \"{$fold->title}\" into {$keep->id} \"{$keep->title}\" (overlap {$p['overlap']})");
                }
            }
            if ($merged) {
                app(Stories::class)->refresh();
            }
        } catch (Throwable $e) {
            logger()->warning('story links: '.$e->getMessage());
        }

        return $merged;
    }

    /** One small question: how do these two stories relate? null when the answer is unusable. */
    public function judge(Analyst $llm, Story $a, Story $b): ?string
    {
        // with scopes (act mode), the question is asked against A's stated boundary instead of re-deriving it each time
        $scopes = Scopes::acting() ? StoryScope::whereIn('story_id', [$a->id, $b->id])->get()->keyBy('story_id') : collect();
        $withScopes = isset($scopes[$a->id], $scopes[$b->id]);
        $show = fn (Story $s) => 'TITLE: '.$s->title."\n".($withScopes ? "SCOPE:\n".$scopes[$s->id]->describe()."\n" : '')
            ."HEADLINES:\n".$s->headlines()->orderByDesc('published_at')->orderBy('headlines.id')->limit(6)->get()
            ->map(fn ($h) => '- '.$h->englishTitle().' ('.$h->published_at?->format('M j').')')->implode("\n");
        $r = $llm->ask('stories.same',
            ($withScopes ? 'Two STORIES from a news dashboard, each with its SCOPE (what it covers: EVENT, WHO, WHERE, DATES; INSIDE and OUTSIDE '
                .'list what belongs to it and what does not) and some of its headlines. The question: does B fall inside A\'s scope? '
                .'same = B is A\'s event or its direct development: it fits A\'s EVENT, WHO, WHERE and DATES and is not listed OUTSIDE. '
                .'Otherwise decide as follows. '
                : 'Two STORIES from a news dashboard, each with some of its headlines. Decide how they relate. ')
            .'same = the same event, or one event and a direct development of it, so one story should tell both '
            .'(an election result and the loser resigning over it; a crash and its rising death toll; a trial opening and comment on that trial). '
            .'related = separate events in one wider situation (two different attacks in the same war; two different people dying; a quake and an unrelated storm in one region). '
            .'unrelated = neither. Names matter: different people, places or dates usually mean related, not same. When unsure, answer related.',
            "STORY A\n".$show($a)."\n\nSTORY B\n".$show($b), 40,
            ['type' => 'object', 'required' => ['relation'], 'properties' => ['relation' => ['type' => 'string', 'enum' => self::RELATIONS]]], 0.0);
        $relation = json_decode($r['content'] ?? '', true)['relation'] ?? null;

        return in_array($relation, self::RELATIONS, true) ? $relation : null;
    }

    /** Which of two stories keeps everything: the one being followed on air, else the one already written, else the one more outlets carry, else the older. */
    private function keeper(Story $a, Story $b): array
    {
        $rank = fn (Story $s) => [$s->followed_since ? 1 : 0, $s->known ? 1 : 0, $s->sources, -$s->id];

        return $rank($a) >= $rank($b) ? [$a, $b] : [$b, $a];
    }
}
