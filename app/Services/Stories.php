<?php

namespace App\Services;

use App\Models\Headline;
use App\Models\Story;
use App\Models\StoryItem;
use App\Models\WikiEvent;
use App\Support\Sources;
use App\Support\Topics;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stories: coverage of one real-world event, grouped from many outlets' headlines and
 * Wikipedia's Current events.
 *
 * Grouping is done in code (cheap, every 10 minutes): two items are the same story when they
 * share at least three distinctive words and those make up 40% of the shorter one. Words that
 * appear in more than 2% of all recent items ("says", "Trump", "war") don't count, so very
 * common names can't glue unrelated stories together. A story is only created once TWO
 * different outlets report it, or Wikipedia's editors list it; lone headlines wait (48 h).
 * The analyst later gives the top stories a proper title and "what we know" (WriteStories).
 */
class Stories
{
    /** Shopping and gambling promotions spread on aggregators too, but are never news. */
    public const PROMO = '/\b(deals?|promos?|promo codes?|bonus(es)?|coupons?|sales?|discounts?|% off|black friday|cyber monday|sportsbook|odds boost)\b/i';

    /** World-news categories that make stories (Interests have their own page). Who may START one is decided by role. */
    public const CATEGORIES = ['news', 'local', 'official', 'cyber', 'aggregator'];

    private const STOP = ['about', 'after', 'again', 'against', 'also', 'amid', 'back', 'been', 'before', 'being', 'could', 'does',
        'down', 'during', 'each', 'even', 'every', 'from', 'have', 'here', 'into', 'just', 'last', 'like', 'make', 'many', 'more',
        'most', 'much', 'must', 'news', 'next', 'over', 'part', 'past', 'said', 'says', 'some', 'still', 'such', 'than', 'that',
        'their', 'them', 'then', 'there', 'these', 'they', 'this', 'those', 'through', 'under', 'until', 'upon', 'very', 'want',
        'were', 'what', 'when', 'where', 'which', 'while', 'will', 'with', 'would', 'year', 'years', 'your', 'live', 'latest',
        'update', 'updates', 'watch', 'video', 'photos', 'report', 'reports', 'today', 'week', 'people', 'first', 'world', 'new',
        'without', 'deal', 'talk', 'talks', 'end', 'ends', 'call', 'calls', 'plan', 'plans', 'set', 'take', 'takes', 'show', 'shows',
        'government', 'official', 'officials', 'country', 'countries', 'leader', 'leaders', 'state', 'police', 'court', 'killed', 'dead'];

    /** Items considered, with tokens: [key => ['type','id','source','at','title','tokens'=>[w=>1]]] */
    private array $items = [];

    private array $df = [];

    /** headline id => story ids it was released from (see release()) */
    private array $excluded = [];

