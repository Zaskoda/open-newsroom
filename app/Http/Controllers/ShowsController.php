<?php

namespace App\Http\Controllers;

use App\Models\Broadcast;
use App\Models\Location;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Shows section (docs/PLAN-NAVIGATION.md Phase 1, widened by PLAN-SHOWS S6): every programme has a list before
 * its player. /shows lists the editions of one show (a tab per show in config/shows.php), /shows/{id} reads one
 * without playing it, /shows/{id}/watch plays it (the Broadcast player, KioskBroadcast.vue, given that edition).
 * The unattended screen (/screens/broadcast, and the old /kiosk/broadcast) stays DashboardController::kioskBroadcast.
 *
 * Nothing here hard-codes a show: titles and the list of tabs come from the registry, so a new key in
 * `broadcasts.show` gets its tab by being added there.
 */
class ShowsController extends Controller
{
    /** The registry, with its keys inside (and a News entry even if the config were missing). */
    public static function registry(): array
    {
        $shows = config('shows.shows') ?: ['news' => ['title' => config('newsroom.name').' News', 'short' => 'News', 'about' => '', 'when' => '']];

        return collect($shows)->map(fn ($s, $k) => ['key' => $k, 'title' => $s['title'] ?? $k, 'short' => $s['short'] ?? ($s['title'] ?? $k),
            'about' => $s['about'] ?? '', 'when' => $s['when'] ?? ''])->all();
    }

    /** The list: one show's editions, newest first (the page groups them by day). ?show=key&page=n; ?show=tour: The Grand Tour. */
    public function index(Request $request): Response
    {
        $shows = self::registry();
        $tours = config('shows.recordings') ?: [];
        $tab = (string) $request->query('show', 'news');
        if (! isset($shows[$tab]) && ! isset($tours[$tab])) {
            $tab = 'news';
        }
        $page = max(1, $request->integer('page', 1));
        $per = $tab === 'hourly' ? 48 : 20;   // On the Hour makes up to 24 a day: two days a page

        $rows = [];
        $more = false;
        $pairs = [];
        if (isset($tours[$tab])) {
            [$pairs, $more] = self::tours($tours[$tab]['parts'] ?? ['places', 'long-way'], $page, $per);
        } else {
            $list = Broadcast::where('show', $tab)->orderByDesc('date')->orderByDesc('id')->skip(($page - 1) * $per)->take($per + 1)->get();
            $more = $list->count() > $per;
            $rows = self::rows($list->take($per));
        }

        return Inertia::render('Shows', [
            'shows' => array_values($shows),
            'recordings' => collect($tours)->map(fn ($r, $k) => ['key' => $k, 'title' => $r['title'] ?? $k, 'about' => $r['about'] ?? '', 'when' => $r['when'] ?? '',
                'parts' => $r['parts'] ?? []])->values()->all(),
            'tab' => $tab, 'page' => $page, 'more' => $more,
            'counts' => Broadcast::select('show')->selectRaw('count(*) as n')->groupBy('show')->pluck('n', 'show')->all(),
            // "Watch the latest": the player's address (for The Grand Tour, the newest pair)
            'latest' => isset($shows[$tab]) ? (($id = Broadcast::where('show', $tab)->where('status', 'ready')->latest('id')->value('id')) ? "/shows/{$id}/watch" : null)
                : ($pairs[0]['watch'] ?? null),
            'rows' => $rows, 'tours' => $pairs,
            'tz' => self::tz(),
        ]);
    }

