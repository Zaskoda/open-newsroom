<?php

namespace App\Services;

use App\Models\Advice;
use App\Models\Story;
use App\Models\StoryEntity;
use App\Models\StoryFact;
use App\Models\StoryLink;
use App\Models\StoryScope;
use App\Support\Gazetteer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * THE STORY GRAPH: stories and the people, organisations and places they are about (`story_entities`, from each
 * scope), joined by judged links (`story_links`). No graph database: two tables and plain PHP.
 *
 *  - clusters(): the larger connected stories. Two live stories are joined when a link says they are in one situation
 *    (`related`; `bears_on` once the scope mode is act), or they share two entities, or one RARE entity. An entity in
 *    many live stories ("United States") joins nothing: it says nothing about which situation a story belongs to.
 *    Union-find over a few hundred stories, cached for a few minutes.
 *  - bears(): connections nobody has reported, found by a script the weak model can follow: code proposes two stories
 *    that share a specific actor or place within a few days but are not linked; the model is shown both scopes and
 *    each story's facts NUMBERED and answers one question, citing one fact of each by number; code checks the
 *    citations and that the one-sentence "how" uses only names and numbers from those two facts.
 */
class StoryGraph
{
    // --- clusters ------------------------------------------------------------------------------------------------

    /**
     * Connected groups of live stories (two or more), largest first:
     * [['label' => 'Spain · Feijoo', 'stories' => [[id, title, status, importance], …], 'holds' => ['Spain', 'Feijoo'], 'size' => n], …]
     */
    public function clusters(bool $fresh = false): array
    {
        $make = fn () => $this->build();

        return $fresh ? $make() : Cache::remember('story_clusters', 300, $make);
    }

    /** The cluster a story is in, or null. */
    public function clusterOf(int $storyId): ?array
    {
        foreach ($this->clusters() as $c) {
            if (collect($c['stories'])->contains('id', $storyId)) {
                return $c;
            }
        }

        return null;
    }

    /** How common each entity is among the given stories: [norm => number of stories]. */
    public function frequency(array $ids): array
    {
        return StoryEntity::whereIn('story_id', $ids)->selectRaw('norm, count(distinct story_id) n')->groupBy('norm')->pluck('n', 'norm')->map(fn ($n) => (int) $n)->all();
    }

    /** An entity in more stories than this says nothing about which situation a story belongs to. */
    public function common(int $stories): int
    {
        $c = config('engine.stories.graph');

        return max($c['common_min'], (int) ceil($stories * $c['common_share']));
    }