    public function build(): array
    {
        $since = now()->subHours(48);
        $this->excluded = \Illuminate\Support\Facades\Cache::get('story_excluded', []);
        $cats = \App\Support\Sources::all();
        // full-treatment sources (firsthand, reporting, curated) can start a story; aggregators can only join (echo)
        $starter = Sources::keys(Sources::FULL, self::CATEGORIES);
        $joiner = Sources::keys(Sources::ECHO, self::CATEGORIES);

        $assigned = StoryItem::where('created_at', '>=', now()->subHours(96))->get()->groupBy('item_type')
            ->map(fn ($g) => $g->pluck('story_id', 'item_id'));
        $heads = Headline::whereIn('source_key', [...$starter, ...$joiner])->where('published_at', '>=', $since)
            ->get(['id', 'source_key', 'title', 'title_en', 'summary', 'published_at']);
        $wikiOf = WikiEvent::whereIn('headline_id', $heads->pluck('id'))->pluck('id', 'headline_id');

        foreach ($heads as $h) {
            $tokens = $this->tokens($h->englishTitle());
            if (count($tokens) < 3) {
                continue;
            }
            $this->items["h{$h->id}"] = ['type' => 'headline', 'id' => $h->id, 'source' => $h->source_key, 'at' => $h->published_at,
                'title' => $h->englishTitle(), 'tokens' => $tokens, 'wiki' => isset($wikiOf[$h->id]), 'summary' => $h->summary,
                'countries' => array_flip(\App\Support\Gazetteer::countries($h->englishTitle())),
                'starter' => in_array($h->source_key, $starter, true), 'story' => $assigned['headline'][$h->id] ?? null];
        }
        foreach ($this->items as $it) {
            foreach ($it['tokens'] as $w => $_) {
                $this->df[$w] = ($this->df[$w] ?? 0) + 1;
            }
        }
        $common = max(8, (int) (count($this->items) * 0.02));
        foreach ($this->items as $k => $it) {   // drop words that are everywhere
            $this->items[$k]['tokens'] = array_filter($it['tokens'], fn ($_, $w) => $this->df[$w] <= $common, ARRAY_FILTER_USE_BOTH);
        }

        // index: word → item keys, for finding candidates quickly
        $index = [];
        foreach ($this->items as $k => $it) {
            foreach ($it['tokens'] as $w => $_) {
                $index[$w][] = $k;
            }
        }

        $joined = $created = 0;
        $scopes = app(Scopes::class);
        $live = $scopes->live();   // the stated boundaries of live stories (Services\Scopes), for headlines worded unlike any of a story's
        $byStory = [];   // story id → item keys (only items known this run)
        foreach ($this->items as $k => $it) {
            if ($it['story']) {
                $byStory[$it['story']][] = $k;
            }
        }
        // 1) unassigned items: join the story of the most similar assigned item
        foreach ($this->items as $k => $it) {
            if ($it['story']) {
                continue;
            }
            $best = null;
            $bestScore = 0;
            $linkedBy = 'code';
            $excluded = $this->excluded[$it['id']] ?? [];
            foreach ($this->candidates($k, $index) as $c) {
                $o = $this->items[$c];
                if (! $o['story'] || in_array($o['story'], $excluded, true) || ($s = $this->link($k, $c)) <= $bestScore) {
                    continue;
                }
                [$best, $bestScore] = [$o['story'], $s];
            }
            if (! $best && $live['scopes']->isNotEmpty() && ($fit = $this->fitsScope($scopes, $live, $it, $excluded))) {
                // inside a live story's scope although it resembles none of its headlines closely: in act mode it joins
                // (so a merged story stops sprouting duplicates); in advise mode only the advice is written
                $detail = ['story_id' => $fit[0], 'story' => Story::find($fit[0])?->title, 'headline' => $it['title'], 'score' => $fit[1]['score'],
                    'specific' => $fit[1]['specific'] ?? null, 'reasons' => $fit[1]['reasons']];
                // never what was rejected on the review page
                $act = Scopes::acting() && ! \App\Models\Advice::rejected(Scopes::PIECE, 'attach', 'headline', $it['id'], $detail);
                \App\Models\Advice::note(Scopes::PIECE, 'attach', 'headline', $it['id'], $detail, $act);
                $best = $act ? $fit[0] : null;
                $linkedBy = 'scope';
            }
            if ($best) {
                $this->attach($k, $best, $linkedBy);
                $byStory[$best][] = $k;
                $joined++;
            }
        }
        // 2) still-unassigned starters: group among themselves; a group becomes a story when 2+ outlets or Wikipedia
        $seen = [];
        foreach ($this->items as $k => $it) {
            if ($it['story'] || ! $it['starter'] || isset($seen[$k])) {
                continue;
            }
            $group = [$k];
            $seen[$k] = true;
            for ($i = 0; $i < count($group); $i++) {   // grow the group through similar items (single-link, bounded)
                foreach ($this->candidates($group[$i], $index) as $c) {
                    if (isset($seen[$c]) || $this->items[$c]['story'] || count($group) >= 60) {
                        continue;
                    }
                    if ($this->link($group[$i], $c) > 0) {
                        $group[] = $c;
                        $seen[$c] = true;
                    }
                }
            }
            // two real outlets (aggregators mostly copy others' headlines, so they can join but not start a story)
            $outlets = collect($group)->filter(fn ($g) => $this->items[$g]['starter'])->map(fn ($g) => $this->items[$g]['source'])->unique();
            $hasWiki = collect($group)->contains(fn ($g) => $this->items[$g]['wiki']);
            if ($outlets->count() < 2 && ! $hasWiki) {
                continue;
            }
            $story = $this->create($group);
            foreach ($group as $g) {
                $this->attach($g, $story->id);
            }
            $byStory[$story->id] = $group;
            $created++;
        }
        // 3) what only aggregators are talking about: 3+ similar recent entries that no outlet has reported become an
        //    UNCONFIRMED story (speculation). It is confirmed (and usually "breaking") once real reporting joins it.
        foreach ($this->items as $k => $it) {
            if ($it['story'] || $it['starter'] || isset($seen[$k]) || $it['at'] < now()->subHours(3)
                || preg_match(self::PROMO, $it['title'])) {
                continue;
            }
            $group = [$k];
            $seen[$k] = true;
            foreach ($this->candidates($k, $index) as $c) {
                $o = $this->items[$c];
                if (! isset($seen[$c]) && ! $o['story'] && ! $o['starter'] && $o['at'] >= now()->subHours(3) && $this->link($k, $c) > 0) {
                    $group[] = $c;
                    $seen[$c] = true;
                }
            }
            if (count($group) < 3) {
                continue;
            }
            $story = $this->create($group, confirmed: false);
            foreach ($group as $g) {
                $this->attach($g, $story->id);
            }
            $byStory[$story->id] = $group;
            $created++;
        }

        $this->refresh(array_keys($byStory));

        return ['items' => count($this->items), 'joined' => $joined, 'created' => $created, 'stories' => count($byStory)];
    }