    /** Read an edition without playing it: every segment, who speaks, every line, its pictures, the stories it told. */
    public function show(Broadcast $broadcast): Response
    {
        $p = $broadcast->present();
        $storyIds = collect($p['segments'])->flatMap(fn ($s) => $s['lines'] ?? [])->pluck('story_id')->filter()->unique()->values();
        $children = Broadcast::where('parent_id', $broadcast->id)->latest('id')->get();
        $parent = $broadcast->parent_id ? Broadcast::find($broadcast->parent_id) : null;

        return Inertia::render('Show', [
            'broadcast' => $p + ['status' => $broadcast->status, 'error' => $broadcast->status === 'failed' ? $broadcast->error : null],
            'show' => self::registry()[$broadcast->show] ?? ['key' => $broadcast->show, 'title' => $broadcast->show, 'short' => $broadcast->show, 'about' => '', 'when' => ''],
            'summary' => self::rows(collect([$broadcast]))[0],
            'parent' => $parent ? self::rows(collect([$parent]))[0] : null,
            'children' => self::rows($children),
            // the edition before and after in the same show, to page through without going back to the list
            'prev' => Broadcast::where('show', $broadcast->show)->where('id', '<', $broadcast->id)->latest('id')->value('id'),
            'next' => Broadcast::where('show', $broadcast->show)->where('id', '>', $broadcast->id)->oldest('id')->value('id'),
            'stories' => \App\Models\Story::whereIn('id', $storyIds)->get(['id', 'title', 'kind'])->map(fn ($s) => ['id' => $s->id, 'title' => $s->title, 'kind' => $s->kind])->values()->all(),
            'tz' => self::tz(),
        ]);
    }

    /**
     * The player for one edition: KioskBroadcast.vue with this broadcast (any show). The page reads ?from=segmentKey
     * (start there), ?then=id (play that show next, after a two-second title card), ?places=0|1 and ?record=1 itself.
     */
    public function watch(Request $request, Broadcast $broadcast): Response
    {
        $tz = self::tz();
        [$name, $at] = Broadcast::next($tz);
        $then = $request->integer('then') ?: null;
        $show = self::registry()[$broadcast->show] ?? null;
        // ?static=1: the page as a file (Commands\ExportShow): this edition alone, nothing personal, no calls home
        if ($request->query('static') === '1') {
            return Inertia::render('KioskBroadcast', [
                'broadcast' => $broadcast->status === 'ready' ? $broadcast->present() : null, 'pinned' => $broadcast->id, 'places' => [],
                'editions' => [], 'next' => ['name' => '', 'at' => now()->addYear()->toIso8601String()], 'tz' => 'UTC',
                'narrationSettings' => \App\Services\Narrator::DEFAULTS, 'hereLat' => null, 'crew' => self::crew(),
                'show' => $show ? ['key' => $show['key'], 'title' => $show['title'], 'short' => $show['short']] : null,
                'pausable' => true, 'then' => null, 'thenShow' => null, 'staticSite' => true,
            ]);
        }

        return Inertia::render('KioskBroadcast', [
            'broadcast' => fn () => $broadcast->status === 'ready' ? $broadcast->present() : null,
            'pinned' => $broadcast->id,
            // a news edition's places report (The Rounds), spliced in before the close when Places is on
            'places' => fn () => Broadcast::where('show', 'places')->where('status', 'ready')->where('parent_id', $broadcast->id)->latest('id')->get()
                ->unique('parent_id')->map->present()->values()->all(),
            'editions' => fn () => Broadcast::where('show', $broadcast->show)->where('status', 'ready')->latest('id')->limit(15)->get(['id', 'edition', 'date', 'seconds'])
                ->map(fn ($b) => ['id' => $b->id, 'edition' => $b->edition, 'date' => $b->date->toDateString(), 'seconds' => round($b->seconds)])->all(),
            'next' => ['name' => $name, 'at' => $at->toIso8601String()], 'tz' => $tz,
            'narrationSettings' => fn () => \App\Services\Narrator::settings(),
            'hereLat' => fn () => Location::where('is_home', true)->value('latitude'),
            'crew' => fn () => self::crew(),
            // what makes this page a show's page and not the screen: its title, the way back, and what plays after it
            'show' => $show ? ['key' => $show['key'], 'title' => $show['title'], 'short' => $show['short']] : null,
            'back' => '/shows?show='.urlencode($broadcast->show),
            // the web player can be paused (someone walks in); never while recording, nor with ?kiosk=1 (unattended)
            'pausable' => $request->query('record') !== '1' && $request->query('kiosk') !== '1',
            'then' => fn () => $then ? Broadcast::where('status', 'ready')->find($then)?->present() : null,
            'thenShow' => fn () => $then ? (self::registry()[Broadcast::whereKey($then)->value('show') ?? ''] ?? null) : null,
        ]);
    }

