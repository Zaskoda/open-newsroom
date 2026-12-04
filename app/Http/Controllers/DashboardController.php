<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Services\DashboardData;
use App\Views\Published;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pages (the VIEWS layer). Their data comes from the published SQLite that the engine writes
 * every minute (App\Views\Publisher) — a page computes nothing itself, except as a fallback
 * when the published file is stale. What each page shows is defined in App\Views\Pages.
 * Props stay lazy closures, so a widget polling with `only: ['space']` reads just that prop.
 */
class DashboardController extends Controller
{
    public function __construct(private DashboardData $data) {}

    /** Today: the front page. */
    public function today(): Response { return Inertia::render('Today', Published::props('today')); }

    /** The old all-in-one dashboard (Today → Dashboard tab). */

    /** Search across places, headlines and claims (live). */
    public function search(\Illuminate\Http\Request $request): Response
    {
        return Inertia::render('Search', ['results' => $this->data->search((string) $request->query('q', ''))]);
    }


    public function hazards(): Response { return Inertia::render('Hazards', Published::props('hazards')); }

    public function space(): Response { return Inertia::render('Space', Published::props('space')); }

    public function locations(): Response { return Inertia::render('Locations', Published::props('locations')); }

    public function markets(): Response { return Inertia::render('Markets', Published::props('markets')); }

    /** Public daily summaries (one per day, newest first). */
    public function daily(): Response { return Inertia::render('Daily', Published::props('daily')); }

    /** Pulse: what people bet on, search for and talk about (attention, not news). */
    public function pulse(): Response { return Inertia::render('Pulse', Published::props('pulse')); }

    /** Your interests (niche feeds by subject). */
    public function interests(): Response { return Inertia::render('Interests', Published::props('interests')); }

    /** Early-warning watches: what is open, why it matters, what ended. */
    public function watches(): Response { return Inertia::render('Watches', Published::props('watches')); }

    public function sea(): Response { return Inertia::render('Sea', Published::props('sea')); }

    public function supply(): Response { return Inertia::render('Supply', Published::props('supply')); }

    public function travel(): Response { return Inertia::render('Travel', Published::props('travel')); }

    public function planet(): Response { return Inertia::render('Planet', Published::props('planet')); }

    public function mesh(): Response { return Inertia::render('Mesh', Published::props('mesh')); }

    public function air(): Response { return Inertia::render('Air', Published::props('air')); }

    /** The zoomable map with layers. */
    public function map(): Response { return Inertia::render('Map', Published::props('map')); }

    public function cyber(): Response { return Inertia::render('Cyber', Published::props('cyber')); }

    /** Claims the analyst is tracking: when each first appeared, and every time it came back. */
    /** The news programme. ?id= plays a past edition (the last 15 are kept) instead of the newest. */
    public function kioskBroadcast(\Illuminate\Http\Request $request): Response
    {
        $tz = \App\Support\Home::tz();
        [$name, $at] = \App\Models\Broadcast::next($tz);
        $pinned = $request->integer('id') ?: null;

        return Inertia::render('KioskBroadcast', [
            'broadcast' => fn () => \App\Models\Broadcast::where('show', 'news')->where('status', 'ready')->when($pinned, fn ($q) => $q->whereKey($pinned))->latest('id')->first()?->present(),
            'pinned' => $pinned,
            // the places programmes for the latest editions (and a pinned one): played after their edition when Places is on
            'places' => fn () => \App\Models\Broadcast::where('show', 'places')->where('status', 'ready')
                ->where(fn ($q) => $q->whereIn('parent_id', \App\Models\Broadcast::where('show', 'news')->latest('id')->limit(3)->pluck('id'))->when($pinned, fn ($q) => $q->orWhere('parent_id', $pinned)))
                ->latest('id')->get()->unique('parent_id')->map->present()->values()->all(),
            'editions' => fn () => \App\Models\Broadcast::where('show', 'news')->where('status', 'ready')->latest('id')->limit(15)->get(['id', 'edition', 'date', 'seconds'])
                ->map(fn ($b) => ['id' => $b->id, 'edition' => $b->edition, 'date' => $b->date->toDateString(), 'seconds' => round($b->seconds)])->all(),
            'next' => ['name' => $name, 'at' => $at->toIso8601String()], 'tz' => $tz,
            // the screen is unattended (and the recorder opens it): no pause unless asked for with ?pause=1, never recording
            'pausable' => $request->query('pause') === '1' && $request->query('record') !== '1',
            'narrationSettings' => fn () => \App\Services\Narrator::settings(),
            // the set's season follows wherever Here is (its latitude: hemisphere, tropics)
            'hereLat' => fn () => \App\Models\Location::where('is_home', true)->value('latitude'),
            // everyone, for the closing credits (with the analyst who wrote it)
            'crew' => fn () => collect(\App\Support\Cast::people())->map(fn ($p) => ['id' => $p['id'], 'key' => $p['key'], 'name' => $p['name'],
                'role' => $p['role'], 'slot' => $p['slot'], 'avatars' => $p['avatars'] ?? []])->values()->all(),
        ]);
    }