    /** Recompute counts, times, status and importance of the given stories (and age every live story). */
    public function refresh(array $ids = []): void
    {
        $sources = \App\Support\Sources::all();
        $q = Story::whereNull('merged_into')->where('last_seen_at', '>=', now()->subHours(96));
        foreach ($q->get() as $s) {
            $items = $s->items()->get();
            $heads = Headline::whereIn('id', $items->where('item_type', 'headline')->pluck('item_id'))->get(['id', 'source_key', 'published_at', 'title', 'title_en']);
            if ($heads->isEmpty()) {
                if ($s->model === 'data') {
                    DataFacts::refreshStory($s);   // started by a measurement: its importance comes from the event's significance and age
                }
                continue;
            }
            // outlets = full-treatment sources only; aggregator entries are ECHO (how much it's spreading), not reporting
            $outlets = $heads->pluck('source_key')->unique()->filter(fn ($k) => Sources::full($k));
            $general = $outlets->count();
            $echoes = $heads->filter(fn ($h) => in_array(Sources::role($h->source_key), Sources::ECHO, true));
            $wikiCount = $heads->where('source_key', 'wiki_current')->count();
            $last = $heads->max('published_at');
            $recent = $heads->where('published_at', '>=', now()->subHours(6))->pluck('source_key')->unique()->filter(fn ($k) => Sources::full($k))->count();
            $topics = Topics::matches($s->title.' '.$heads->take(5)->map->englishTitle()->implode(' '));
            $age = max(0, $last->diffInHours(now()));
            $importance = (log(1 + $general, 2) * 3 + min(3, $wikiCount) * 2 + log(1 + $echoes->count(), 2) * 0.5 + $recent * 0.5
                + count($topics) * 2) * exp(-$age / 24)
                // an important development in the last 6 hours (flagged by the 10-minute check) lifts the story, fading out
                + ($s->developed_at && $s->developed_at->gt(now()->subHours(6)) ? 8 * (1 - $s->developed_at->diffInMinutes(now()) / 360) : 0);
            // where: countries named in the title, what we know, the analyst's places, Wikipedia's links and the fact cards
            $wiki = WikiEvent::whereIn('headline_id', $heads->pluck('id'))->get();
            $where = implode(' . ', [$s->title, ...($s->known ?? []), ...($s->places ?? []), ...$wiki->flatMap(fn ($w) => $w->links ?? [])->all(),
                ...$s->cards()->get()->flatMap(fn ($c) => $c->where ?? [])->all(), ...$heads->take(8)->map->englishTitle()->all()]);
            // when it HAPPENED: the earliest event date its cards give (Wikipedia's or the articles'), else the first report
            $happened = $s->cards()->whereNotNull('happened_on')->min('happened_on') ?? $s->happened_on?->toDateString()
                ?? $heads->min('published_at')?->toDateString();
            // confirmed = 2 reporting outlets, Wikipedia, or an official (firsthand) source; until then it's only talk
            $firsthand = $outlets->contains(fn ($k) => Sources::role($k) === 'firsthand');
            $confirmedAt = $s->confirmed_at ?? (($general >= 2 || $wikiCount > 0 || $firsthand) ? now() : null);
            // breaking = confirmed in the last 2 hours and either picked up fast (3+ outlets), on Wikipedia, or flagged by the check
            $breaking = $confirmedAt && $confirmedAt->gt(now()->subHours(2))
                && ($general >= 3 || $wikiCount > 0 || ($s->developed_at && $s->developed_at->gt(now()->subHours(2))));
            $s->update([
                'confirmed_at' => $confirmedAt,
                'happened_on' => $happened,
                'countries' => array_slice(\App\Support\Gazetteer::countries($where), 0, 6),
                'sources' => $outlets->count(), 'echo' => $echoes->count(),
                'echo_recent' => $echoes->where('published_at', '>=', now()->subHours(3))->count(), 'last_seen_at' => $last, 'first_seen_at' => min($s->first_seen_at, $heads->min('published_at')),
                // developing = new (first seen < 6 h) or 2+ outlets with fresh reports; ongoing = reported in the last day
                'status' => ! $confirmedAt ? 'unconfirmed' : ($breaking ? 'breaking'
                    : ($age < 6 && ($recent >= 2 || $s->first_seen_at > now()->subHours(6)) ? 'developing' : ($age < 24 ? 'steady' : 'fading'))),
                // unconfirmed talk never outranks reporting; sports aren't followed
                'importance' => \App\Support\Kinds::leftOut($s->kind) ? 0 : round($importance * ($confirmedAt ? 1 : 0.3), 2),
                'thread' => $s->thread ?? $wiki->map(fn ($w) => $w->topics[0] ?? null)->filter()->first(),
            ]);
        }
    }

    /** Top live stories for pages: most important first. */
    public static function top(int $n = 12, float $min = 0, bool $unconfirmed = false): Collection
    {
        return Story::live()->where('importance', '>', $min)->when(! $unconfirmed, fn ($q) => $q->whereNotNull('confirmed_at'))
            ->orderByDesc('importance')->limit($n)->get();
    }

    /** What's only being talked about (aggregators, soon social): newest first. */
    public static function unconfirmed(int $n = 8): Collection
    {
        return Story::live()->whereNull('confirmed_at')->where('last_seen_at', '>=', now()->subHours(12))->orderByDesc('last_seen_at')->limit($n)->get();
    }

