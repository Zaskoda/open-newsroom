<?php

namespace App\Http\Controllers;

use App\Models\Advice;
use App\Models\Event;
use App\Models\Story;
use App\Models\StoryCheck;
use App\Models\StoryLink;
use App\Models\StoryScope;
use App\Models\StoryScopeChange;
use App\Services\DataFacts;
use App\Services\Review;
use App\Services\Scopes;
use App\Services\ScriptCheck;
use App\Services\Stories;
use App\Services\StoryQuality;
use App\Support\Modes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The review page (/review, piece 5 of the plan): the pieces that run advisory first, their modes and what they advise,
 * the automatic merges (with undo), the checks that failed, and the scopes to look at. Protected like the admin page
 * (Middleware\AdminOnly); every change is a POST.
 */
class ReviewController extends Controller
{
    private const PIECES = [DataFacts::PIECE, Scopes::PIECE];

    private const STATUSES = ['advised', 'done', 'rejected'];

    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), [...self::STATUSES, 'all'], true) ? $request->query('status') : 'advised';
        $limit = max(5, min(200, (int) $request->query('limit', 15)));
        $hours = max(1, min(24 * 14, (int) $request->query('hours', 24)));

        return Inertia::render('Review', [
            'filter' => ['status' => $status, 'limit' => $limit, 'hours' => $hours],
            'flash' => fn () => session('review'),
            'modes' => fn () => Modes::all(),
            'switches' => fn () => Modes::history(),
            'numbers' => fn () => $this->numbers($hours),
            'advice' => fn () => collect(self::PIECES)->map(fn ($p) => ['piece' => $p, 'label' => Modes::PIECES[$p]['label'], 'mode' => Modes::get($p),
                'groups' => $this->groups($p, $status, $limit)])->all(),
            'merges' => fn () => $this->merges(),
            'checks' => fn () => $this->checks(),
            'broadcast' => fn () => $this->broadcast(),
            'scopes' => fn () => $this->scopes(),
        ]);
    }

    /** Who did it, for the record: the page and the address it was used from (there is no login). */
    private function by(Request $request): string
    {
        return 'review page ('.$request->ip().')';
    }

    public function mode(Request $request): RedirectResponse
    {
        $v = $request->validate(['piece' => 'required|string|in:'.implode(',', array_keys(Modes::PIECES)), 'mode' => 'required|string|in:advise,act,off']);
        if (! in_array($v['mode'], Modes::PIECES[$v['piece']]['modes'], true)) {
            return back()->withErrors(['mode' => Modes::PIECES[$v['piece']]['label'].' has no mode '.$v['mode'].'.']);
        }
        Modes::set($v['piece'], $v['mode'], $this->by($request));

        return back()->with('review', Modes::PIECES[$v['piece']]['label'].': '.$v['mode'].'.');
    }

    public function accept(Request $request, Advice $advice): RedirectResponse
    {
        $why = app(Review::class)->accept($advice, $this->by($request));

        return back()->with('review', $why === null ? 'Done.' : "Not done: {$why}.");
    }

    public function reject(Request $request, Advice $advice): RedirectResponse
    {
        $why = app(Review::class)->reject($advice, $this->by($request));

        return back()->with('review', $why === null ? 'Rejected: it will not be advised again.' : "Not rejected: {$why}.");
    }

    /** Accept or reject every advised row of one group (piece + action), at most 200 at a time. */
    public function bulk(Request $request): RedirectResponse
    {
        $v = $request->validate(['piece' => 'required|string|in:'.implode(',', self::PIECES), 'action' => 'required|string|max:40', 'do' => 'required|in:accept,reject']);
        $review = app(Review::class);
        $by = $this->by($request);
        $n = ['done' => 0, 'not' => 0];
        $rows = Advice::where('piece', $v['piece'])->where('action', $v['action'])->where('status', 'advised')->latest('updated_at')->limit(200)->get();
        foreach ($rows as $a) {
            $why = $v['do'] === 'accept' ? $review->accept($a, $by) : $review->reject($a, $by);
            $n[$why === null ? 'done' : 'not']++;
        }

        return back()->with('review', ($v['do'] === 'accept' ? 'Accepted' : 'Rejected')." {$n['done']}".($n['not'] ? ", {$n['not']} no longer applied" : '').'.');
    }

    /** Undo an automatic merge (Stories::unmerge); for a merge from before the record existed, only keep the pair apart. */
    public function undo(Request $request, Story $story): RedirectResponse
    {
        if (! $story->merged_into) {
            return back()->with('review', 'That story is not merged (undone already?).');
        }
        $n = Stories::unmerge($story, $this->by($request));
        if ($n === null) {
            return back()->with('review', 'This merge was made before merges were recorded: it cannot be undone. Use "never again" to keep the pair apart from now on.');
        }
        app(Stories::class)->refresh();

        return back()->with('review', "Undone: {$n['items']} items, {$n['cards']} fact cards, {$n['facts']} facts and {$n['events']} measured events went back. Both stories will be written again.");
    }

    /** An older merge (no record): the pair is recorded unrelated by hand, so the merge check never joins them again. */
    public function apart(Request $request, Story $story): RedirectResponse
    {
        abort_unless($story->merged_into, 422);
        StoryLink::record($story->id, $story->merged_into, 'unrelated', 0, $this->by($request), 'marked a wrong merge on the review page (not undone)');

        return back()->with('review', 'Recorded: these two are not one story. The merge itself stays (it was not recorded).');
    }

    /** Edit a story's scope by hand (from its story page): the fields sent are set and locked (Scopes::edit). */
    public function scope(Request $request, Story $story): RedirectResponse
    {
        $v = $request->validate(['event' => 'sometimes|nullable|string|max:300', 'who' => 'sometimes|nullable|string|max:600', 'where' => 'sometimes|nullable|string|max:400',
            'from_date' => 'sometimes|nullable|date', 'until_date' => 'sometimes|nullable|date', 'includes' => 'sometimes|nullable|string|max:600',
            'excludes' => 'sometimes|nullable|string|max:600', 'why' => 'nullable|string|max:200']);
        $old = StoryScope::where('story_id', $story->id)->first();
        $list = fn ($s) => array_values(array_filter(array_map('trim', preg_split('/[\n,·;]+/u', (string) $s))));
        $fields = [];
        foreach (['event', 'who', 'where', 'from_date', 'until_date', 'includes', 'excludes'] as $f) {
            if (! array_key_exists($f, $v)) {
                continue;
            }
            $value = in_array($f, ['who', 'where', 'includes', 'excludes'], true) ? $list($v[$f]) : ($v[$f] === null || $v[$f] === '' ? null : trim($v[$f]));
            $was = $old?->$f;
            $was = $was instanceof \DateTimeInterface ? $was->format('Y-m-d') : $was;
            if ($value !== $was) {   // only what changed is set and locked
                $fields[$f] = $value;
            }
        }
        if ($fields) {
            app(Scopes::class)->edit($story, $fields, (string) ($v['why'] ?? 'edited on the story page'));
        }

        return back()->with('review', $fields ? 'Scope saved; locked: '.implode(', ', array_keys($fields)).'.' : 'Nothing changed.');
    }

    // --- the page's data -----------------------------------------------------------------------------------------------

    private function numbers(int $hours): array
    {
        $r = app(StoryQuality::class)->report($hours, false);
        $plain = fn ($rows) => collect($rows)->map(fn ($a) => $a instanceof Advice ? ['id' => $a->id, 'action' => $a->action] : $a)->all();
        $r['data']['latest'] = $plain($r['data']['latest']);
        $r['scopes']['latest'] = $plain($r['scopes']['latest']);
        $r['broadcast']['latest'] = $plain($r['broadcast']['latest']);

        return $r;
    }

    /** One piece's advice by action: counts by status, and the rows of the chosen status, newest first. */
    private function groups(string $piece, string $status, int $limit): array
    {
        $counts = Advice::where('piece', $piece)->selectRaw('action, status, count(*) n')->groupBy('action', 'status')->get()
            ->groupBy('action')->map(fn ($g) => $g->pluck('n', 'status')->map(fn ($n) => (int) $n));

        return $counts->map(function ($c, $action) use ($piece, $status, $limit) {
            $rows = Advice::where('piece', $piece)->where('action', $action)->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->latest('updated_at')->limit($limit)->get();

            return ['action' => $action, 'label' => self::LABELS[$piece][$action] ?? $action, 'counts' => $c->all(),
                'accept' => in_array($action, Review::ACCEPT[$piece] ?? [], true), 'reject' => in_array($action, Review::REJECT[$piece] ?? [], true),
                'rows' => $this->rows($rows)];
        })->sortByDesc(fn ($g) => $g['counts']['advised'] ?? 0)->values()->all();
    }

    private const LABELS = [
        DataFacts::PIECE => ['attach' => 'Attach a measurement to its story', 'start' => 'Start a story from a measurement', 'update' => 'Update a data story',
            'merge' => 'Fold a data story into the news story', 'propose_pair' => 'Two stories about one measured event'],
        Scopes::PIECE => ['attach' => 'Attach a headline inside a scope', 'release' => 'Release a headline outside its scope', 'propose_pair' => 'Two stories with overlapping scopes',
            'scope_suspect' => 'A scope that looks wrong', 'bears_on' => 'A connection nobody reported'],
    ];

    /** Advice rows in plain words: `parts` is the sentence, each part plain text or a link (`href` on the site, `ext` outside). */
    private function rows(Collection $rows): array
    {
        $storyIds = $rows->flatMap(fn ($a) => array_filter([$a->detail['story_id'] ?? null, $a->detail['with'] ?? null, $a->detail['into'] ?? null,
            $a->subject_type === 'story' ? $a->subject_id : null]))->unique();
        $stories = Story::whereIn('id', $storyIds)->get(['id', 'title', 'merged_into'])->keyBy('id');
        $events = Event::whereIn('id', $rows->filter(fn ($a) => $a->subject_type === 'event')->pluck('subject_id')
            ->merge($rows->pluck('detail.event_id')->filter()))->get(['id', 'title', 'url'])->keyBy('id');
        $story = fn ($id, $fallback = null) => ['t' => $stories[$id]->title ?? $fallback ?? "story {$id}", 'href' => "/stories/{$id}",
            'note' => isset($stories[$id]) && $stories[$id]->merged_into ? "merged into {$stories[$id]->merged_into}" : null];
        $event = fn ($id, $fallback = null) => ['t' => $events[$id]->title ?? $fallback ?? "event {$id}", 'ext' => $events[$id]->url ?? null];
        $q = fn ($s) => ['t' => '“'.$s.'”', 'quote' => true];

        return $rows->map(function (Advice $a) use ($story, $event, $q) {
            $d = $a->detail ?? [];
            $score = isset($d['score']) ? ['t' => " (score {$d['score']}".(! empty($d['reasons']) ? ': '.implode('; ', array_slice($d['reasons'], 0, 4)) : '').')', 'muted' => true] : null;
            $parts = match ("{$a->piece}.{$a->action}") {
                'data_facts.attach' => [['t' => 'Attach '], $event($a->subject_id, $d['event'] ?? null), ['t' => ' to '], $story($d['story_id'] ?? 0, $d['story'] ?? null), $score],
                'data_facts.start' => [['t' => 'Start a story '], $q($d['title'] ?? ''), ['t' => ' from '], $event($a->subject_id, $d['event'] ?? null)],
                'data_facts.update' => [['t' => 'Update data story '], $story($d['story_id'] ?? 0), ['t' => ' from '], $event($a->subject_id, $d['event'] ?? null)],
                'data_facts.merge' => [['t' => 'Fold data story '], $story($a->subject_id, $d['from'] ?? null), ['t' => ' into '], $story($d['into'] ?? 0, $d['into_title'] ?? null)],
                'data_facts.propose_pair', 'scopes.propose_pair' => [$story($a->subject_id, $d['a'] ?? null), ['t' => ' and '], $story($d['with'] ?? 0, $d['b'] ?? null),
                    ['t' => ' may be one story', 'muted' => false],
                    ['t' => isset($d['why']) ? " ({$d['why']})" : (isset($d['shared']) ? ' (both name '.implode(', ', [...($d['shared']['who'] ?? []), ...($d['shared']['where'] ?? [])]).')' : ''), 'muted' => true]],
                'scopes.attach' => [['t' => 'Attach '], $q($d['headline'] ?? "headline {$a->subject_id}"), ['t' => ' to '], $story($d['story_id'] ?? 0, $d['story'] ?? null), $score],
                'scopes.release' => [['t' => 'Release '], $q($d['headline'] ?? "headline {$a->subject_id}"), ['t' => ' from '], $story($d['story_id'] ?? 0, $d['story'] ?? null), $score],
                'scopes.scope_suspect' => [['t' => 'The scope of '], $story($a->subject_id, $d['story'] ?? null), ['t' => ' looks wrong: most of its '.($d['headlines'] ?? '?').' headlines fall outside '],
                    $q($d['event'] ?? '')],
                'scopes.bears_on' => [$story($a->subject_id, $d['a'] ?? null), ['t' => ' bears on '], $story($d['with'] ?? 0, $d['b'] ?? null), ['t' => isset($d['how']) ? ": {$d['how']}" : '', 'muted' => true]],
                default => [['t' => "{$a->action} {$a->subject_type} {$a->subject_id}"]],
            };
            $more = match ("{$a->piece}.{$a->action}") {
                'data_facts.attach', 'data_facts.update' => $d['facts'] ?? [],
                'data_facts.start' => $d['known'] ?? $d['facts'] ?? [],
                default => [],
            };

            return ['id' => $a->id, 'action' => $a->action, 'status' => $a->status, 'parts' => array_values(array_filter($parts)), 'more' => array_slice($more, 0, 8),
                'at' => $a->updated_at?->toIso8601String(), 'first' => $a->created_at?->toIso8601String(),
                'reviewed' => $a->reviewed_at ? ['by' => $a->reviewed_by, 'at' => $a->reviewed_at->toIso8601String()] : null,
                'edit' => $a->action === 'scope_suspect' ? "/stories/{$a->subject_id}#scope" : null];
        })->all();
    }

    /** The latest merges: who judged them, and whether they can be undone. */
    private function merges(): array
    {
        $folded = Story::whereNotNull('merged_into')->latest('updated_at')->limit(30)->get();
        $into = Story::whereIn('id', $folded->pluck('merged_into'))->get(['id', 'title', 'merged_into'])->keyBy('id');

        return $folded->map(function (Story $s) use ($into) {
            $link = StoryLink::between($s->id, $s->merged_into);
            $r = $s->merge_record;

            return ['id' => $s->id, 'title' => $s->title, 'into' => ['id' => $s->merged_into, 'title' => $into[$s->merged_into]->title ?? null],
                'at' => $r['at'] ?? $s->updated_at?->toIso8601String(),
                'by' => $link ? ($link->relation === 'same' ? 'the merge check'.($link->by ? " ({$link->by})" : '') : "judged {$link->relation} since ({$link->by})") : ($s->model === 'data' ? 'data facts' : 'by hand (stories:merge)'),
                'apart' => $link && $link->relation !== 'same',
                'undo' => $r ? ['items' => count($r['items'] ?? []), 'cards' => count($r['cards'] ?? []),
                    'facts' => count($r['facts'] ?? []) + count($r['dropped_facts'] ?? []), 'events' => count($r['events'] ?? []) + count($r['dropped_events'] ?? [])] : null];
        })->all();
    }

    /** Story writings that failed a check: the problems, the answer that was not used, and the story's text now. */
    private function checks(): array
    {
        $rows = StoryCheck::latest('id')->limit(25)->get();
        $stories = Story::whereIn('id', $rows->pluck('story_id'))->get(['id', 'title', 'known', 'written_at', 'model'])->keyBy('id');

        return $rows->map(fn (StoryCheck $c) => ['id' => $c->id, 'story_id' => $c->story_id, 'outcome' => $c->outcome, 'at' => $c->created_at?->toIso8601String(),
            'model' => $c->model, 'first' => [...($c->first['hard'] ?? []), ...($c->first['soft'] ?? [])], 'hard' => $c->first['hard'] ?? [],
            'second' => $c->second ? [...($c->second['hard'] ?? []), ...($c->second['soft'] ?? [])] : null,
            'rejected' => $c->rejected ? ['title' => $c->rejected['title'] ?? null, 'known' => array_values(array_filter((array) ($c->rejected['known'] ?? []), 'is_string'))] : null,
            'now' => isset($stories[$c->story_id]) ? ['title' => $stories[$c->story_id]->title, 'known' => $stories[$c->story_id]->known ?? []] : null])->all();
    }

    /** The broadcast check's findings, per edition: each line with the number its evidence does not hold. */
    private function broadcast(): array
    {
        $rows = Advice::where('piece', ScriptCheck::PIECE)->latest('id')->limit(300)->get();
        $stories = Story::whereIn('id', $rows->where('subject_type', 'story')->pluck('subject_id'))->pluck('title', 'id');

        return $rows->groupBy(fn ($a) => $a->action === 'checked' ? $a->subject_id : ($a->detail['broadcast'] ?? 0))->take(10)->map(function ($g, $id) use ($stories) {
            $run = $g->firstWhere('action', 'checked');

            return ['broadcast' => $id ?: null, 'edition' => $run->detail['edition'] ?? $g->first()->detail['edition'] ?? null,
                'at' => ($run ?? $g->first())->created_at?->toIso8601String(), 'mode' => $run->detail['mode'] ?? null,
                'lines' => $run->detail['lines'] ?? null, 'problems' => $run->detail['problems'] ?? null, 'repaired' => $run->detail['repaired'] ?? null,
                'findings' => $g->where('action', '!=', 'checked')->map(fn ($a) => ['id' => $a->id, 'kind' => $a->action, 'story_id' => $a->subject_id,
                    'story' => $stories[$a->subject_id] ?? null, 'line' => $a->detail['line'] ?? '', 'number' => $a->detail['number'] ?? null,
                    'repaired' => $a->detail['repaired'] ?? null])->values()->all()];
        })->values()->all();
    }

    /** Scopes worth a look: the suspect ones, the recently widened, and the latest edits by hand. */
    private function scopes(): array
    {
        $suspect = Advice::where('piece', Scopes::PIECE)->where('action', 'scope_suspect')->where('status', 'advised')->latest('updated_at')->limit(15)->get();
        $changes = StoryScopeChange::whereIn('change', ['merge', 'development', 'hand', 'unmerge'])->latest('id')->limit(20)->get();
        $ids = $suspect->pluck('subject_id')->merge($changes->pluck('story_id'))->unique();
        $stories = Story::whereIn('id', $ids)->get(['id', 'title', 'merged_into'])->keyBy('id');
        $scopes = StoryScope::whereIn('story_id', $ids)->get()->keyBy('story_id');
        $scope = fn ($id) => isset($scopes[$id]) ? ['event' => $scopes[$id]->event, 'who' => $scopes[$id]->who ?? [], 'where' => $scopes[$id]->where ?? [],
            'locked' => $scopes[$id]->locked ?? []] : null;

        return [
            'suspect' => $suspect->map(fn ($a) => ['advice' => $a->id, 'story_id' => $a->subject_id, 'title' => $stories[$a->subject_id]->title ?? ($a->detail['story'] ?? null),
                'headlines' => $a->detail['headlines'] ?? null, 'at' => $a->updated_at?->toIso8601String(), 'scope' => $scope($a->subject_id)])->all(),
            'changes' => $changes->map(fn ($c) => ['story_id' => $c->story_id, 'title' => $stories[$c->story_id]->title ?? null, 'change' => StoryScopeChange::LABELS[$c->change] ?? $c->change,
                'by' => $c->by, 'at' => $c->created_at?->toIso8601String(), 'detail' => $this->changeWords($c->detail ?? []), 'scope' => $scope($c->story_id)])->all(),
        ];
    }

    /** A scope change's detail in a few words (what was added, dropped or set). */
    private function changeWords(array $d): string
    {
        $out = [];
        foreach ($d as $k => $v) {
            if (in_array($k, ['from', 'why'], true) || $v === [] || $v === null) {
                continue;
            }
            $out[] = str_replace('_', ' ', $k).': '.(is_array($v) ? implode(', ', array_map(fn ($x) => is_array($x) ? implode(', ', $x) : (string) $x, $v)) : (string) $v);
        }

        return mb_substr(implode(' · ', $out), 0, 240);
    }
}