    public function briefing(\Illuminate\Http\Request $request): Response
    {
        $tz = \App\Support\Home::tz();
        [$name, $at] = \App\Models\Broadcast::next($tz);
        $q = \App\Models\Broadcast::where('show', 'news');
        $ed = $request->integer('id') ? $q->find($request->integer('id')) : $q->where('status', 'ready')->latest('id')->first();

        return Inertia::render('Briefing', ['edition' => $ed?->status === 'ready' ? $ed->present() : null,
            'editions' => \App\Models\Broadcast::where('show', 'news')->latest('id')->limit(15)->get(['id', 'edition', 'date', 'seconds', 'status'])
                ->map(fn ($b) => ['id' => $b->id, 'edition' => $b->edition, 'date' => $b->date->toDateString(), 'seconds' => $b->seconds, 'status' => $b->status])->all(),
            'next' => ['name' => $name, 'at' => $at->toIso8601String()]]);
    }

    /** Monitor: watch the analyst read and write, live. */
    public function monitor(): Response
    {
        return Inertia::render('Monitor', [
            'live' => fn () => app(\App\Services\Analyst::class)->live(),
            'queue' => fn () => \Illuminate\Support\Facades\DB::table('jobs')->orderBy('id')->get(['queue', 'payload', 'created_at', 'reserved_at'])
                ->map(fn ($j) => ['queue' => $j->queue, 'job' => class_basename(json_decode($j->payload, true)['displayName'] ?? '?'),
                    'waiting' => now()->timestamp - $j->created_at, 'running' => $j->reserved_at !== null])->all(),
        ]);
    }

    public function stories(): Response { return Inertia::render('Stories', Published::props('stories')); }

    public function story(\App\Models\Story $story): Response
    {
        while ($story->merged_into) {
            $story = \App\Models\Story::findOrFail($story->merged_into);
        }

        return Inertia::render('Story', ['story' => \App\Services\Stories::present($story, true),
            // the admin may edit the scope here (Middleware\AdminOnly: everyone on the home network unless ADMIN_ALLOW narrows it)
            'canEdit' => \App\Http\Middleware\AdminOnly::allows(request()),
            'flash' => fn () => session('review'),
            'places' => \App\Models\Location::get(['id', 'name', 'latitude', 'longitude'])
                ->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'lat' => (float) $l->latitude, 'lon' => (float) $l->longitude])->all(),
            'claims' => fn () => \App\Services\Stories::claims($story),
            'related' => fn () => \App\Services\Stories::related($story)->map(fn ($s) => \App\Services\Stories::present($s))->all(),
            // the editions that told it (Shows)
            'editions' => fn () => ShowsController::airings($story)]);
    }

    public function claims(): Response { return Inertia::render('Claims', Published::props('claims')); }

    public function reports(): Response { return Inertia::render('Reports', Published::props('reports')); }

    /** Second kiosk: the live situation log, one pithy iconified line per thing we learned. */
    public function kioskLog(): Response { return Inertia::render('KioskLog', Published::props('kiosk_log')); }

    public function kiosk(): Response { return Inertia::render('Kiosk', Published::props('kiosk')); }

    /** One place: everything the database knows about it (computed live: it has a parameter). */
    public function location(Location $location): Response
    {
        $p = fn () => $this->data->place($location->id);

        return Inertia::render('Location', [
            'data' => $p,
            // the switcher at the top: Here and Regulars
            'places' => fn () => Location::watched()->get(['id', 'name', 'timezone', 'is_home', 'layer'])->toArray(),
            'here' => fn () => Location::where('is_home', true)->first(['id', 'name', 'timezone'])?->toArray(),
            // "Latest report from here": the newest Rounds or Long Way Round with a segment for this place (Shows)
            'report' => fn () => ShowsController::latestFrom($location->id),
        ]);
    }

    /** "I'm here": a phone-friendly list of Here + Regulars to switch the focus place. */
    public function here(): Response
    {
        return Inertia::render('Here', ['places' => fn () => collect($this->data->locations())->whereIn('layer', ['here', 'regular'])->values()->all()]);
    }

    /** Make a place Here; the previous Here becomes a Regular. Everything that follows "home" follows it. */
    public function setHere(Location $location): \Illuminate\Http\RedirectResponse
    {
        Location::where('layer', 'here')->where('id', '!=', $location->id)->update(['layer' => 'regular']);
        Location::query()->update(['is_home' => false]);
        $location->update(['is_home' => true, 'layer' => 'here']);
        \Illuminate\Support\Facades\Artisan::call('views:publish');   // the kiosk and pages pick it up right away

        return back();
    }

    /** Engine page (source health): always live. */
    public function status(): Response
    {
        return Inertia::render('Status', ['sources' => fn () => $this->data->sources()]);
    }
}
