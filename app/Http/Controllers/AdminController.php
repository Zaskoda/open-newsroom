<?php

namespace App\Http\Controllers;

use App\Jobs\DailyNotes;
use App\Jobs\SituationReport;
use App\Models\DailyDigest;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Source;
use App\Models\Summary;
use App\Support\Activity;
use App\Support\Topics;
use App\Services\Analyst;
use Cron\CronExpression;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Admin panel (http://the analyst.local/admin). No login: this box is on the home network only.
 * Switch the system on/off, trigger work by hand, and see what the background is doing.
 */
class AdminController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin', [
            'systemOn' => fn () => Setting::systemOn(),
            'changedAt' => fn () => Setting::find('system_on')?->updated_at?->toIso8601String(),
            'queue' => fn () => $this->queue(),
            'activity' => fn () => Activity::snapshot(),
            'upcoming' => fn () => $this->upcoming(),
            'now' => fn () => now()->toIso8601String(),
            'model' => fn () => $this->loadedModel(),
            // Archon's hourly spoken update (optional: only when Archon is set up): what goes in it
            'bulletin' => fn () => config('engine.archon.url') ? ['items' => \App\Console\Commands\ArchonBulletin::ITEMS,
                'on' => Setting::get('archon_bulletin', ['weather', 'bitcoin']), 'url' => config('engine.archon.url')] : null,
            'analyst' => fn () => app(Analyst::class)->status(),
            'narration' => fn () => ['settings' => \App\Services\Narrator::settings(), 'lines' => \App\Models\Narration::forKiosk(),
                'slides' => \App\Services\Narrator::slides(), 'voices' => \App\Services\Narrator::availableVoices()],
            'sources' => fn () => Source::get()->groupBy(fn ($s) => $s->health())->map->count(),
            'lastPoll' => fn () => Source::max('last_polled_at'),
            'lastCheck' => fn () => Summary::latestOf('situation')?->created_at->toIso8601String(),
            'digests' => fn () => $this->digests(),
            'topics' => fn () => Topics::all(),
            'topicsReport' => fn () => session('topics_report'),
            'gears' => fn () => \App\Support\Gears::state() + ['names' => \App\Support\Gears::NAMES, 'up' => \App\Support\Gears::UP, 'down' => \App\Support\Gears::DOWN],
        ]);
    }

    /** Gears: pin a gear (or 0 = automatic), choose the careful and fast models, and tasks that always stay careful. */
    public function gears(Request $request): RedirectResponse
    {
        $v = $request->validate(['pinned' => 'nullable|integer|min:0|max:4', 'careful' => 'nullable|string|max:40', 'fast' => 'nullable|string|max:40',
            'always_careful' => 'nullable|array', 'always_careful.*' => 'string|max:60']);
        $s = \App\Support\Gears::state();
        $s['pinned'] = ($v['pinned'] ?? 0) ?: null;
        foreach (['careful', 'fast', 'always_careful'] as $k) {
            if (array_key_exists($k, $v) && $v[$k] !== null) {
                $s[$k] = $v[$k];
            }
        }
        Setting::put('gears', $s);

        return back();
    }

    public function system(Request $request): RedirectResponse
    {
        Setting::put('system_on', $request->boolean('on'));

        return back();
    }

    /** Save the topics of interest (comma- or line-separated). */
    public function topics(Request $request): RedirectResponse
    {
        $r = Topics::save((string) $request->input('topics', ''));

        return back()->with('topics_report', ['merged' => $r['merged'], 'skipped' => $r['skipped']]);
    }

    /** Write (or rewrite) today's reference notes + public summary from the current state. */
    public function broadcast(): RedirectResponse
    {
        \App\Jobs\ProduceBroadcast::dispatch();

        return back();
    }

    public function daily(): RedirectResponse
    {
        DailyNotes::dispatch();

        return back();
    }

    public function check(): RedirectResponse
    {
        SituationReport::dispatch();

        return back();
    }

    /** Poll every source now, as a detached background process (takes about a minute). */
    public function poll(): RedirectResponse
    {
        exec(sprintf('cd %s && nohup php artisan feeds:poll --force > storage/logs/manual-poll.log 2>&1 &', escapeshellarg(base_path())));

        return back();
    }

    /**
     * What's coming up: scheduled jobs (from config/engine.php 'schedule') and the next
     * feed polls, each with its previous and next run so the page can draw a countdown bar.
     */
    private function upcoming(): array
    {
        $now = now();
        $jobs = collect(config('engine.schedule'))->except(['feeds', 'prune_failed'])->reject(fn ($s) => ! empty($s['off']))->map(function ($s, $key) use ($now) {
            $cron = new CronExpression($s['cron']);
            $tz = \App\Support\Home::zone($s['timezone'] ?? null);

            return ['key' => $key, 'label' => $s['label'], 'type' => 'job', 'paused_when_off' => empty($s['always']),
                'next' => $cron->getNextRunDate($now->toDateTime(), 0, false, $tz)->format(DATE_ATOM),
                'prev' => $cron->getPreviousRunDate($now->toDateTime(), 0, true, $tz)->format(DATE_ATOM)];
        });

        // feeds: next slot of each source (see Source::isDue)
        $nowMin = intdiv($now->timestamp, 60);
        $feeds = Source::where('enabled', true)->get()->map(function ($src) use ($nowMin) {
            $p = max(1, $src->poll_minutes);
            $slot = intdiv($nowMin - $src->phase_minutes, $p) * $p + $src->phase_minutes;
            $next = ($src->last_polled_at && intdiv($src->last_polled_at->timestamp, 60) >= $slot) ? $slot + $p : $slot;

            return ['key' => $src->key, 'label' => $src->name, 'type' => 'feed', 'paused_when_off' => true,
                'next' => date(DATE_ATOM, max($next * 60, ($nowMin + 1) * 60)), 'prev' => date(DATE_ATOM, ($next - $p) * 60)];
        })->filter(fn ($f) => $f['key'] !== 'iss')->sortBy('next')->take(8);

        return $jobs->sortBy('next')->values()->concat($feeds->values())->all();
    }

    /** Jobs waiting or running on the queue (database driver). */
    private function queue(): array
    {
        return DB::table('jobs')->orderBy('id')->limit(20)->get()->map(fn ($j) => [
            'id' => $j->id, 'queue' => $j->queue,
            'name' => class_basename(json_decode($j->payload, true)['displayName'] ?? '?'),
            'running' => $j->reserved_at !== null,
            'since' => date(DATE_ATOM, $j->reserved_at ?? $j->created_at),
        ])->all();
    }

    /** Local models loaded on the analyst's machine, or null if the analyst is unreachable. */
    private function loadedModel(): ?string
    {
        $status = app(Analyst::class)->status();
        if (! $status) {
            return null;
        }

        return collect($status['providers']['local']['models'] ?? [])->filter(fn ($m) => str_contains($m['label'], 'loaded'))
            ->pluck('id')->implode(', ') ?: 'none';
    }

    /** The last 7 days: public summary (engine) + the analyst's private notes (its memory; shown for transparency). */
    private function digests(): array
    {
        try {
            $notes = collect(app(Analyst::class)->memories('daily_notes', ['limit' => 7]))->keyBy('key');
        } catch (Throwable) {
            $notes = collect();
        }
        $public = DailyDigest::where('kind', 'public')->orderByDesc('date')->limit(7)->get()->keyBy(fn ($d) => $d->date->toDateString());

        return $notes->keys()->merge($public->keys())->unique()->sortDesc()->take(7)->map(fn ($date) => [
            'date' => $date,
            'notes' => ($n = $notes[$date] ?? null) ? ['content' => $n['content'], 'meta' => $n['meta'], 'updated' => $n['updated_at']] : null,
            'public' => ($p = $public[$date] ?? null) ? ['content' => $p->content, 'meta' => $p->meta, 'updated' => $p->updated_at->toIso8601String()] : null,
        ])->values()->all();
    }

    /** Kiosk narration on/off, quiet hours, volume. */
    public function narration(Request $request): RedirectResponse
    {
        Setting::put('narration', $request->validate([
            'enabled' => 'required|boolean', 'volume' => 'required|numeric|min:0|max:1',
            'quiet_from' => 'required|date_format:H:i', 'quiet_to' => 'required|date_format:H:i',
            'voices' => 'required|array|min:1|max:40', 'voices.*' => ['string', 'regex:/^[A-Za-z0-9_\-]+$/'],
        ]) + ['unmute_at' => \App\Services\Narrator::settings()['unmute_at'] ?? 0]);

        return back();
    }

    /** A short sample in one voice, for the ▶ buttons in the voice picker. */
    public function voicePreview(Request $request)
    {
        $v = $request->validate(['voice' => ['required', 'regex:/^[A-Za-z0-9_\-]+$/'], 'text' => 'nullable|string|max:300',
            'speaker' => 'nullable|integer|min:0', 'speed' => 'nullable|numeric|min:0.5|max:2']);
        [$mp3] = app(\App\Services\Narrator::class)->speak($v['text'] ?? 'Good evening from '.\App\Support\Home::name().'. This is how the kiosk will sound in this voice.',
            $v['voice'], isset($v['speaker']) ? (int) $v['speaker'] : null, (float) ($v['speed'] ?? 0.95));

        return response($mp3, 200, ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'public, max-age=86400']);
    }

    /** The Broadcast cast: who reads what, in which voice. */
    public function cast(): Response
    {
        return Inertia::render('Cast', ['roles' => fn () => array_values(\App\Support\Cast::roles()),
            // followed stories (on air in the last five days) and who follows each: the Field table
            'stories' => fn () => \App\Models\Story::whereNotNull('last_aired_at')->where('last_aired_at', '>=', now()->subDays(5))
                ->orderByDesc('last_aired_at')->get()->reject(fn ($s) => \App\Support\Kinds::leftOut($s->kind))->map(fn ($s) => [
                    'id' => $s->id, 'title' => $s->title, 'kind' => $s->kind, 'reporter' => $s->reporter,
                    'state' => $s->quiet_editions >= \App\Support\Following::QUIET_AFTER ? 'quiet' : (\App\Support\Following::hasUpdate($s) ? 'news waiting' : ($s->quiet_editions ? 'no news' : 'on air')),
                    'quiet' => $s->quiet_editions, 'updates' => count($s->aired ?? []),
                    'day' => $s->followed_since ? (int) $s->followed_since->copy()->startOfDay()->diffInDays(now()->startOfDay()) + 1 : 1,
                    'last' => $s->last_aired_at->diffForHumans(), 'lastEdition' => collect($s->aired ?? [])->last()['edition'] ?? null,
                ])->values()->all(),
            // the data analysts: what each watches, what they found in the last day (most unusual first), when last on air
            'analysts' => fn () => collect(\App\Support\Analysts::STREAMS)->map(fn ($a, $id) => ['id' => $id, 'label' => $a['label'], 'streams' => $a['streams'],
                'findings' => \App\Models\Finding::where('analyst', $id)->where('found_at', '>=', now()->subDay())->orderByDesc('score')->limit(3)->get()
                    ->map(fn ($f) => ['title' => $f->title, 'unusual' => $f->unusual, 'score' => $f->score, 'aired' => $f->aired_at?->diffForHumans()])->all(),
                'last_aired' => \App\Models\Finding::where('analyst', $id)->whereNotNull('aired_at')->max('aired_at')])->values()->map(fn ($a) => [...$a,
                    'last_aired' => $a['last_aired'] ? \Illuminate\Support\Carbon::parse($a['last_aired'])->diffForHumans() : null])->all(),
            'voices' => fn () => \App\Services\Narrator::availableVoices()]);
    }

    /** A field reporter takes a followed story (or, with no story, the story is released to be re-chosen next edition). */
    public function follow(Request $request, \App\Models\Story $story): RedirectResponse
    {
        $id = $request->input('reporter');
        abort_unless($id === null || (\App\Support\Cast::defs()[$id]['role'] ?? null) === 'field', 422);
        $story->forceFill(['reporter' => $id])->saveQuietly();

        return back();
    }

    /** What Archon's hourly update says (in its own order). */
    public function bulletin(Request $request): RedirectResponse
    {
        $on = array_values(array_intersect(array_keys(\App\Console\Commands\ArchonBulletin::ITEMS), (array) $request->input('on', [])));
        Setting::put('archon_bulletin', $on);

        return back();
    }

    public function saveCast(Request $request, string $key): RedirectResponse
    {
        abort_unless(isset(\App\Support\Cast::defs()[$key]), 404);
        $v = $request->validate(['name' => 'required|string|max:60',
            'voice' => ['required', 'regex:/^[A-Za-z0-9_\-]+$/'], 'speaker' => 'nullable|integer|min:0', 'speed' => 'required|numeric|min:0.7|max:1.3']);
        // one voice per person: taking someone's voice is a swap (swapVoice), never a silent duplicate
        if ($h = \App\Support\Cast::holderOf($v['voice'], $v['speaker'] ?? null, $key)) {
            return back()->withErrors(['voice' => "{$h['name']} already has this voice."]);
        }
        \App\Support\Cast::save($key, $v);

        return back();
    }

    /** Take a voice; whoever had it gets this person's voice in exchange (the page asks first). */
    public function swapVoice(Request $request, string $key): RedirectResponse
    {
        abort_unless(isset(\App\Support\Cast::defs()[$key]), 404);
        $v = $request->validate(['voice' => ['required', 'regex:/^[A-Za-z0-9_\-]+$/'], 'speaker' => 'nullable|integer|min:0']);
        \App\Support\Cast::takeVoice($key, $v['voice'], $v['speaker'] ?? null);

        return back();
    }

    /** A cast member's faces: a list of looks (validated in the builder with the kit's problemsWith). */
    public function saveAvatars(Request $request, string $key): RedirectResponse
    {
        abort_unless(isset(\App\Support\Cast::defs()[$key]), 404);
        $v = $request->validate(['avatars' => 'present|array|max:6', 'avatars.*.animal' => 'required|string|max:30', 'avatars.*.variant' => 'nullable|string|max:30',
            'avatars.*.outfit' => 'required|string|max:30', 'avatars.*.outfitColor' => 'nullable|string|max:20', 'avatars.*.accent' => 'nullable|string|max:20',
            'avatars.*.hat' => 'nullable|string|max:30', 'avatars.*.hatColor' => 'nullable|string|max:20', 'avatars.*.extras' => 'present|array|max:4', 'avatars.*.extras.*' => 'string|max:30']);
        $keep = ['animal', 'variant', 'outfit', 'outfitColor', 'accent', 'hat', 'hatColor', 'extras'];
        \App\Support\Cast::save($key, ['avatars' => array_map(fn ($a) => array_intersect_key($a + array_fill_keys($keep, null), array_flip($keep)), $v['avatars'])]);

        return back();
    }

    /** Unmute every kiosk: any mute made on a kiosk before now is overridden. */
    public function unmuteKiosks(): RedirectResponse
    {
        \App\Models\Setting::put('narration', array_merge(\App\Services\Narrator::settings(), ['unmute_at' => (int) (microtime(true) * 1000)]));
        \Illuminate\Support\Facades\Artisan::call('views:publish');

        return back();
    }

    /** Rewrite and re-voice every slide's line now. */
    public function narrateNow(): RedirectResponse
    {
        \App\Jobs\NarrateSlides::dispatch(true);

        return back();
    }

    /** Which provider/model the analyst uses for each task. */
    public function routing(Request $request): RedirectResponse
    {
        app(Analyst::class)->setRouting($request->validate(['routing' => 'required|array'])['routing']);

        return back();
    }
}