    /** A story as the pages see it. */
    public static function present(Story $s, bool $full = false): array
    {
        $names = collect(\App\Support\Sources::all())->map(fn ($x) => $x['name']);
        $out = ['id' => $s->id, 'title' => $s->title, 'known' => $s->known ?? [], 'thread' => $s->thread, 'status' => $s->status,
            'sources' => $s->sources, 'echo' => $s->echo, 'echo_recent' => $s->echo_recent, 'importance' => $s->importance, 'first' => $s->first_seen_at?->toIso8601String(),
            'last' => $s->last_seen_at?->toIso8601String(), 'written' => $s->written_at?->toIso8601String(), 'model' => $s->model,
            'topics' => Topics::matches($s->title), 'kind' => $s->kind, 'places' => $s->places ?? [], 'countries' => $s->countries ?? [],
            'happened' => $s->happened_on?->toDateString(), 'confirmed' => (bool) $s->confirmed_at, 'image' => $s->image, 'mood' => \App\Support\Moods::forStory($s),
            // an important new development on an older story, in the last 2 hours
            'update' => $s->status !== 'breaking' && $s->developed_at && $s->developed_at->gt(now()->subHours(2)) ? $s->developed_at->toIso8601String() : null];
        if ($full) {
            $out['items'] = $s->headlines()->orderByDesc('published_at')->limit(80)->get()->map(fn ($h) => [
                'id' => $h->id, 'title' => $h->englishTitle(), 'url' => $h->url, 'source' => $names[$h->source_key] ?? $h->source_key,
                'source_key' => $h->source_key, 'at' => $h->published_at?->toIso8601String(), 'wiki' => $h->source_key === 'wiki_current',
            ])->all();
            $out['cards'] = $s->cards()->latest()->limit(20)->get()->map(fn ($c) => [
                'summary' => $c->summary, 'when' => $c->when, 'where' => $c->where ?? [], 'who' => $c->who ?? [], 'numbers' => $c->numbers ?? [],
                'says' => $c->says ?? [], 'source' => $c->source_name, 'url' => $c->url, 'confidence' => $c->confidence, 'model' => $c->model,
            ])->all();
            $out['facts'] = $s->facts()->latest()->limit(40)->get()->map(fn ($f) => ['text' => $f->text, 'claimed_by' => $f->claimed_by, 'tier' => $f->tier,
                'source' => $f->source_name, 'url' => $f->url, 'at' => $f->created_at?->toIso8601String()])->all();
            // the article texts we hold for it (kept 14 days), to read here without leaving for the outlet's site
            $out['articles'] = \App\Models\Article::whereIn('headline_id', $s->items()->where('item_type', 'headline')->pluck('item_id'))->latest('published_at')->limit(12)->get()
                ->map(fn ($a) => ['id' => $a->id, 'title' => $a->title, 'url' => $a->url, 'source' => $names[$a->source_key] ?? $a->source_key, 'words' => $a->words,
                    'from' => $a->from, 'at' => $a->published_at?->toIso8601String(), 'text' => $a->text])->all();
            try {
                $out['terms'] = app(Search::class)->terms($s);
            } catch (\Throwable) {
                $out['terms'] = [];
            }
            $out += self::graph($s);
            $out['wiki'] = $s->wikiEvents()->get()->map(fn ($w) => ['text' => $w->text, 'topics' => $w->topics, 'category' => $w->category,
                'sources' => $w->sources, 'links' => $w->links, 'date' => $w->date->toDateString()])->all();
        } else {
            $out['lead'] = $s->known[0] ?? null;
        }

        return $out;
    }

    /**
     * What a story covers and how it connects (Services\Scopes, Services\StoryGraph), for its page: scope (with who set it
     * and when it last widened), entities, direct links with their one-sentence notes, and its cluster.
     */
    public static function graph(Story $s): array
    {
        try {
            $scope = \App\Models\StoryScope::where('story_id', $s->id)->first();
            $changes = $scope ? \App\Models\StoryScopeChange::where('story_id', $s->id)->latest('id')->limit(5)->get() : collect();
            $widened = $changes->firstWhere(fn ($c) => in_array($c->change, ['merge', 'development', 'grew'], true));
            $graph = app(StoryGraph::class);
            $cluster = $graph->clusterOf($s->id);

            return [
                'scope' => $scope ? ['event' => $scope->event, 'who' => $scope->who ?? [], 'where' => $scope->where ?? [], 'from' => $scope->from_date?->toDateString(),
                    'until' => $scope->until_date?->toDateString(), 'includes' => $scope->includes ?? [], 'excludes' => $scope->excludes ?? [], 'by' => $scope->by,
                    'locked' => $scope->locked ?? [], 'updated' => $scope->updated_at?->toIso8601String(),
                    'widened' => $widened ? ['at' => $widened->created_at?->toIso8601String(), 'how' => \App\Models\StoryScopeChange::LABELS[$widened->change] ?? $widened->change] : null] : null,
                'entities' => \App\Models\StoryEntity::where('story_id', $s->id)->orderByDesc('weight')->get()->map(fn ($e) => ['kind' => $e->kind, 'name' => $e->name])->all(),
                'links' => $graph->linksFor($s),
                'cluster' => $cluster ? ['label' => $cluster['label'], 'holds' => $cluster['holds'],
                    'stories' => array_values(array_filter($cluster['stories'], fn ($x) => $x['id'] !== $s->id))] : null,
            ];
        } catch (\Throwable $e) {
            logger()->warning("story {$s->id} graph: ".$e->getMessage());

            return ['scope' => null, 'entities' => [], 'links' => [], 'cluster' => null];
        }
    }