    /**
     * Visual fixtures (the payload shapes in docs/SHOWS-BIBLE.md "Pictures"), drawn by BroadcastVisual on a stage, for
     * building and checking the new pictures without real rows. Only locally, or with ?demo=1.
     */
    public function demo(Request $request, ?string $type = null): Response
    {
        abort_unless(app()->isLocal() || $request->query('demo') === '1', 404);
        $tz = self::tz();
        [$name, $at] = Broadcast::next($tz);
        $fx = self::fixtures();
        // /shows/demo/play-hourly, /shows/demo/play-long-way: the player itself on a made-up edition (silent: no audio files)
        if ($type && str_starts_with($type, 'play-') && isset($fx['editions'][substr($type, 5)])) {
            $e = $fx['editions'][substr($type, 5)];

            return Inertia::render('KioskBroadcast', ['broadcast' => $e, 'pinned' => $e['id'], 'places' => [], 'editions' => [], 'tz' => $tz,
                'next' => ['name' => $name, 'at' => $at->toIso8601String()], 'narrationSettings' => \App\Services\Narrator::settings(),
                'hereLat' => null, 'crew' => self::crew(), 'show' => self::registry()[$e['show']] ?? null, 'back' => '/shows/demo', 'then' => null, 'thenShow' => null]);
        }

        return Inertia::render('ShowsDemo', ['type' => $type, 'tz' => $tz, 'next' => ['name' => $name, 'at' => $at->toIso8601String()], 'visuals' => $fx['visuals'],
            'plays' => array_keys($fx['editions'])]);
    }