    private function build(): array
    {
        $c = config('engine.stories.graph');
        $stories = Story::live()->whereNotNull('confirmed_at')->where('importance', '>', 0)->orderByDesc('importance')->limit($c['among'])
            ->get(['id', 'title', 'status', 'importance'])->keyBy('id');
        $ids = $stories->keys()->all();
        if (count($ids) < 2) {
            return [];
        }
        $entities = StoryEntity::whereIn('story_id', $ids)->get(['story_id', 'norm', 'name', 'kind']);
        $df = $entities->groupBy('norm')->map(fn ($g) => $g->pluck('story_id')->unique()->count());
        $names = $entities->pluck('name', 'norm');
        $kinds = $entities->pluck('kind', 'norm');
        $weight = fn (string $n) => $this->weight($kinds[$n], $names[$n], $df[$n], count($ids));

        // which entities that say something each pair shares, and how much they say together
        $shared = [];
        foreach ($entities->groupBy('norm') as $norm => $rows) {
            $in = $rows->pluck('story_id')->unique()->sort()->values()->all();
            if (count($in) < 2 || $weight($norm) <= 0) {
                continue;
            }
            foreach ($in as $i => $a) {
                foreach (array_slice($in, $i + 1) as $b) {
                    $shared["{$a}-{$b}"][] = $norm;
                }
            }
        }
        $parent = array_combine($ids, $ids);
        $size = array_fill_keys($ids, 1);
        $find = function ($x) use (&$parent, &$find) {
            return $parent[$x] === $x ? $x : ($parent[$x] = $find($parent[$x]));
        };
        $union = function ($a, $b, bool $cap = true) use (&$parent, &$size, $find, $c) {
            [$ra, $rb] = [$find($a), $find($b)];
            if ($ra === $rb || ($cap && $size[$ra] + $size[$rb] > $c['max_size'])) {
                return false;
            }
            $parent[$ra] = $rb;
            $size[$rb] += $size[$ra];

            return true;
        };
        $holds = [];   // entities that joined something (or that linked stories share: they name the cluster)
        foreach ($this->establishedLinks($ids) as $l) {
            $union($l->story_a, $l->story_b, false);   // a judged link always joins
            foreach ($shared[min($l->story_a, $l->story_b).'-'.max($l->story_a, $l->story_b)] ?? [] as $n) {
                $holds[$l->story_a][$n] = $holds[$l->story_b][$n] = true;
            }
        }
        // strongest pairs first, so a cluster that reaches max_size has kept its closest stories
        $pairs = [];
        foreach ($shared as $pair => $norms) {
            $w = array_sum(array_map($weight, $norms));
            $actor = collect($norms)->contains(fn ($n) => $weight($n) >= 1.0);   // only a rare person or organisation weighs a whole 1
            if ($w >= $c['join'] && $actor) {
                $pairs[$pair] = [$w, $norms];
            }
        }
        uasort($pairs, fn ($x, $y) => $y[0] <=> $x[0]);
        foreach ($pairs as $pair => [$w, $norms]) {
            [$a, $b] = array_map('intval', explode('-', $pair));
            if ($union($a, $b) || $find($a) === $find($b)) {
                foreach ($norms as $n) {
                    $holds[$a][$n] = $holds[$b][$n] = true;
                }
            }
        }

        $groups = [];
        foreach ($ids as $id) {
            $groups[$find($id)][] = $id;
        }
        $out = [];
        foreach ($groups as $members) {
            if (count($members) < 2) {
                continue;
            }
            // what holds it together: its shared entities, those in more of its stories and rarer overall first
            $label = [];
            foreach ($members as $m) {
                foreach (array_keys($holds[$m] ?? []) as $n) {
                    $label[$n] = ($label[$n] ?? 0) + log(1 + count($ids) / $df[$n]);
                }
            }
            arsort($label);
            $top = array_map(fn ($n) => $names[$n], array_slice(array_keys($label), 0, 3));
            $list = collect($members)->map(fn ($m) => $stories[$m])->sortByDesc('importance')->values();
            $out[] = ['label' => $top ? implode(' · ', $top) : Str::limit($list[0]->title, 60), 'size' => count($members), 'holds' => $top,
                'stories' => $list->map(fn ($s) => ['id' => $s->id, 'title' => $s->title, 'status' => $s->status, 'importance' => $s->importance])->all()];
        }
        usort($out, fn ($a, $b) => $b['size'] <=> $a['size']);

        return $out;
    }

    /**
     * What one shared entity says about two stories being in one situation (2026-11-30: one cluster chained 26 stories
     * through Ukraine, Russia and Palestine, another joined Spain's election with a Hormuz drone through "Washington").
     * A person or organisation in at most `rare` live stories 1, in at most common() 0.5; a city or region three
     * quarters of that; a whole country nothing (Albania joined a burglary at Prince William's home with Tirana's
     * protests); anything in more than common() stories nothing. Two stories join at `join` (1.75: a rare actor and a
     * rare place, or two rare actors), and only when a rare person or organisation is among what they share.
     */
    public function weight(string $kind, string $name, int $df, int $stories): float
    {
        $c = config('engine.stories.graph');
        $place = $kind === 'place' || Gazetteer::place($name);   // rows written before 2026-11-30 have "Iran" as an org
        if ($df > $this->common($stories) || Gazetteer::country($name) || isset(Gazetteer::COUNTRIES[$name]) || (! $place && Scopes::notAName($name))) {
            return 0.0;
        }

        return ($df <= $c['rare'] ? 1.0 : 0.5) * ($place ? 0.75 : 1.0);
    }

    /** Links that put two stories in one situation: related, and bears_on once the scope mode is act. */
    private function establishedLinks(array $ids)
    {
        $rel = Scopes::acting() ? ['related', 'bears_on'] : ['related'];

        return StoryLink::whereIn('relation', $rel)->whereIn('story_a', $ids)->whereIn('story_b', $ids)->get();
    }

    /** A story's direct links, for its page: [[id, title, status, relation, note, reported], …]. bears_on = our reading. */
    public function linksFor(Story $s): array
    {
        $rel = Scopes::acting() ? ['related', 'bears_on'] : ['related'];
        $links = StoryLink::whereIn('relation', $rel)->where(fn ($q) => $q->where('story_a', $s->id)->orWhere('story_b', $s->id))->latest()->limit(12)->get();
        $other = Story::whereIn('id', $links->map(fn ($l) => $l->story_a === $s->id ? $l->story_b : $l->story_a))->whereNull('merged_into')->get(['id', 'title', 'status'])->keyBy('id');

        return $links->map(function ($l) use ($s, $other) {
            $o = $other[$l->story_a === $s->id ? $l->story_b : $l->story_a] ?? null;

            return $o ? ['id' => $o->id, 'title' => $o->title, 'status' => $o->status, 'relation' => $l->relation, 'note' => $l->note,
                'reported' => $l->relation !== 'bears_on'] : null;
        })->filter()->values()->all();
    }