    /** Detach items that match no other item of their story under the current rules (repairs older groupings). */
    public function prune(): int
    {
        $this->build();   // fills $this->items / df for the last 48 h
        $byStory = [];
        foreach ($this->items as $k => $it) {
            if ($it['story']) {
                $byStory[$it['story']][] = $k;
            }
        }
        $removed = 0;
        $pinned = StoryItem::where('item_type', 'headline')->where('pinned', true)->pluck('item_id')->flip();
        // in act mode a headline inside its story's stated scope (Services\Scopes) is not a stray, however it is worded
        $scopes = Scopes::acting() ? \App\Models\StoryScope::whereIn('story_id', array_keys($byStory))->get()->keyBy('story_id') : collect();
        $fits = app(Scopes::class);   // one instance: it counts the entities' rarity once
        $inside = fn ($k, $story) => isset($scopes[$story])
            && $fits->fits($scopes[$story], $this->itemText($this->items[$k]), $this->items[$k]['at'], null, $this->items[$k]['title'])['verdict'] === 'inside';
        foreach ($byStory as $story => $keys) {
            if (count($keys) < 2) {
                continue;
            }
            // connected groups of mutually similar items; the largest is the story, the rest are strays
            $left = array_flip($keys);
            $groups = [];
            while ($left) {
                $queue = [array_key_first($left)];
                unset($left[$queue[0]]);
                for ($i = 0; $i < count($queue); $i++) {
                    foreach (array_keys($left) as $o) {
                        if ($this->link($queue[$i], $o) > 0) {
                            $queue[] = $o;
                            unset($left[$o]);
                        }
                    }
                }
                $groups[] = $queue;
            }
            usort($groups, fn ($a, $b) => count($b) <=> count($a));
            // strays: every group but the largest, except one holding an item a judgement put here (a merge, a move)
            $strays = array_filter(array_slice($groups, 1), fn ($g) => ! array_filter($g, fn ($k) => isset($pinned[$this->items[$k]['id']]) || $inside($k, $story)));
            if ($strays) {
                Story::whereKey($story)->update(['written_at' => null]);   // its title and "what we know" must be rewritten
            }
            foreach (array_merge(...array_values($strays) ?: [[]]) as $k) {
                self::release($this->items[$k]['id']);
                $removed++;
            }
        }
        $this->refresh();

        return $removed;
    }

    /**
     * Threads: ongoing situations seen through one country, e.g. a war with a new angle every hour
     * (mines in Hormuz, sanctions, talks in Qatar…). Each angle may never become a "story", so a big
     * conflict could vanish from the story list. A thread is a country with heavy coverage (20+
     * headlines in 24 h) that is mostly OUTSIDE stories. Comes with a varied sample of its headlines,
     * one per angle, so the analyst can summarise it in one call about one subject.
     * The US and UK are skipped: their names appear in almost everything.
     */
    public static function threads(int $n = 4): array
    {
        return \Illuminate\Support\Facades\Cache::remember('story_threads_v4', 600, function () use ($n) {
            $cats = \App\Support\Sources::all();
            $keys = Sources::keys([...Sources::FULL, ...Sources::ECHO], self::CATEGORIES);
            $heads = Headline::whereIn('source_key', $keys)->where('published_at', '>=', now()->subDay())->orderByDesc('published_at')
                ->get(['id', 'source_key', 'title', 'title_en', 'published_at', 'url']);
            $inStory = StoryItem::where('item_type', 'headline')->whereIn('item_id', $heads->pluck('id'))->pluck('item_id')->flip();
            $by = [];
            foreach ($heads as $h) {
                foreach (array_slice(\App\Support\Gazetteer::countries($h->englishTitle()), 0, 2) as $c) {
                    $by[$c][] = $h;
                }
            }
            $out = [];
            foreach ($by as $country => $hs) {
                $hs = collect($hs);
                $loose = $hs->reject(fn ($h) => isset($inStory[$h->id]));
                // a home-country outlet writing about its own country is volume, not a situation: no outlet may be >40%
                $real = $hs->filter(fn ($h) => Sources::full($h->source_key));   // aggregators repost everyone
                $biggest = $real->isEmpty() ? 0 : $real->countBy('source_key')->max() / $real->count();
                if (in_array($country, ['United States of America', 'United Kingdom'], true) || $hs->count() < 20 || $loose->count() < $hs->count() * 0.5
                    || $real->count() < 8 || $biggest > 0.4) {
                    continue;
                }
                // one headline per angle: skip near-duplicates, prefer real outlets
                $sample = [];
                $seen = [];
                foreach ($loose->sortBy(fn ($h) => Sources::full($h->source_key) ? 0 : 1) as $h) {
                    $w = self::words($h->englishTitle());
                    if (collect($seen)->contains(fn ($o) => count(array_intersect_key($o, $w)) >= 3)) {
                        continue;
                    }
                    $seen[] = $w;
                    $sample[] = ['title' => $h->englishTitle(), 'source' => $cats[$h->source_key]['name'] ?? $h->source_key, 'at' => $h->published_at?->toIso8601String(), 'url' => $h->url];
                    if (count($sample) >= 14) {
                        break;
                    }
                }
                $out[] = ['country' => $country, 'headlines' => $hs->count(), 'outside_stories' => $loose->count(),
                    'outlets' => $hs->pluck('source_key')->unique()->count(), 'sample' => $sample];
            }
            usort($out, fn ($a, $b) => $b['outside_stories'] <=> $a['outside_stories']);

            return array_slice($out, 0, $n);
        });
    }

    /**
     * The analyst says a story's headlines are NOT one event: keep the ones that share words with its new
     * title (the event it chose) and release the rest to regroup. Returns how many were released.
     */
    public static function split(Story $s): int
    {
        $title = self::words($s->title.' '.implode(' ', array_slice($s->known ?? [], 0, 1)));
        $released = 0;
        // never what a judgement put here (a merge, a move): a merged story is several angles on one event by design
        $pinned = StoryItem::where('story_id', $s->id)->where('item_type', 'headline')->where('pinned', true)->pluck('item_id')->flip();
        foreach ($s->headlines()->get() as $h) {
            if (! isset($pinned[$h->id]) && count(array_intersect_key($title, self::words($h->englishTitle()))) < 2) {
                self::release($h->id);
                $released++;
            }
        }

        return $released;
    }