    /** The bible's picture payloads, filled in by hand, and two short made-up editions that use them. */
    private static function fixtures(): array
    {
        $legs = [['name' => 'Chamonix', 'lat' => 45.92, 'lon' => 6.87], ['name' => 'Zermatt', 'lat' => 46.02, 'lon' => 7.75], ['name' => 'St. Anton', 'lat' => 47.13, 'lon' => 10.27],
            ['name' => 'Niseko', 'lat' => 42.8, 'lon' => 140.69], ['name' => 'Crystal Mountain', 'lat' => 46.93, 'lon' => -121.47]];
        $route = fn (int $at) => ['type' => 'route', 'leg' => 'The Mountains', 'at' => $at,
            'places' => array_map(fn ($p, $i) => $p + ['done' => $i < $at], $legs, array_keys($legs))];
        $europe = [['name' => 'Lisbon', 'lat' => 38.72, 'lon' => -9.14, 'done' => true], ['name' => 'Madrid', 'lat' => 40.42, 'lon' => -3.7, 'done' => true],
            ['name' => 'Paris', 'lat' => 48.86, 'lon' => 2.35, 'done' => false], ['name' => 'Berlin', 'lat' => 52.52, 'lon' => 13.4, 'done' => false],
            ['name' => 'Oslo', 'lat' => 59.91, 'lon' => 10.75, 'done' => false], ['name' => 'Nairobi', 'lat' => -1.29, 'lon' => 36.82, 'done' => false]];
        $visuals = [
            'route' => [$route(0), $route(2), ['type' => 'route', 'leg' => 'Europe and Africa', 'at' => 'Paris', 'places' => $europe]],
            'leg' => [['type' => 'leg', 'leg' => 'mountains', 'title' => 'The Mountains'], ['type' => 'leg', 'leg' => 'europe-africa', 'title' => 'Europe and Africa', 'places' => $europe]],
            'hour' => [['type' => 'hour', 'hour' => 10, 'count' => 3], ['type' => 'hour', 'hour' => 0, 'count' => 1], ['type' => 'hour', 'hour' => 15, 'count' => 5]],
            'hour-item' => [
                ['type' => 'hour-item', 'n' => 1, 'of' => 3, 'kind' => 'story', 'title' => 'Iran denies the Kuwait strike.'],
                ['type' => 'hour-item', 'n' => 2, 'of' => 3, 'kind' => 'market', 'title' => 'Bitcoin is down two percent in the hour, to fifty-nine thousand.',
                    'figure' => ['name' => 'Bitcoin', 'price' => 59012, 'change_pct' => -2.1]],
                ['type' => 'hour-item', 'n' => 3, 'of' => 3, 'kind' => 'warning', 'title' => 'A storm warning is out for Seattle until midnight.',
                    'pin' => ['lat' => 47.61, 'lon' => -122.33, 'name' => 'Seattle']],
                ['type' => 'hour-item', 'n' => 1, 'of' => 2, 'kind' => 'quake', 'title' => 'A magnitude 6.4 earthquake near the coast of Chile.', 'pin' => [-33.0, -71.6, 'Valparaíso']],
                ['type' => 'hour-item', 'n' => 2, 'of' => 2, 'kind' => 'story', 'title' => 'A photo that will not load falls back to the sentence alone.',
                    'image' => ['url' => 'https://invalid.example/none.jpg', 'credit' => 'nobody', 'kind' => 'og']],
            ],
        ];
        $line = fn (string $text, array $visuals, string $who = 'robin', string $name = 'Robin Earley', string $role = 'On the Hour') => ['speaker' => $who, 'name' => $name,
            'role' => $role, 'text' => $text, 'audio' => null, 'url' => null, 'seconds' => max(3, round(str_word_count($text) / 2.6, 1)), 'visuals' => $visuals, 'mood' => 'level'];
        $items = $visuals['hour-item'];
        $hourly = ['id' => 999001, 'show' => 'hourly', 'parent_id' => null, 'edition' => '10h', 'date' => now()->toDateString(), 'seconds' => 40, 'model' => null,
            'produced' => now()->toIso8601String(), 'segments' => [['key' => 'hour', 'title' => 'On the Hour', 'visual' => $visuals['hour'][0], 'lines' => [
                $line("Ten o'clock. Three things changed.", [$visuals['hour'][0]]),
                $line('One: Iran denies the Kuwait strike.', [$items[0]]),
                $line('Two: Bitcoin is down two percent in the hour, to fifty-nine thousand.', [$items[1]]),
                $line('Three: a storm warning is out for Seattle until midnight.', [$items[2]]),
                $line("That's the hour.", [$visuals['hour'][0]]),
            ]]]];
        $w = fn (string $t, array $v) => $line($t, $v, 'wanda', 'Wanda Lust', 'The Long Way Round');
        $longWay = ['id' => 999002, 'show' => 'long-way', 'parent_id' => null, 'edition' => 'evening', 'date' => now()->toDateString(), 'seconds' => 60, 'model' => null,
            'produced' => now()->toIso8601String(), 'segments' => [
                ['key' => 'open', 'title' => 'The Long Way Round', 'visual' => $visuals['leg'][0], 'lines' => [$w('This is the long way round. Forty-one places, five legs. First, the mountains.', [$visuals['leg'][0]])]],
                ['key' => 'leg-mountains', 'title' => 'The Mountains', 'visual' => $route(0), 'lines' => [
                    $w('Chamonix: eleven centimetres overnight, minus four.', [$route(0)]), $w('Zermatt: clear and minus nine.', [$route(1)]),
                    $w('Crystal Mountain: fifteen centimetres of new snow.', [$route(4)]), $w('Onward.', [$visuals['leg'][1]])]],
                ['key' => 'leg-europe-africa', 'title' => 'Europe and Africa', 'visual' => $visuals['leg'][1], 'lines' => [
                    $w('Lisbon: sixteen and rain by evening.', [$visuals['route'][2]]), $w('Elsewhere in Europe, nothing unusual: Oslo two, Berlin five, Paris seven.', [$visuals['route'][2]])]],
                ['key' => 'close', 'title' => 'The headline of the trip', 'visual' => $visuals['leg'][0], 'lines' => [
                    $w('Forty-one places, twelve with something to say. The headline of the trip: Crystal Mountain, fifteen centimetres of new snow. That was the long way round.', [$route(4)])]],
            ]];

        return ['visuals' => $visuals, 'editions' => ['hourly' => $hourly, 'long-way' => $longWay, 'parody' => \App\Support\ParodyEdition::edition()]];
    }

