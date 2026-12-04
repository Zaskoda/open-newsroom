<?php

namespace App\Services;

use App\Models\Advice;
use App\Models\Story;
use App\Models\StoryCheck;
use App\Models\StoryEvent;
use App\Models\StoryLink;
use App\Models\StoryScope;
use App\Models\StoryScopeChange;
use App\Support\Modes;
use Illuminate\Support\Facades\DB;

/**
 * How well the story desk is doing, as numbers: what `stories:quality` prints and the review page's header shows
 * (one set of queries for both). Every section covers the last $hours, except what is "now".
 */
class StoryQuality
{
    public function report(int $hours = 24, bool $clusters = true): array
    {
        $since = now()->subHours($hours);

        return ['hours' => $hours, 'stories' => $this->stories($since), 'checks' => $this->checks($since), 'merges' => $this->merges($since),
            'data' => $this->data($since), 'scopes' => $this->scopes($since, $clusters), 'broadcast' => $this->broadcast($since), 'dates' => $this->dates($since)];
    }

    public function stories($since): array
    {
        $written = Story::where('written_at', '>=', $since)->whereNull('merged_into');

        return ['written' => (clone $written)->count(), 'by_hand' => (clone $written)->where('model', 'like', '%standing in%')->count(),
            'live' => Story::live()->where('importance', '>', 1)->count(),
            'waiting' => Stories::top(20, 1)->filter(fn (Story $s) => ! $s->written_at)->count(),
            'kinds' => (clone $written)->selectRaw('kind, count(*) n')->groupBy('kind')->orderByDesc('n')->get()->map(fn ($r) => ['kind' => $r->kind ?? 'none', 'n' => (int) $r->n])->all()];
    }

    public function checks($since): array
    {
        $checks = StoryCheck::where('created_at', '>=', $since)->get();
        $why = $checks->flatMap(fn ($c) => [...($c->first['hard'] ?? []), ...($c->first['soft'] ?? [])])->map(fn ($p) => self::reason($p))->countBy()->sortDesc();

        return ['failed' => $checks->count(), 'fixed' => $checks->where('outcome', 'fixed')->count(), 'flagged' => $checks->where('outcome', 'flagged')->count(),
            'kept_old' => $checks->where('outcome', 'kept_old')->count(), 'reasons' => $why->all(),
            'bad' => $checks->whereIn('outcome', ['flagged', 'kept_old'])->take(8)->map(fn ($c) => ['story_id' => $c->story_id, 'outcome' => $c->outcome,
                'problem' => ($c->second ?? $c->first)['hard'][0] ?? ''])->values()->all()];
    }

    /** A check's problem sentence as a short reason. */
    public static function reason(string $p): string
    {
        return match (true) {
            str_contains($p, 'leave out facts') => 'facts left out', str_contains($p, 'tell the same fact') => 'a fact told twice',
            str_contains($p, 'Only a headline says') => 'a number only a headline has',
            str_contains($p, 'number') => 'a number not in the sources', str_contains($p, 'names are not') => 'a name not in the sources',
            str_contains($p, 'kind') => 'the kind does not fit', str_contains($p, 'title and the bullets') => 'title and bullets do not match',
            str_contains($p, 'Upstract') => 'the aggregator named', default => 'other'
        };
    }

    public function merges($since): array
    {
        $links = StoryLink::where('created_at', '>=', $since)->whereIn('relation', StoryLinks::RELATIONS)->get();

        return ['judged' => $links->count(), 'same' => $links->where('relation', 'same')->count(), 'related' => $links->where('relation', 'related')->count(),
            'unrelated' => $links->where('relation', 'unrelated')->count(),
            'folded' => Story::whereNotNull('merged_into')->where('updated_at', '>=', $since)->latest('updated_at')->take(10)->get()
                ->map(fn ($s) => ['id' => $s->id, 'title' => $s->title, 'into' => $s->merged_into])->all()];
    }