    /** Headline ids released from a story never rejoin it: [headline id => [story ids]] (kept 4 days). */
    public static function exclude(int $headlineId, int $storyId): void
    {
        $x = \Illuminate\Support\Facades\Cache::get('story_excluded', []);
        $x[$headlineId] = array_values(array_unique([...($x[$headlineId] ?? []), $storyId]));
        \Illuminate\Support\Facades\Cache::put('story_excluded', $x, now()->addDays(4));
    }

    /** Release a headline from its story for good (it may form or join another). */
    public static function release(int $headlineId): void
    {
        $item = StoryItem::where('item_type', 'headline')->where('item_id', $headlineId)->first();
        if ($item) {
            self::exclude($headlineId, $item->story_id);
            $item->delete();
        }
    }

    /** Move one headline to another story for good (it never rejoins the one it left). */
    public static function move(int $headlineId, int $storyId): void
    {
        $item = StoryItem::where('item_type', 'headline')->where('item_id', $headlineId)->first();
        if ($item && $item->story_id !== $storyId) {
            self::exclude($headlineId, $item->story_id);
            $item->update(['story_id' => $storyId, 'pinned' => true]);   // placed by a judgement: pruning leaves it
            if ($w = WikiEvent::where('headline_id', $headlineId)->first()) {
                StoryItem::where('item_type', 'wiki_event')->where('item_id', $w->id)->update(['story_id' => $storyId]);
            }
        }
    }

    /**
     * Two stories are one event: fold $from into $into. Its coverage and fact cards move over, it keeps the earlier
     * dates and the following, and $from stays behind only as a pointer (`merged_into`), so old links still land.
     * The grouping cannot do this itself yet: it is for a hand-written pass (`stories:merge`). Returns items moved.
     */
    public static function merge(Story $from, Story $into): int
    {
        if ($from->id === $into->id || $from->merged_into || $into->merged_into) {
            return 0;
        }

        return DB::transaction(function () use ($from, $into) {
            // what moved and what $into was before, kept on $from so the merge can be undone (unmerge)
            $record = ['into' => $into->id, 'at' => now()->toIso8601String(),
                'items' => StoryItem::where('story_id', $from->id)->pluck('pinned', 'id')->map(fn ($p) => (bool) $p)->all(),
                'into_unpinned' => StoryItem::where('story_id', $into->id)->where('pinned', false)->pluck('id')->all(),
                'cards' => \App\Models\FactCard::where('story_id', $from->id)->pluck('id')->all(),
                'facts' => [], 'dropped_facts' => [], 'events' => [], 'dropped_events' => [],
                'from_followed_since' => $from->followed_since?->toIso8601String(),
                'into_before' => ['first_seen_at' => $into->first_seen_at?->toIso8601String(), 'confirmed_at' => $into->confirmed_at?->toIso8601String(),
                    'followed_since' => $into->followed_since?->toIso8601String(), 'last_aired_at' => $into->last_aired_at?->toIso8601String(), 'aired' => $into->aired]];
            // both groups are pinned: they need not resemble each other, and pruning keeps only the largest group of look-alikes
            StoryItem::where('story_id', $into->id)->update(['pinned' => true]);
            $moved = StoryItem::where('story_id', $from->id)->update(['story_id' => $into->id, 'pinned' => true]);
            \App\Models\FactCard::where('story_id', $from->id)->update(['story_id' => $into->id]);
            foreach (\App\Models\StoryFact::where('story_id', $from->id)->get() as $f) {   // facts follow; one already held is dropped
                if (\App\Models\StoryFact::where('story_id', $into->id)->where('fingerprint', $f->fingerprint)->exists()) {
                    $record['dropped_facts'][] = \Illuminate\Support\Arr::except($f->getAttributes(), ['id', 'story_id']);
                    $f->delete();
                } else {
                    $record['facts'][] = $f->id;
                    $f->update(['story_id' => $into->id]);
                }
            }
            foreach (\App\Models\StoryEvent::where('story_id', $from->id)->get() as $l) {   // so do the measured events linked to it
                if (\App\Models\StoryEvent::where('story_id', $into->id)->where('event_id', $l->event_id)->exists()) {
                    $record['dropped_events'][] = \Illuminate\Support\Arr::except($l->getAttributes(), ['id', 'story_id']);
                    $l->delete();
                } else {
                    $record['events'][] = $l->id;
                    $l->update(['story_id' => $into->id]);
                }
            }
            $aired = collect([...($into->aired ?? []), ...($from->aired ?? [])])->sortBy('at')->values()->take(-12)->values()->all();
            $into->update([
                'first_seen_at' => min($into->first_seen_at, $from->first_seen_at), 'last_seen_at' => max($into->last_seen_at, $from->last_seen_at),
                'confirmed_at' => $into->confirmed_at ?? $from->confirmed_at,
                'followed_since' => collect([$into->followed_since, $from->followed_since])->filter()->min(),
                'last_aired_at' => collect([$into->last_aired_at, $from->last_aired_at])->filter()->max(),
                'aired' => $aired ?: null,
            ]);
            $from->update(['merged_into' => $into->id, 'importance' => 0, 'followed_since' => null, 'merge_record' => $record]);
            try {
                app(Scopes::class)->widen($from, $into);   // the scope widens deliberately, and says so (Services\Scopes)
            } catch (\Throwable $e) {
                logger()->warning("scope of story {$into->id} not widened: ".$e->getMessage());   // never at the cost of the merge
            }

            return $moved;
        });
    }