    // --- shared with the pages that link here (Location, Story) -----------------------------------------------

    /** The most recent places report (The Rounds or The Long Way Round) with a segment for this place: [id, show, segment key, date] or null. */
    public static function latestFrom(int $locationId): ?array
    {
        $key = "place-{$locationId}";
        $found = Broadcast::whereIn('show', ['places', 'long-way'])->where('status', 'ready')
            ->where(fn ($q) => $q->where('segments', 'like', '%"key":"'.$key.'"%')->orWhere('segments', 'like', '%"location_id":'.$locationId.'%'))
            ->latest('id')->limit(5)->get();
        foreach ($found as $b) {
            $seg = collect($b->segments ?? [])->first(fn ($s) => ($s['key'] ?? null) === $key || (int) ($s['location_id'] ?? 0) === $locationId);
            if ($seg) {
                return ['id' => $b->id, 'show' => $b->show, 'title' => self::registry()[$b->show]['title'] ?? $b->show, 'edition' => $b->edition,
                    'date' => $b->date->toDateString(), 'produced' => $b->updated_at->toIso8601String(), 'segment' => $seg['key'] ?? null,
                    'text' => collect($seg['lines'] ?? [])->pluck('text')->implode(' ')];
            }
        }

        return null;
    }

    /** The editions that told a story: its `aired` log (followed stories) and any ready show with a line about it. */
    public static function airings(\App\Models\Story $story): array
    {
        $out = collect($story->aired ?? [])->map(fn ($a) => ['id' => $a['broadcast'] ?? null, 'edition' => $a['edition'] ?? null, 'at' => $a['at'] ?? null, 'text' => $a['text'] ?? null]);
        $told = Broadcast::where('status', 'ready')->where('segments', 'like', '%"story_id":'.$story->id.'%')->latest('id')->limit(30)->get();
        foreach ($told as $b) {
            $line = collect($b->segments ?? [])->flatMap(fn ($s) => $s['lines'] ?? [])->first(fn ($l) => (int) ($l['story_id'] ?? 0) === $story->id);
            if ($line && ! $out->contains('id', $b->id)) {   // the LIKE also matches 123 for 12: only an exact story_id counts
                $out->push(['id' => $b->id, 'edition' => $b->edition, 'at' => $b->created_at->toIso8601String(), 'text' => $line['text'] ?? null]);
            }
        }
        $shows = Broadcast::whereIn('id', $out->pluck('id')->filter())->pluck('show', 'id');

        return $out->filter(fn ($a) => $a['id'] && isset($shows[$a['id']]))->map(fn ($a) => $a + ['show' => self::registry()[$shows[$a['id']]]['short'] ?? $shows[$a['id']]])
            ->sortByDesc('at')->values()->all();
    }

    // --- helpers ---------------------------------------------------------------------------------------------

    private static function tz(): string
    {
        return \App\Support\Home::tz();
    }

    /** Everyone, for the player's closing credits (as DashboardController::kioskBroadcast gives them). */
    private static function crew(): array
    {
        return collect(\App\Support\Cast::people())->map(fn ($p) => ['id' => $p['id'], 'key' => $p['key'], 'name' => $p['name'],
            'role' => $p['role'], 'slot' => $p['slot'], 'avatars' => $p['avatars'] ?? []])->values()->all();
    }