    // --- unreported connections (task stories.bears) -------------------------------------------------------------

    /**
     * Pairs worth one question: two live stories with facts that share a specific person, organisation or place (not a
     * common one), seen within a few days of each other, with no link between them yet (never the same pair twice) and
     * not already in one situation by their links. Rarest shared entity first.
     *
     * @return array<int, array{a: Story, b: Story, entity: string}>
     */
    public function bearsCandidates(int $n): array
    {
        $c = config('engine.stories.graph');
        $stories = Story::live()->whereNotNull('confirmed_at')->where('importance', '>', 0)->orderByDesc('importance')->limit($c['among'])->get()->keyBy('id');
        $ids = $stories->keys()->all();
        $withFacts = StoryFact::whereIn('story_id', $ids)->distinct()->pluck('story_id')->flip();
        $hasScope = StoryScope::whereIn('story_id', $ids)->pluck('story_id')->flip();
        $df = $this->frequency($ids);
        $common = $this->common(count($ids));
        $known = StoryLink::whereIn('story_a', $ids)->get(['story_a', 'story_b'])->mapWithKeys(fn ($l) => ["{$l->story_a}-{$l->story_b}" => true]);
        // one situation by links alone (entities sharing is exactly what is being asked about, so it does not count here)
        $parent = array_combine($ids, $ids) ?: [];
        $find = function ($x) use (&$parent, &$find) {
            return $parent[$x] === $x ? $x : ($parent[$x] = $find($parent[$x]));
        };
        foreach ($this->establishedLinks($ids) as $l) {
            $parent[$find($l->story_a)] = $find($l->story_b);
        }
        $pairs = [];
        $entities = StoryEntity::whereIn('story_id', $ids)->get(['story_id', 'norm', 'name', 'kind']);
        foreach ($entities->groupBy('norm') as $norm => $rows) {
            if ($df[$norm] < 2 || $df[$norm] > $common || ($rows[0]->kind === 'place' && Gazetteer::country($rows[0]->name))) {
                continue;   // a whole country is not specific enough to suggest a connection
            }
            $in = $rows->pluck('story_id')->unique()->filter(fn ($id) => isset($withFacts[$id], $hasScope[$id]))->sort()->values()->all();
            foreach ($in as $i => $a) {
                foreach (array_slice($in, $i + 1) as $b) {
                    if (isset($known["{$a}-{$b}"]) || isset($pairs["{$a}-{$b}"]) || $find($a) === $find($b)
                        || abs($stories[$a]->last_seen_at->diffInHours($stories[$b]->last_seen_at)) > $c['bears_hours']) {
                        continue;
                    }
                    $pairs["{$a}-{$b}"] = ['a' => $stories[$a], 'b' => $stories[$b], 'entity' => $rows[0]->name, 'rarity' => -$df[$norm],
                        'weight' => $stories[$a]->importance + $stories[$b]->importance];
                }
            }
        }

        return collect($pairs)->sortBy([['rarity', 'desc'], ['weight', 'desc']])->take($n)->values()->all();
    }

    /** Ask about the likeliest pairs (at most `bears_per_run`). Never throws. Returns how many connections were accepted. */
    public function bears(Analyst $llm, ?int $max = null): int
    {
        $found = 0;
        try {
            foreach ($this->bearsCandidates($max ?? config('engine.stories.graph.bears_per_run')) as $p) {
                $found += $this->bearsOne($llm, $p['a'], $p['b'], $p['entity']) ? 1 : 0;
            }
        } catch (Throwable $e) {
            logger()->warning('story graph bears: '.$e->getMessage());
        }
        if ($found) {
            Cache::forget('story_clusters');
        }

        return $found;
    }