    /**
     * Undo a merge: $from (folded into another story) is a story again. What the merge moved goes back (its headlines and
     * Wikipedia entries, fact cards, facts, measured events, by the ids `merge()` recorded, wherever they are now along
     * the chain of merges), the facts and event links dropped as duplicates are written again, the other story gets back
     * its earlier dates and following, and the pair is recorded `unrelated` by hand so it is never merged again. Both are
     * told again. Merges made before the record existed (no `merge_record`) cannot be undone: returns null.
     *
     * @return array{items: int, cards: int, facts: int, events: int}|null
     */
    public static function unmerge(Story $from, string $by = 'hand'): ?array
    {
        $r = $from->merge_record;
        if (! $from->merged_into || ! $r || ($r['into'] ?? null) !== $from->merged_into) {
            return null;
        }

        return DB::transaction(function () use ($from, $r, $by) {
            $into = Story::find($r['into']);
            // where its coverage may be now: the story it went into, and any that story was folded into since
            $chain = [$r['into']];
            for ($s = $into; $s && $s->merged_into && count($chain) < 8; $s = Story::find($s->merged_into)) {
                $chain[] = $s->merged_into;
            }
            $n = ['items' => 0, 'cards' => 0, 'facts' => 0, 'events' => 0];
            foreach ($r['items'] ?? [] as $id => $pinned) {
                $n['items'] += StoryItem::whereKey((int) $id)->whereIn('story_id', $chain)->update(['story_id' => $from->id, 'pinned' => (bool) $pinned]);
            }
            if ($r['into_unpinned'] ?? []) {   // the other story's own items as they were (pinned only by this merge)
                StoryItem::whereIn('id', $r['into_unpinned'])->whereIn('story_id', $chain)->update(['pinned' => false]);
            }
            $n['cards'] = \App\Models\FactCard::whereIn('id', $r['cards'] ?? [])->whereIn('story_id', $chain)->update(['story_id' => $from->id]);
            $n['facts'] = \App\Models\StoryFact::whereIn('id', $r['facts'] ?? [])->whereIn('story_id', $chain)->update(['story_id' => $from->id]);
            foreach ($r['dropped_facts'] ?? [] as $f) {
                if (! \App\Models\StoryFact::where('story_id', $from->id)->where('fingerprint', $f['fingerprint'] ?? '')->exists()) {
                    DB::table('story_facts')->insert(['story_id' => $from->id] + $f);
                    $n['facts']++;
                }
            }
            $n['events'] = \App\Models\StoryEvent::whereIn('id', $r['events'] ?? [])->whereIn('story_id', $chain)->update(['story_id' => $from->id]);
            foreach ($r['dropped_events'] ?? [] as $l) {
                if (! \App\Models\StoryEvent::where('story_id', $from->id)->where('event_id', $l['event_id'] ?? 0)->exists()) {
                    DB::table('story_events')->insert(['story_id' => $from->id] + $l);
                    $n['events']++;
                }
            }
            if ($into) {
                // what the merge gave it goes; what happened to it since stays (an airing after the merge, a following begun since)
                $b = $r['into_before'] ?? [];
                $mine = collect($from->aired ?? [])->map(fn ($a) => json_encode($a))->all();
                $aired = array_values(array_filter($into->aired ?? [], fn ($a) => ! in_array(json_encode($a), $mine, true)));
                $fromFollowed = $r['from_followed_since'] ?? null;
                $followed = $b['followed_since'] ?? ($fromFollowed && $into->followed_since?->toIso8601String() === $fromFollowed ? null : $into->followed_since);
                $into->update(['first_seen_at' => $b['first_seen_at'] ?? $into->first_seen_at, 'followed_since' => $followed,
                    'aired' => $aired ?: null, 'last_aired_at' => collect($aired)->max('at') ?? $b['last_aired_at'] ?? null, 'written_at' => null]);
            }
            $from->update(['merged_into' => null, 'merge_record' => null, 'written_at' => null, 'followed_since' => $r['from_followed_since'] ?? null]);
            // never merged again: the pair is judged, by hand
            \App\Models\StoryLink::record($from->id, $r['into'], 'unrelated', 0, $by, 'a merge undone on the review page');
            try {
                app(Scopes::class)->unwiden($from->fresh(), $into?->fresh());
            } catch (\Throwable $e) {
                logger()->warning("scopes after undoing the merge of story {$from->id}: ".$e->getMessage());   // never at the cost of the undo
            }
            logger()->info("merge undone: story {$from->id} \"{$from->title}\" out of {$r['into']} ({$n['items']} items back)");

            return $n;
        });
    }

    /** Distinctive words of a text (for linking stories, claims and places). */
    public static function words(string $text): array
    {
        return (new self)->tokens($text);
    }

    /** Live stories on the same thread, or about the same main country with words in common. */
    public static function related(Story $s, int $n = 6): Collection
    {
        $mine = self::words($s->title.' '.implode(' ', $s->known ?? []));
        $main = $s->countries[0] ?? null;
        $linked = \App\Models\StoryLink::relatedTo($s->id);

        return Story::live()->where('id', '!=', $s->id)->where('importance', '>', 0)->orderByDesc('importance')->limit(150)->get()
            ->filter(function (Story $o) use ($s, $mine, $main, $linked) {
                if ($s->thread && $o->thread === $s->thread || in_array($o->id, $linked, true)) {
                    return true;   // the same Wikipedia thread, or judged related (story_links)
                }
                $shared = count(array_intersect_key($mine, self::words($o->title.' '.implode(' ', $o->known ?? []))));

                return $main && in_array($main, $o->countries ?? [], true) && $shared >= 2 || $shared >= 4;
            })->take($n)->values();
    }