    /** A row of the list: what the edition was, who presented it, what it said first, and what hangs off it. */
    public static function rows(\Illuminate\Support\Collection $list): array
    {
        $ids = $list->pluck('id');
        $children = Broadcast::whereIn('parent_id', $ids)->get(['id', 'show', 'parent_id', 'status', 'edition', 'seconds'])->groupBy('parent_id');
        $parents = Broadcast::whereIn('id', $list->pluck('parent_id')->filter())->get(['id', 'show', 'edition', 'date'])->keyBy('id');
        $reg = self::registry();

        return $list->map(function (Broadcast $b) use ($children, $parents, $reg) {
            $segs = collect($b->segments ?? []);
            $lines = $segs->flatMap(fn ($s) => $s['lines'] ?? []);
            $visuals = $lines->flatMap(fn ($l) => collect($l['visuals'] ?? [])->map(fn ($v) => $v + ['_story' => $l['story_id'] ?? null]));
            // the headlines: news, the anchor's headline cards in the open; On the Hour, its items; otherwise the first line
            $heads = $visuals->filter(fn ($v) => in_array($v['type'] ?? '', ['headline', 'hour-item'], true) && ! empty($v['title']))
                ->map(fn ($v) => ['title' => $v['title'], 'story_id' => $v['_story']])->unique('title')->values();
            if ($heads->isEmpty() && ($first = $lines->first())) {
                $heads = collect([['title' => \Illuminate\Support\Str::limit($first['text'] ?? '', 160), 'story_id' => null]]);
            }
            $who = ($b->show === 'news' ? $lines->firstWhere('speaker', 'anchor') : null) ?? $lines->first();
            $voices = $lines->pluck('name')->filter()->unique()->values();
            $parent = $b->parent_id ? $parents->get($b->parent_id) : null;

            return [
                'id' => $b->id, 'show' => $b->show, 'title' => $reg[$b->show]['title'] ?? $b->show, 'edition' => $b->edition, 'date' => $b->date?->toDateString(),
                'produced' => $b->updated_at?->toIso8601String(), 'created' => $b->created_at?->toIso8601String(), 'seconds' => (int) round($b->seconds), 'status' => $b->status, 'model' => $b->model,
                'handwritten' => str_contains(strtolower((string) $b->model), 'standing in'),
                'headlines' => $heads->take(6)->all(),
                'presenter' => $who ? ['name' => $who['name'] ?? '', 'role' => $who['role'] ?? ''] : null,
                'voices' => $voices->count(),
                'places' => $segs->filter(fn ($s) => ! empty($s['place']))->count(),
                'children' => ($children[$b->id] ?? collect())->map(fn ($c) => ['id' => $c->id, 'show' => $c->show, 'title' => $reg[$c->show]['title'] ?? $c->show,
                    'status' => $c->status, 'seconds' => (int) round($c->seconds)])->values()->all(),
                'parent' => $parent ? ['id' => $parent->id, 'show' => $parent->show, 'title' => $reg[$parent->show]['title'] ?? $parent->show, 'edition' => $parent->edition,
                    'date' => $parent->date?->toDateString()] : null,
            ];
        })->values()->all();
    }

    /**
     * The Grand Tour: a day's Long Way Round with the Rounds it follows (its parent when that is a places report;
     * otherwise that day's last Rounds). Newest first. [pairs, more]
     */
    private static function tours(array $parts, int $page, int $per): array
    {
        [$first, $second] = $parts + [null, null];
        $list = Broadcast::where('show', $second)->where('status', 'ready')->latest('id')->skip(($page - 1) * $per)->take($per + 1)->get();
        $pairs = [];
        foreach ($list->take($per) as $b) {
            $lead = $b->parent_id ? Broadcast::where('show', $first)->where('status', 'ready')->find($b->parent_id) : null;
            $lead ??= Broadcast::where('show', $first)->where('status', 'ready')->whereDate('date', $b->date)->where('id', '<', $b->id)->latest('id')->first();
            if (! $lead) {
                continue;
            }
            [$r1] = self::rows(collect([$lead]));
            [$r2] = self::rows(collect([$b]));
            $pairs[] = ['date' => $b->date->toDateString(), 'seconds' => $r1['seconds'] + $r2['seconds'] + 2, 'first' => $r1, 'second' => $r2,
                'watch' => "/shows/{$lead->id}/watch?then={$b->id}"];
        }

        return [$pairs, $list->count() > $per];
    }
}