    /**
     * The script for one pair. The model sees both scopes and each story's facts numbered, and answers bears (yes/no),
     * how (one sentence) and the NUMBER of one fact from each. Code then checks: both numbers exist, and "how" uses no
     * number and no name that is not in those two facts. Anything else is recorded as not connected (`no_bearing`).
     * Returns true when a connection was accepted (a `bears_on` link: shown only in act mode).
     */
    public function bearsOne(Analyst $llm, Story $a, Story $b, string $entity): bool
    {
        $facts = fn (Story $s) => $s->facts()->orderByRaw("tier = 'data' desc")->latest()->orderByDesc('id')->limit(8)->get();
        [$fa, $fb] = [$facts($a), $facts($b)];
        [$sa, $sb] = [StoryScope::where('story_id', $a->id)->first(), StoryScope::where('story_id', $b->id)->first()];
        $list = fn ($fs, $p) => $fs->values()->map(fn ($f, $i) => $p.($i + 1).'. '.$f->line())->implode("\n");
        $user = "SHARED: {$entity}\n\nSTORY A\n".($sa?->describe() ?? 'EVENT: '.$a->title)."\nFACTS OF A:\n".$list($fa, 'A')
            ."\n\nSTORY B\n".($sb?->describe() ?? 'EVENT: '.$b->title)."\nFACTS OF B:\n".$list($fb, 'B');
        $r = $llm->ask('stories.bears',
            'Two separate news STORIES share a person, organisation or place. Answer ONE question: does something in one story bear on the '
            .'other (causes it, enables it, answers it, contradicts it, or changes what it means), in a way their FACTS show? '
            .'bears = true only if ONE numbered fact of A and ONE numbered fact of B together show it. how = one sentence saying how they '
            .'connect, using only names and numbers that are in those two facts. fact_a and fact_b = the NUMBERS of those two facts '
            .'(1 for A1). Sharing a name or a place is not enough. When unsure, bears = false.',
            $user, 160,
            ['type' => 'object', 'required' => ['bears', 'how', 'fact_a', 'fact_b'], 'properties' => ['bears' => ['type' => 'boolean'], 'how' => ['type' => 'string'],
                'fact_a' => ['type' => 'integer'], 'fact_b' => ['type' => 'integer']]], 0.0);
        $ans = json_decode($r['content'] ?? '', true);
        $by = $r['model'] ?? $llm->lastModel;
        [$ok, $why, $cited] = $this->verify($ans, $fa->values()->all(), $fb->values()->all());
        $evidence = ['asked' => 'bears', 'entity' => $entity, 'mode' => Scopes::acting() ? 'act' : 'advise', 'answer' => $ans];
        if (! $ok) {
            StoryLink::record($a->id, $b->id, 'no_bearing', 0, $by, null, $evidence + ['why' => $why]);

            return false;
        }
        $evidence += ['fact_a' => ['id' => $cited[0]->id, 'text' => $cited[0]->text], 'fact_b' => ['id' => $cited[1]->id, 'text' => $cited[1]->text]];
        $how = Str::limit(trim($ans['how']), 390, '…');
        StoryLink::record($a->id, $b->id, 'bears_on', 0, $by, $how, $evidence);
        Advice::note(Scopes::PIECE, 'bears_on', 'story', min($a->id, $b->id), ['with' => max($a->id, $b->id), 'a' => $a->title, 'b' => $b->title,
            'how' => $how, 'fact_a' => $cited[0]->text, 'fact_b' => $cited[1]->text], Scopes::acting());

        return true;
    }

    /**
     * Code's check of a bears answer: [accepted, why not, [fact a, fact b]].
     *
     * @param  StoryFact[]  $fa
     * @param  StoryFact[]  $fb
     */
    public function verify(mixed $ans, array $fa, array $fb): array
    {
        if (! is_array($ans) || ! array_key_exists('bears', $ans)) {
            return [false, 'unusable answer', []];
        }
        if ($ans['bears'] !== true) {
            return [false, 'the model says no', []];
        }
        $ia = filter_var($ans['fact_a'] ?? null, FILTER_VALIDATE_INT);
        $ib = filter_var($ans['fact_b'] ?? null, FILTER_VALIDATE_INT);
        if ($ia === false || $ib === false || ! isset($fa[$ia - 1], $fb[$ib - 1])) {
            return [false, 'a cited fact does not exist', []];
        }
        [$x, $y] = [$fa[$ia - 1], $fb[$ib - 1]];
        $how = trim((string) ($ans['how'] ?? ''));
        if ($how === '' || mb_strlen($how) > 400 || preg_match_all('/[.!?](\s+\p{Lu}|\s*$)/u', $how) > 1) {
            return [false, 'how is not one sentence', []];
        }
        $cited = $x->text.' '.$x->claimed_by.' '.$y->text.' '.$y->claimed_by;
        if ($n = (new StoryCheck)->unsupportedNumbers($how, $cited)) {
            return [false, 'a number not in the cited facts: '.implode(', ', $n), []];
        }
        if ($n = app(Scopes::class)->unknownNames($how, $cited)) {
            return [false, 'a name not in the cited facts: '.implode(', ', $n), []];
        }

        return [true, null, [$x, $y]];
    }
}