    /** Claims the analyst tracks that are about this story (3+ distinctive words in common). */
    public static function claims(Story $s): array
    {
        try {
            $claims = app(Analyst::class)->claims(200);
        } catch (\Throwable) {
            return [];
        }
        $mine = self::words($s->title.' '.implode(' ', $s->known ?? []));

        return collect($claims)->filter(fn ($c) => count(array_intersect_key($mine, self::words($c['text']))) >= 3)->take(6)->values()->all();
    }

    // --------------------------------------------------------------------------------------------

    private function tokens(string $title): array
    {
        $t = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(Str::ascii($title))) as $w) {
            if (mb_strlen($w) < 4 || in_array($w, self::STOP, true) || ctype_digit($w) && strlen($w) === 4) {
                continue;   // short words, stop words, bare years
            }
            $t[preg_replace('/(?<=[a-z]{4})(es|s)$/', '', $w)] = 1;   // crude plural folding
        }

        return $t;
    }

    /** Two items (by key) are the same story: similar words, compatible countries, and at most 36 h apart. */
    private function link(string $a, string $b): float
    {
        $x = $this->items[$a];
        $y = $this->items[$b];
        if ($x['at'] && $y['at'] && abs($x['at']->getTimestamp() - $y['at']->getTimestamp()) > 36 * 3600) {
            return 0;   // a disaster on Monday and a different one on Wednesday can be worded alike
        }

        return $this->similar($x['tokens'], $y['tokens'], $x['countries'], $y['countries']);
    }

    /** 0 = not the same story; otherwise a score (shared words). Items naming different countries never match. */
    private function similar(array $a, array $b, ?array $ca = null, ?array $cb = null): float
    {
        if ($ca && $cb && ! array_intersect_key($ca, $cb)) {
            return 0;   // "drone strike kills two in Zaporizhzhia" vs "… in Omdurman": same words, different wars
        }
        $both = array_intersect_key($a, $b);
        $shared = count($both);
        if ($shared < 3 || $shared / max(1, min(count($a), count($b))) < 0.4) {
            return 0;
        }
        // at least one shared word must be distinctive (a name or rare term), not just generic news words
        $rare = max(3, (int) (count($this->items) * 0.005));
        if ($this->df && ! array_filter(array_keys($both), fn ($w) => ($this->df[$w] ?? 0) <= $rare)) {
            return 0;
        }

        return $shared / max(1, min(count($a), count($b))) + $shared * 0.01;
    }

    private function candidates(string $k, array $index): array
    {
        $c = [];
        foreach ($this->items[$k]['tokens'] as $w => $_) {
            foreach ($index[$w] ?? [] as $o) {
                if ($o !== $k) {
                    $c[$o] = ($c[$o] ?? 0) + 1;
                }
            }
        }

        return array_keys(array_filter($c, fn ($n) => $n >= 3));
    }

    /** The live story whose scope a headline is inside (title and feed summary): [story id, fit] or null. */
    private function fitsScope(Scopes $scopes, array $live, array $it, array $excluded): ?array
    {
        return $scopes->best($live, $this->itemText($it), $it['at'], null, $excluded, $it['title']);
    }

    /** What of an item is tested against a scope: its title and its feed summary (as Scopes::text). */
    private function itemText(array $it): string
    {
        return $it['title'].(mb_strlen((string) ($it['summary'] ?? '')) >= 40 ? '. '.Str::limit($it['summary'], 400, '') : '');
    }

    private function attach(string $k, int $storyId, string $by = 'code'): void
    {
        $it = $this->items[$k];
        self::attachHeadline($it['id'], $storyId, $by, $it['wiki']);
        $this->items[$k]['story'] = $storyId;
    }

    /**
     * Put a headline (not yet in any story) into a story, with its Wikipedia entry when it is one. The grouping uses it,
     * and so does accepting a scope's "attach" on the review page. Returns false when the headline is in a story already.
     */
    public static function attachHeadline(int $headlineId, int $storyId, string $by = 'code', ?bool $wiki = null): bool
    {
        $item = StoryItem::firstOrCreate(['item_type' => 'headline', 'item_id' => $headlineId], ['story_id' => $storyId, 'linked_by' => $by]);
        if ($item->story_id !== $storyId) {
            return false;
        }
        if (($wiki ?? true) && ($w = WikiEvent::where('headline_id', $headlineId)->first())) {
            StoryItem::firstOrCreate(['item_type' => 'wiki_event', 'item_id' => $w->id], ['story_id' => $storyId]);
        }

        return true;
    }

    private function create(array $group, bool $confirmed = true): Story
    {
        // provisional title: a general outlet's headline (short and plain), else Wikipedia's sentence
        $pick = collect($group)->map(fn ($g) => $this->items[$g])
            ->sortBy(fn ($i) => [$i['wiki'] ? 1 : 0, abs(mb_strlen($i['title']) - 70)])->first();
        $at = collect($group)->map(fn ($g) => $this->items[$g]['at']);

        return DB::transaction(fn () => Story::create(['title' => Str::limit($pick['title'], 180, '…'),
            'first_seen_at' => $at->min(), 'last_seen_at' => $at->max(), 'confirmed_at' => $confirmed ? now() : null,
            'status' => $confirmed ? 'breaking' : 'unconfirmed']));
    }
}