    public function data($since): array
    {
        $advice = Advice::where('piece', DataFacts::PIECE)->where('updated_at', '>=', $since)->get();
        $links = StoryEvent::where('created_at', '>=', $since)->get();

        return ['mode' => Modes::get(DataFacts::PIECE), 'significant' => app(DataFacts::class)->significant()->count(),
            'attached' => $links->where('how', 'match')->count(), 'started' => $links->where('how', 'started')->count(),
            'merged' => $advice->where('action', 'merge')->where('status', 'done')->count(), 'pending' => $advice->where('status', 'advised')->count(),
            'latest' => $advice->where('status', 'advised')->sortByDesc('updated_at')->take(8)->values()->all()];
    }

    public function scopes($since, bool $clusters = true): array
    {
        $live = Story::live()->whereNotNull('confirmed_at')->pluck('id');
        $scopes = StoryScope::whereIn('story_id', $live)->get();
        $sa = Advice::where('piece', Scopes::PIECE)->where('updated_at', '>=', $since)->get();
        $count = fn ($action) => ['all' => $sa->where('action', $action)->count(), 'done' => $sa->where('action', $action)->where('status', 'done')->count()];
        $bears = StoryLink::whereIn('relation', ['bears_on', 'no_bearing'])->where('updated_at', '>=', $since)->get();
        $cl = $clusters ? app(StoryGraph::class)->clusters(true) : null;

        return ['mode' => Modes::get(Scopes::PIECE), 'live' => $live->count(), 'with_scope' => $scopes->count(),
            'by_model' => $scopes->whereNotIn('by', ['code', 'hand'])->count(), 'by_code' => $scopes->where('by', 'code')->count(),
            'by_hand' => $scopes->where('by', 'hand')->count(), 'locked' => $scopes->filter(fn ($x) => $x->locked)->count(),
            'attach' => $count('attach'), 'release' => $count('release'), 'propose_pair' => $count('propose_pair'), 'scope_suspect' => $count('scope_suspect'),
            'latest' => $sa->whereIn('action', ['attach', 'release'])->sortByDesc('updated_at')->take(6)->values()->all(),
            'changes' => StoryScopeChange::where('created_at', '>=', $since)->get()->countBy('change')->all(),
            'clusters' => $cl === null ? null : ['count' => count($cl), 'stories' => array_sum(array_column($cl, 'size')), 'top' => array_slice($cl, 0, 5)],
            'bears' => ['asked' => $bears->count(), 'accepted' => $bears->where('relation', 'bears_on')->count(), 'rejected' => $bears->where('relation', 'no_bearing')->count(),
                'latest' => $bears->where('relation', 'bears_on')->take(5)->map(fn ($l) => ['a' => $l->story_a, 'b' => $l->story_b, 'note' => (string) $l->note])->values()->all()]];
    }

    public function broadcast($since): array
    {
        $bc = Advice::where('piece', ScriptCheck::PIECE)->where('updated_at', '>=', $since)->get();
        $runs = $bc->where('action', 'checked');

        return ['mode' => Modes::get(ScriptCheck::PIECE), 'editions' => $runs->count(), 'lines' => $runs->sum(fn ($a) => $a->detail['lines'] ?? 0),
            'problems' => $runs->sum(fn ($a) => $a->detail['problems'] ?? 0), 'repaired' => $runs->sum(fn ($a) => $a->detail['repaired'] ?? 0),
            'latest' => $bc->where('action', '!=', 'checked')->sortByDesc('id')->take(8)->values()->all()];
    }

    /** Sources dating their items after we fetched them (the sign of the time-zone bug). */
    public function dates($since): array
    {
        // the date maths in PHP: every database does it its own way in SQL
        return DB::table('headlines')->where('created_at', '>=', $since)->whereNotNull('published_at')
            ->get(['source_key', 'published_at', 'created_at'])->groupBy('source_key')
            ->map(function ($rows, $source) {
                $diffs = $rows->map(fn ($r) => (strtotime((string) $r->published_at) - strtotime((string) $r->created_at)) / 3600);

                return ['source' => $source, 'ahead' => $diffs->filter(fn ($h) => $h > 10 / 60)->count(), 'n' => $rows->count(), 'hours' => round($diffs->avg(), 1)];
            })
            ->filter(fn ($o) => $o['ahead'] > 0 && $o['n'] >= 3)->sortByDesc('ahead')->values()->all();
    }
}
