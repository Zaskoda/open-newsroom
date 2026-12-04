<?php

namespace App\Jobs;

use App\Models\Broadcast;
use App\Models\Headline;
use App\Models\Location;
use App\Models\Snapshot;
use App\Models\Story;
use App\Services\Analyst;
use App\Services\DashboardData;
use App\Services\Interests;
use App\Services\Narrator;
use App\Services\Stories;
use App\Support\Activity;
use App\Support\Cast;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The Broadcast: a short news programme read by the cast, two editions a day (Broadcast::EDITIONS: morning and evening).
 *
 * Top stories are written ONE story per analyst call, from that story's own "what we know",
 * fact cards and headlines, so facts can't cross between stories. Weather, markets, trends and
 * the sky are filled in from the data directly (exact numbers, no model). Every line is then
 * voiced by its cast member, and the edition is stored with a snapshot of what to show on screen.
 */
class ProduceBroadcast implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 2400;

    public int $uniqueFor = 21600;   // no second copy while one waits (the lock lifts when it runs); 6 h at most

    public int $tries = 1;

    private const STORIES = 6;

    private array $cast;

    private array $spoken = [];

    private array $looks = [];

    /** The overnight edition: calmer (slower voices, softer faces, a calm-tone note on every model call). */
    private bool $night = false;

    /** The analysts' findings told in this edition (marked aired afterwards). */
    private array $findingIds = [];

    /** Followed stories the anchor listed as "no new updates" in this edition (their quiet count goes up). */
    private array $stillIds = [];

    /** Followed stories checked this edition and found to have nothing new. */
    private array $noNews = [];

    /** Each desk's usual mood when the words give no stronger one (there is no neutral face). */
    private const DESK_MOOD = ['anchor' => 'level', 'weather' => 'level', 'business' => 'level', 'trends' => 'skeptical',
        'science' => 'curious', 'tech' => 'curious', 'cyber' => 'level', 'space' => 'curious', 'world' => 'concerned', 'americas' => 'level',
        'politics_world' => 'level', 'politics_us' => 'level',
        'sports' => 'excited', 'analyst' => 'level'];

    /** The desks' usual order when they have no stories (an edition puts the desks with stories first); the desks
     *  themselves, what they take and who presents them, are the table `engine.broadcast.desks` (deskFor()). */
    private const DESKS = ['world', 'politics', 'americas', 'science', 'tech', 'cyber'];

    /** Stories "In other news" tells at most (own and followed: a followed story is always told). */
    private const OTHER_CAP = 3;

    /** What seeds this edition's choice of hand-off wording (handOff()): its date and edition. */
    private string $seed = '';

    /** The edition's key (the direct hand-off's "this morning" / "this evening"). */
    private string $editionKey = 'evening';

    /** The last direct-address wording the anchor used in this edition (never twice in a row). */
    private ?int $lastVariant = null;

    /** Subjects the technology desk may read from (config `topic_groups`): tech news, AI, space and science, not programming or web3. */
    private const TECH_TOPICS = ['tech', 'ai', 'space', 'science'];

    /** Subjects the science and health desk may fill from (scienceSubjects()). */
    private const SCIENCE_TOPICS = ['medicine', 'science', 'space'];

    /** How each science source is introduced aloud (scienceSubjects()); others by their name. */
    private const SCIENCE_SAID = [
        'who_outbreaks' => 'The World Health Organization reports an outbreak: %s.',
        'rss_fda' => 'From the US Food and Drug Administration: %s.',
        'rss_ema' => 'From the European Medicines Agency: %s.',
        'clinical_trials' => 'A phase three trial has posted its results: %s.',
        'rss_medrxiv' => 'A new preprint on medRxiv, not yet peer-reviewed: %s.',
        'rss_nasa' => 'From NASA: %s.', 'rss_jpl' => "From NASA's Jet Propulsion Laboratory: %s.", 'rss_esa' => 'From the European Space Agency: %s.',
    ];

    /** Subject headlines already read out in this edition (the science and technology desks share sources). */
    private array $subjectsUsed = [];

    /** A software release announcement: a version number, "release candidate", "is now available", a changelog. */
    public static function releaseNote(string $title): bool
    {
        return (bool) preg_match('/\bv?\d+\.\d+(\.\d+)?(-?(rc|beta|alpha)\d*)?\b|\b(rc\d+|stable\d{3,}|release candidate|changelog|is (now )?(out|available)|released?\b|patch notes)/i', $title);
    }

    /** Stories at most given the spoken "also reported by N others" in one edition (it is said sparingly). */
    private const BREADTH_SPOKEN = 2;

    /** Analysts whose findings belong to a segment of their own when it is on: analyst => segment key ('desk-' added for desks). */
    private const ANALYST_DESK = ['luna' => 'space', 'penny' => 'cyber', 'parker' => 'cyber'];

    /** Each told story's breadth (Story::breadth), and the few whose breadth is said aloud. */
    private array $breadth = [];

    private array $spokenBreadth = [];

    /** The planet's vitals told in this edition (Support/Vitals: remembered once the edition is ready). */
    private ?array $vitalsAired = null;   // reporters who have introduced themselves

    /**
     * @param  array|null  $written  a script written outside the analyst (e.g. by Claude), keyed like the segments:
     *                               "story-<id>" => [lead, report], "home" => report, "tech" => report, plus "model".
     *                               Given → no analyst calls; anything missing falls back to the analyst.
     */
    public function __construct(public ?string $edition = null, public ?array $written = null)
    {
        $this->onQueue('llm-bulk');   // long work: runs when no quick model job (checks, translation, narration) is waiting
    }

    public function uniqueId(): string
    {
        return 'broadcast';
    }

    /** Waits at most 90 min in line; skipped while the analyst is unreachable. See Middleware\Fresh. */
    public function middleware(): array
    {
        return [new \App\Jobs\Middleware\Fresh(90, false)];
    }

    public function handle(Analyst $llm, DashboardData $data, Narrator $narrator): void
    {
        $tz = \App\Support\Home::tz();
        $now = now($tz);
        // two editions a day (Broadcast::EDITIONS); `midday` and `overnight` only when asked for by name
        $edition = $this->edition ?? ($now->hour < 13 ? 'morning' : 'evening');
        $named = Broadcast::named($edition);   // what a person hears and reads: "nightly" for the key `overnight`
        // the overnight edition is heard late at night: calmer words, slower voices, softer faces
        $this->night = $edition === 'overnight';
        $llm->tone = $this->night ? 'This is the OVERNIGHT edition, heard late at night by people winding down: keep the wording calm, gentle and '
            .'unhurried, plain and warm; no alarm words or hype unless the facts truly demand them. Accuracy is unchanged.' : null;
        $b = Broadcast::create(['edition' => $edition, 'date' => $now->toDateString()]);
        $this->cast = Cast::forEdition($edition, $now);   // who is on today: the shift's reporters, now and then a stand-in
        // each role's face for this edition: one of its saved avatars at random (null: the kit's default for the name)
        $this->looks = array_map(fn ($m) => Cast::pickAvatar($m), $this->cast);
        Activity::start('llm', "Broadcast: {$named} edition", 'writing the script');
        \App\Support\Notify::started("the {$named} edition");
        try {
            $segments = $this->script($llm, $data, $narrator, $edition, $now, $tz);
            // before a word is voiced: every story line against its story's evidence (Services\ScriptCheck; no model call)
            Activity::step('llm', 'checking the script', 0.65);
            $segments = self::checked($segments, $b);
            Activity::step('llm', 'recording the cast', 0.7);
            $disk = Storage::build(['driver' => 'local', 'root' => storage_path("app/broadcast/{$b->id}")]);
            $total = 0;
            $n = 0;
            foreach ($segments as &$seg) {
                foreach ($seg['lines'] as &$line) {
                    $m = $this->cast[$line['speaker']];
                    try {
                        [$mp3, $secs] = $narrator->speak($line['text'], $m['voice'], $m['speaker'] ?? null, (float) $m['speed'] * ($this->night ? 0.94 : 1));
                        $file = sprintf('%02d.mp3', ++$n);
                        $disk->put($file, $mp3);
                        $line += ['audio' => $file, 'seconds' => round($secs, 1)];
                    } catch (Throwable) {
                        // no voice: the kiosk shows the caption for a reading-speed duration instead
                        $line += ['audio' => null, 'seconds' => round(max(3, str_word_count($line['text']) / 2.6), 1)];
                    }
                    $line += ['name' => $m['name'], 'role' => $m['role'], 'avatar' => $this->looks[$line['speaker']] ?? null];
                    $total += $line['seconds'] + 0.6;
                }
                unset($line);
            }
            unset($seg);
            // what was said on air, story by story (the next update is written against it); every told story is now
            // followed, with its own field reporter from here on
            foreach ($segments as $seg) {
                foreach ($seg['lines'] as $l) {
                    // (the anchor's own story lines are those of "In other news": told, so followed from now on too)
                    if (! empty($l['story_id']) && ($st = Story::find($l['story_id']))) {
                        \App\Support\Following::reporterFor($st);
                        // what was said about the story, without the reporter's word to the anchor ("Thanks, Avery.")
                        $said = ! empty($l['ack']) && str_starts_with($l['text'], $l['ack']) ? ltrim(mb_substr($l['text'], mb_strlen($l['ack']))) : $l['text'];
                        \App\Support\Following::recordAired($st, $b->id, $edition, $l['name'] ?? $l['speaker'], $said);
                    }
                }
            }
            if ($this->stillIds) {
                Story::whereIn('id', $this->stillIds)->increment('quiet_editions');
            }
            if ($this->findingIds) {
                \App\Models\Finding::whereIn('id', $this->findingIds)->update(['aired_at' => now(), 'broadcast_id' => $b->id]);
            }
            if ($this->vitalsAired !== null) {
                \App\Support\Vitals::markAired($this->vitalsAired);
            }
            $b->update(['segments' => $segments, 'seconds' => $total, 'status' => 'ready', 'model' => $this->written['model'] ?? $llm->lastModel]);
            // keep the last 15 editions' audio (and the places programmes that followed them)
            foreach (Broadcast::where('show', 'news')->where('id', '<', $b->id)->orderByDesc('id')->skip(19)->take(50)->get() as $old) {   // ~5 days
                foreach (Broadcast::where('parent_id', $old->id)->get() as $child) {
                    Storage::deleteDirectory("broadcast/{$child->id}");
                    $child->delete();
                }
                Storage::deleteDirectory("broadcast/{$old->id}");
                $old->delete();
            }
            // the notices: the ta-da, and a calm word
            $lead = collect($segments)->flatMap(fn ($s) => $s['lines'])->first(fn ($l) => ! empty($l['story_id']))['chyron'] ?? null;
            \App\Support\Notify::send(['level' => 'important', 'icon' => 'tv', 'title' => 'The '.$named.' edition is ready',
                'text' => $lead ? "Leading: {$lead}" : null, 'speak' => "The {$named} edition of ".config('newsroom.name')." is ready.", 'voice' => 'calm',
                'url' => \App\Support\Notify::link("/shows/{$b->id}")]);
            // the places programme: a short report from each Regular, played after this edition (Support/PlaceReports)
            \App\Jobs\ProducePlaceReports::dispatch($b->id);
        } catch (Throwable $e) {
            $b->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000)]);
            \App\Support\Notify::failed("The {$named} edition", $e->getMessage());
            throw $e;
        } finally {
            $llm->tone = null;   // the worker reuses the analyst client: the overnight tone ends with the edition
            Activity::finish('llm', "{$named} edition: ".$b->fresh()->status);
        }
    }

    /**
     * The script checked against the facts (Services\ScriptCheck; mode `engine.broadcast.check`). Here, between
     * writing and voicing, because a repair is then only a change of text: nothing is recorded yet, and what is said on
     * air (`aired`) is taken from the lines afterwards. A check that fails never fails the edition: the script goes out
     * as written, and the log says so.
     */
    public static function checked(array $segments, Broadcast $b): array
    {
        try {
            return app(\App\Services\ScriptCheck::class)->run($segments, $b->id, (string) $b->edition)['segments'];
        } catch (Throwable $e) {
            logger()->warning("broadcast {$b->id}: the script check failed, the script goes out unchecked: ".$e->getMessage());

            return $segments;
        }
    }

    // ---------------------------------------------------------------------------------------------

    /**
     * The running order, like a real news programme:
     *   1. open      the anchor: greeting, date, what's coming up on the calendar, then the headlines in brief
     *   2. regulars  the anchor hands over ("Here's Isla Campbell with the weather"): the Earth's weather (and the planet's
     *                vitals when they changed, or weekly), space weather (the Sun, the sky, launches), then markets
     *                and the market news (economy stories, then followed ones)
     *   3. stories   desk by desk (world, politics, the Americas, science and health, technology, the cyber report): the
     *                anchor introduces the desk over its running order, the reporter tells each story in full, then each
     *                followed story of the desk is handed to its own field reporter (no separate "following" part)
     *   3a. other    "In other news": stories no desk takes, read by the anchor (followed ones by their field reporter)
     *   4. finally   what people are watching
     *   5. close
     * The anchor only tells you where you are in the programme; the reporting is all in the reporters' words.
     * The screen is supplemental: each line carries several visuals (photo, map, place, data) shown in turn
     * while it is spoken, never the same text again.
     */
    private function script(Analyst $llm, DashboardData $data, Narrator $narrator, string $edition, \Carbon\CarbonInterface $now, string $tz): array
    {
        $named = Broadcast::named($edition);   // "nightly" for the key `overnight`
        $anchor = $this->cast['anchor'];
        $this->seed = $now->toDateString().'|'.$edition;
        $this->editionKey = $edition;
        $this->lastVariant = null;
        $greet = ['overnight' => 'Hello, night owls', 'morning' => 'Good morning', 'midday' => 'Good afternoon', 'evening' => 'Good evening'][$edition];
        // candidates: the selection, deeper than the six told (followed stories with nothing new don't count; they're listed at the end)
        $stories = Stories::top(24, 0.5)->reject(fn ($s) => \App\Support\Kinds::leftOut($s->kind) || ! $s->written_at)->values();

        // --- write every story first (the headlines need them): one analyst call per story, its own facts only.
        // A story that has been on air before is FOLLOWED (Support/Following): its field reporter gives an update
        // written against what viewers were already told, or, with nothing new, the anchor lists it near the end.
        $items = [];
        $updates = [];
        $noNews = [];
        $returning = \App\Support\Following::returning($stories->pluck('id'));
        // first the followed stories with news (the heart of the show: up to five), then new stories to make six told,
        // never fewer than three new ones
        $all = $stories->concat($returning)->values();
        foreach ($all->filter(fn ($s) => \App\Support\Following::followed($s))->take(12) as $i => $s) {
            if (count($updates) >= 5) {
                break;
            }
            Activity::step('llm', 'update: '.mb_substr($s->title, 0, 70), 0.25 * count($updates) / 5);
            if (\App\Support\Following::hasUpdate($s) && ($u = $this->writeUpdate($llm, $s))) {
                $updates[] = ['story' => $s, 'headline' => $u[0], 'report' => $u[1], 'reporter' => \App\Support\Following::reporterFor($s)];
            } else {
                $noNews[] = $s->id;
            }
        }
        $this->noNews = $noNews;
        // every story has its place (deskFor: the desks table, config engine.broadcast.desks): a followed story is told
        // at the end of its desk's part, by its field reporter, and always told; a desk at its cap takes no more ordinary
        // stories (the next candidate, of another desk, takes the slot), so an edition is no longer for it
        $load = [];
        foreach ($updates as &$u) {
            [$u['desk'], $u['speaker']] = $this->placeOf($u['story']);
            $load[$u['desk']] = ($load[$u['desk']] ?? 0) + 1;
        }
        unset($u);
        $newCap = max(3, self::STORIES - count($updates));
        foreach ($all->reject(fn ($s) => \App\Support\Following::followed($s)) as $s) {
            if (count($items) >= $newCap) {
                break;
            }
            [$desk, $speaker] = $this->placeOf($s);
            if (($load[$desk] ?? 0) >= $this->capOf($desk)) {
                continue;   // the desk is full: its ordinary stories give way
            }
            Activity::step('llm', 'story: '.mb_substr($s->title, 0, 70), 0.25 + 0.25 * count($items) / $newCap);
            if ($w = $this->writeStory($llm, $s)) {
                $items[] = ['story' => $s, 'headline' => $w[0], 'report' => $w[1], 'desk' => $desk, 'speaker' => $speaker];
                $load[$desk] = ($load[$desk] ?? 0) + 1;
            }
        }
        // the field reporters on air tonight join the cast (by key "field:<id>")
        foreach ($updates as $u) {
            $this->cast['field:'.$u['reporter']['id']] = $u['reporter'];
            $this->looks['field:'.$u['reporter']['id']] = Cast::pickAvatar($u['reporter']);
        }
        $segs = [];

        // --- 1. open: greeting, date, the calendar, the headlines
        $cal = \App\Support\Calendar::comingUp($now);
        $fill = isset($anchor['filling_in_for']) ? ", filling in for {$anchor['filling_in_for']}," : '';
        $open = "{$greet}. I'm {$anchor['name']}{$fill} and this is the ".config('newsroom.name')." {$named} edition for {$now->format('l')}, the "
            .Narrator::ordinal($now->day)." of {$now->format('F')}.".($cal ? ' '.implode(' ', array_column($cal, 'text')) : '');
        // the opening card: the date, and when the edition was prepared (home time), so an edition watched later says
        // when it is from ("Prepared Monday 30 November, 09:00"); the player draws a calendar leaf, a clock and a
        // morning coffee (or the evening's lamp) beside it
        $openVisuals = [['type' => 'opening', 'date' => $now->format('l, F j'), 'edition' => $edition, 'prepared' => $now->toIso8601String(),
            'weekday' => $now->format('l'), 'day' => $now->day, 'month' => $now->format('F'), 'time' => $now->format('H:i'),
            'part' => $now->hour < 12 ? 'morning' : ($now->hour < 18 ? 'afternoon' : 'evening'),
            'prepared_label' => 'Prepared '.$now->format('l j F, H:i'), 'tz' => $tz]];
        if ($cal) {
            $openVisuals[] = ['type' => 'calendar', 'items' => array_map(fn ($c) => ['name' => ucfirst($c['name']), 'date' => $c['date'], 'where' => $c['where'], 'note' => $c['note']], $cal)];
        }
        $today = $now->toDateString();
        $events = array_values(array_unique(array_merge(
            array_column(array_filter(\App\Support\Calendar::year($now->year), fn ($x) => $x['date'] === $today), 'name'),
            collect(\App\Models\Snapshot::get('sky_calendar', 'events')?->data ?? [])->filter(fn ($e) => ($e['date'] ?? substr((string) ($e['at'] ?? ''), 0, 10)) === $today)
                ->pluck('title')->filter()->all())));
        $lines = [$this->line('anchor', $open, "The {$named} edition", $openVisuals, ['mood' => 'warm', 'events' => $events])];
        $order = $stories->concat($returning)->pluck('id')->flip();
        $top = collect([...$items, ...$updates])->sortBy(fn ($x) => $order[$x['story']->id] ?? 99)->take(4)->values()->all();
        if ($top) {
            // one line (and one voice file) per headline: when its audio ends, its picture goes with it; the anchor's face
            // takes each headline's own mood
            foreach ($top as $k => $x) {
                $lines[] = $this->line('anchor', ($k === 0 ? 'The headlines. ' : '').$x['headline'], $x['story']->title,
                    [['type' => 'headline', 'title' => $x['story']->title, 'image' => $x['story']->image, 'countries' => $x['story']->countries ?? []]],
                    ['mood' => \App\Support\Moods::forStory($x['story'])]);
            }
        }
        $segs[] = ['key' => 'open', 'title' => "The {$named} edition", 'lines' => $lines];

        // how widely each told story is reported (Story::breadth): on its lower third ("7 outlets"), and said aloud for the
        // most widely reported few ("Six other outlets are reporting it too")
        $this->breadth = [];
        foreach ([...$items, ...$updates] as $x) {
            $this->breadth[$x['story']->id] = $x['story']->breadth();
        }
        $this->spokenBreadth = collect($this->breadth)->filter(fn ($b) => $b['count'] >= 4 || ($b['count'] >= 2 && $b['echo'] >= 3))
            ->sortByDesc(fn ($b) => $b['count'] * 10 + min(9, $b['echo']))->keys()->take(self::BREADTH_SPOKEN)->all();

        // --- 2. the regulars: the Earth's weather, space weather, then markets (and any economy stories)
        if ($w = $this->weather($data, $tz, $now)) {
            $wx = $this->handOver('weather', 'First, the weather. Here\'s '.$this->cast['weather']['name'].'.', $w);
            foreach ($wx['lines'] as &$l) {   // her raincoat, or her winter coat, only when the forecast says so
                $v = $l['visuals'][0] ?? [];
                if ($l['speaker'] === 'weather' && ($v['type'] ?? '') === 'weather') {
                    $l['tags'] = \App\Support\Moods::tagsForWeather($v['current'] ?? null, $v['days'] ?? []);
                }
            }
            unset($l);
            // hazards below the findings' thresholds that no story covers: tropical systems of any strength, a new
            // eruption, a GDACS orange or red alert (at most two)
            if ($hz = $this->hazardsLine(collect([...$items, ...$updates])->pluck('story'))) {
                $wx['lines'][] = $hz;
            }
            // around the planet: the slow readings (El Niño, coral, CO2, ice) with the Earth and systems note, only when one
            // has changed since they were last on air, or once a week (Support/Vitals)
            if ($p = $this->planet($now)) {
                $wx['lines'][] = $p;
            }
            $segs[] = $wx;
        }
        // space weather: the Sun, the magnetic field and the aurora, the sky calendar, rocket launches (a data analyst)
        if (($sp = $this->space($data, $narrator, $tz, $now)) && isset($this->cast['space'])) {
            $segs[] = $this->handOver('space', ($segs[count($segs) - 1]['key'] === 'weather' ? 'And above the weather, ' : 'Now, ').'space weather, with '.$this->cast['space']['name'].'.', $sp);
        }
        // (the conditions at the spots, surf, wind, diving and snow, are in The Rounds since 2026-11-30: ProducePlaceReports)
        // markets, then the market news: economy stories by the business reporter, then followed ones by their field reporters
        $econ = $this->placed($items, 'markets');
        $econF = $this->placed($updates, 'markets');
        $m = $this->markets($data);
        if ($m || $econ || $econF) {
            $card = $this->card($econ, $econF);
            $run = count($card) > 1 ? self::rundown('Markets', ...self::cardArgs($card, 0)) : null;
            $part = $this->deskTable()['markets']['parts'][0] ?? ['toss' => "In business news, here's {name}.", 'opener' => 'In business news.'];
            $name = $this->cast['business']['name'];
            if ($m) {
                $mk = $this->handOver('business', $name.' has the markets.', $m, $run);
                foreach ($econ as $x) {
                    $mk['lines'][] = $this->storyLine('business', $x, true);
                }
            } else {   // no prices to give: the business reporter tells the market news alone
                $mk = ['key' => 'markets', 'title' => 'Markets', 'lines' => $econ ? [$this->toss(str_replace('{name}', $name, $part['toss']), $run)] : []];
                foreach ($econ as $k => $x) {
                    $mk['lines'][] = $this->storyLine('business', $x, $k > 0);
                }
            }
            $mk['lines'] = [...$mk['lines'], ...$this->followedLines($econF, $card, count($econ), 'Markets', $mk['lines'] ? null : $part['opener'])];
            $segs[] = $mk;
        }

        // --- 3. the stories, desk by desk (the desks table, config engine.broadcast.desks): the desks with stories in
        // the order of each desk's biggest story, then the rest (threads, Closer to home, your subjects and the cyber
        // report's data may still give them something to say); a desk with `after` always follows that desk. In each
        // desk, part by part (Politics: the world's, then Washington's): its own stories by importance, then the followed
        // ones by importance, each handed by the anchor to its field reporter
        $table = $this->deskTable();
        $desks = collect([...$items, ...$updates])->sortByDesc(fn ($x) => (float) $x['story']->importance)->pluck('desk')
            ->reject(fn ($d) => in_array($d, ['markets', 'other'], true))->unique()->values()->all();
        foreach ([...self::DESKS, ...array_keys($table)] as $d) {
            if ($d !== 'markets' && isset($table[$d]) && ! in_array($d, $desks, true)) {
                $desks[] = $d;
            }
        }
        foreach ($desks as $d) {
            if (($after = $table[$d]['after'] ?? null) && in_array($after, $desks, true)) {
                $desks = array_values(array_diff($desks, [$d]));
                array_splice($desks, array_search($after, $desks, true) + 1, 0, [$d]);
            }
        }
        foreach ($desks as $desk) {
            $parts = [];
            foreach ($table[$desk]['parts'] ?? [] as $part) {
                if (isset($this->cast[$part['presenter']])) {
                    $o = $this->placed($items, $desk, $part['presenter']);
                    $f = $this->placed($updates, $desk, $part['presenter']);
                    $parts[] = [$part, $o, $f];
                }
            }
            if (! $parts) {
                continue;
            }
            $card = array_merge(...array_map(fn ($p) => $this->card($p[1], $p[2]), $parts));
            $heading = $table[$desk]['title'] ?? $this->cast[$parts[0][0]['presenter']]['role'];
            $toldHere = count($card);
            $lines = [];
            $at = 0;
            foreach ($parts as $pi => [$part, $told, $fol]) {
                $sp = $part['presenter'];
                $body = [];
                if ($pi === 0) {
                    if ($desk === 'cyber' && ($c = $this->cyberReport($data, $toldHere > 0))) {
                        $body[] = $c;   // the day online, from data: outages, breaches, ransomware, exploited flaws
                    }
                }
                foreach ($told as $k => $x) {
                    $body[] = $this->storyLine($sp, $x, $k > 0 || $body !== []);
                }
                if ($pi === 0) {
                    $body = [...$body, ...$this->deskExtras($llm, $desk, $sp, $body, $segs, $stories, $toldHere, $desks, $items, $updates)];
                }
                if ($body) {
                    $run = count($card) > 1 && $at < count($card) ? self::rundown($heading, ...self::cardArgs($card, $at)) : null;
                    $lines = [...$lines, $this->toss(str_replace('{name}', $this->cast[$sp]['name'], $part['toss']), $run), ...$body];
                }
                $lines = [...$lines, ...$this->followedLines($fol, $card, $at + count($told), $heading, $body ? null : $part['opener'])];
                $at += count($told) + count($fol);
            }
            if ($lines) {
                $segs[] = ['key' => "desk-{$desk}", 'title' => $heading, 'lines' => $lines];
            }
        }

        // --- 3a. in other news: the stories no desk takes (culture, other…), read by the anchor; a followed one is handed
        // to its field reporter
        $oth = $this->placed($items, 'other');
        $othF = $this->placed($updates, 'other');
        if ($oth || $othF) {
            $card = $this->card($oth, $othF);
            $lines = [];
            if ($oth) {
                $lines[] = $this->line('anchor', 'Now, in other news.', 'In other news',
                    [count($card) > 1 ? self::rundown('In other news', ...self::cardArgs($card, 0)) : ['type' => 'brand']], ['mood' => 'level']);
                foreach ($oth as $k => $x) {
                    $lines[] = $this->storyLine('anchor', $x, $k > 0);
                }
            }
            $lines = [...$lines, ...$this->followedLines($othF, $card, count($oth), 'In other news', $oth ? null : 'In other news,')];
            $segs[] = ['key' => 'other', 'title' => 'In other news', 'lines' => $lines];
        }

        // --- 3b. the analysts (Support/Analysts): each finding joins the story it bears on (the connections pass), the rest
        // are told briefly after the desks. Most editions most analysts have nothing to say, and are not on air.
        $loose = [];
        foreach (\App\Support\Analysts::forEdition() as $who => $fs) {
            $person = Cast::people()[$who] ?? null;
            if (! $person) {
                continue;
            }
            // not what another section has already told (Polkadot's release was in the subjects and again here), and one
            // line per thing (two findings saying the same, the later one longer, keep the longer)
            $told = mb_strtolower(collect($segs)->flatMap(fn ($sg) => array_column($sg['lines'] ?? [], 'text'))->implode(' '));
            $this->findingIds = [...$this->findingIds, ...$fs->filter(fn ($f) => self::toldAlready($f->title, $told))->pluck('id')->all()];
            $fs = $fs->reject(fn ($f) => self::toldAlready($f->title, $told))
                ->groupBy(fn ($f) => implode(' ', array_slice(preg_split('/\s+/', mb_strtolower($f->text)), 0, 6)))
                ->map(fn ($g) => $g->sortByDesc(fn ($f) => mb_strlen($f->text))->first())->values();
            if ($fs->isEmpty()) {
                continue;
            }
            // an analyst whose streams have their own segment tonight (space weather, the cyber report) tells the finding
            // there, in that segment's voice, instead of joining a story or the numbers
            $home = self::ANALYST_DESK[$who] ?? null;
            $at = $home ? collect($segs)->search(fn ($sg) => $sg['key'] === $home || $sg['key'] === "desk-{$home}") : false;
            if ($at !== false) {
                $this->findingIds = [...$this->findingIds, ...$fs->pluck('id')->all()];
                $segs[$at]['lines'][] = $this->findingLine($home, $who, $fs);

                continue;
            }
            $key = 'data:'.$who;
            $this->cast[$key] = $person;
            $this->looks[$key] = Cast::pickAvatar($person);
            $line = $this->findingLine($key, $who, $fs);
            $this->findingIds = [...$this->findingIds, ...$fs->pluck('id')->all()];
            if ($at = $this->connect($segs, $who, $fs)) {
                [$si, $li, $strength] = $at;
                // the anchor states the link, never a cause: strength 2 (same named thing) or 3 (a known kind of link)
                $link = $strength <= 2 ? "{$person['name']} has the measurements." : 'Worth watching alongside this: '.$person['name'].' on '.strtolower(\App\Support\Analysts::STREAMS[$who]['label']).'.';
                array_splice($segs[$si]['lines'], $li + 1, 0, [$this->toss($link), $line]);
            } else {
                $loose[] = [$person, $who, $line];
            }
        }
        if ($loose) {
            $lines = [$this->toss(count($loose) > 1 ? 'Now the numbers worth knowing today, from our analysts.' : 'Now a number worth knowing today.')];
            foreach ($loose as $k => [$person, $who, $line]) {
                $lines[] = $this->toss(($k ? 'And ' : '').$person['name'].' on '.strtolower(\App\Support\Analysts::STREAMS[$who]['label']).'.');
                $lines[] = $line;
            }
            $segs[] = ['key' => 'numbers', 'title' => 'The numbers', 'lines' => $lines];
        }

        // --- 4. and finally: what people are watching
        if ($p = $this->trends($llm, $data)) {
            $segs[] = $this->handOver('trends', 'And finally, '.$this->cast['trends']['name'].' on what people are watching.', $p);
        }

        // --- 4b. still following: no new updates (listed for QUIET_AFTER editions, then the story goes quiet)
        $told = collect([...$items, ...$updates])->map(fn ($x) => $x['story']->id);
        $still = \App\Support\Following::stillListed($told, $this->noNews)->take(4);
        if ($still->isNotEmpty()) {
            $since = fn ($s) => $s->last_aired_at->isToday() ? ($s->last_aired_at->copy()->tz($tz)->hour < 12 ? 'this morning' : 'earlier today') : 'yesterday';
            $parts = $still->map(fn ($s) => $this->written['still-'.$s->id] ?? (rtrim($s->title, '.').'. '.rtrim($s->known[0] ?? '', '.').'. Nothing new since '.$since($s).'.'))->all();
            $segs[] = ['key' => 'still', 'title' => 'Still following', 'lines' => [$this->line('anchor',
                'Before we go, the stories we are still following, with no new updates. '.implode(' ', $parts), 'Still following',
                [['type' => 'list', 'heading' => 'Still following · no new updates', 'items' => $still->pluck('title')->all()]], ['mood' => 'level'])]];
            $this->stillIds = $still->pluck('id')->all();
        }

        // --- 5. close
        // the next one after THIS edition airs (it is produced a quarter of an hour before: "now" would name itself)
        $airs = isset(Broadcast::EDITIONS[$edition]) ? $now->copy()->tz($tz)->setTimeFromTimeString(Broadcast::EDITIONS[$edition]) : null;
        [$nextName, $nextAt] = Broadcast::next($tz, $airs && $airs->gt($now) ? $airs : null);
        $segs[] = ['key' => 'close', 'title' => 'Until next time', 'lines' => [$this->line('anchor', "That's the ".config('newsroom.name')." {$named} edition. The ".Broadcast::named($nextName)." edition is at "
            .Narrator::time($nextAt).($nextAt->isSameDay($now) ? '' : ' tomorrow').". I'm {$anchor['name']}. Thank you for watching.", 'Until next time',
            [['type' => 'close', 'next' => $nextAt->toIso8601String(), 'next_name' => $nextName]], ['mood' => 'warm', 'gestures' => [[0.8, 'signOff']]])]];

        // topics for lines that aren't about one story, from what the segment is (the backdrop chooser reads them)
        $segTopics = ['weather' => ['weather'], 'space' => ['space'], 'markets' => ['markets'], 'trends' => ['culture']];
        foreach ($segs as &$seg) {
            foreach ($seg['lines'] as &$l) {
                if (! empty($l['topics']) || $l['speaker'] === 'anchor') {
                    continue;
                }
                $type = $l['visuals'][0]['type'] ?? '';
                $l['topics'] = match (true) {
                    $type === 'vitals' => ['climate'],
                    $type === 'weather' => ['weather'],
                    $type === 'markets' => ['markets'],
                    str_starts_with((string) ($l['chyron'] ?? ''), 'Closer to home') => ['local'],
                    str_starts_with((string) ($l['chyron'] ?? ''), 'The situation') => ['conflict'],
                    $l['speaker'] === 'science' => ['science'],
                    in_array($l['speaker'], ['tech', 'cyber'], true) => ['technology'],
                    $l['speaker'] === 'space' => ['space'],
                    default => $segTopics[$seg['key']] ?? [],
                };
            }
            unset($l);
        }
        unset($seg);

        // in programme order: the anchor thanks the reporter who just finished ("Thanks, Clare.")
        $prev = null;
        foreach ($segs as &$seg) {
            foreach ($seg['lines'] as &$l) {
                if ($l['speaker'] === 'anchor' && $prev && $prev !== 'anchor') {
                    $l['text'] = 'Thanks, '.strtok($this->cast[$prev]['name'], ' ').'. '.$l['text'];
                }
                $prev = $l['speaker'];
            }
            unset($l);
        }
        unset($seg);

        // the segment's first visual stays as `visual` (the Briefing page and older players read it)
        return array_map(fn ($s) => $s + ['visual' => $s['lines'][0]['visuals'][0] ?? ['type' => 'title', 'title' => $s['title']]], $segs);
    }

    /** [headline (one spoken sentence, for the anchor's headlines), report (the whole story, for the reporter)] or null. */
    private function writeStory(Analyst $llm, Story $s): ?array
    {
        if ($this->written) {
            $g = $this->written["story-{$s->id}"] ?? null;   // a hand-written edition covers only the stories it wrote

            return $g && trim($g[1]) !== '' ? [$g[0], $g[1]] : null;
        }
        // one card per outlet first (the newest of each), so the writer does not see one outlet's articles only
        $cards = $s->cards()->latest()->limit(12)->get()->unique(fn ($c) => $c->source_name ?: $c->id)->take(4)->map(fn ($c) => '- '.$c->line())->implode("\n");
        $names = \App\Support\Sources::all();
        $heads = $s->headlines()->orderByDesc('published_at')->orderBy('id')->limit(20)->get()
            ->reject(fn ($h) => in_array(\App\Support\Sources::role($h->source_key), \App\Support\Sources::ECHO, true))   // aggregators: breadth, never a source
            ->unique('source_key')->take(8)->map(fn ($h) => '- '.$h->englishTitle().' ['.($names[$h->source_key]['name'] ?? $h->source_key).']')->implode("\n")
            ?: $s->headlines()->orderByDesc('published_at')->orderBy('id')->limit(8)->get()->map(fn ($h) => '- '.$h->englishTitle())->implode("\n");
        try {
            $r = $llm->ask('broadcast.write',
                'You write one story for a calm, factual TV news programme, to be READ ALOUD. Return: headline (ONE short spoken '
                .'sentence summing up the story, for the anchor\'s list of headlines) and report (4 to 6 short spoken sentences for '
                .'the reporter that tell the WHOLE story on their own: what happened, where, when, the key numbers, who says what, '
                .'what comes next if known. The listener hears only the report, so it must not rely on the headline). Plain words, '
                .'no lists, no "breaking", spell out symbols. Attribute anything contested ("Ukraine says…"). Use ONLY the facts '
                .'given; never name Upstract (an aggregator) as a source; keep names and numbers exactly. When the facts come from '
                .'more than one outlet, draw on at least two of them, not one outlet\'s article alone; name an outlet only where it '
                .'matters who reported or said it, and at most twice.',
                "STORY: {$s->title}".($s->happened_on ? "\nHAPPENED: ".$s->happened_on->format('l, F j') : '')."\nWHAT WE KNOW:\n- ".implode("\n- ", $s->known ?? [])
                .(($by = $this->evidenceByOutlet($s)) ? "\n{$by}" : '')
                .($cards ? "\nFACT CARDS:\n{$cards}" : '')."\nHEADLINES:\n{$heads}",
                550, ['type' => 'object', 'required' => ['headline', 'report'], 'properties' => ['headline' => ['type' => 'string'], 'report' => ['type' => 'string']]], 0.3);
            $w = json_decode($r['content'], true);
        } catch (Throwable) {
            $w = null;
        }
        $report = trim($w['report'] ?? implode(' ', $s->known ?? []));

        return $report === '' ? null : [trim($w['headline'] ?? $s->title.'.'), $report];
    }

    /**
     * An update on a followed story, written against what viewers were already told: [headline, report] or null when
     * there is nothing new. The report: the story so far in one sentence, what changed since it was last on air, what
     * to watch for. Corrections are said plainly ("this morning we reported nine; officials now say seven").
     */
    private function writeUpdate(Analyst $llm, Story $s): ?array
    {
        if ($this->written) {
            $g = $this->written["update-{$s->id}"] ?? null;

            return $g && trim($g[1] ?? '') !== '' ? [$g[0], $g[1]] : null;
        }
        $told = collect($s->aired ?? [])->take(-2)->map(fn ($a) => "- [{$a['edition']}, {$a['at']}] {$a['text']}")->implode("\n");
        $cards = $s->cards()->where('created_at', '>', $s->last_aired_at)->latest()->limit(5)->get()->map(fn ($c) => '- '.$c->line())->implode("\n");
        try {
            $r = $llm->ask('broadcast.write',
                'You write an UPDATE on a story a TV news programme has been following, to be READ ALOUD by the reporter who '
                .'has covered it. Compare the facts now with what viewers were ALREADY TOLD. Return has_update (false if nothing '
                .'material is new: repeated coverage is not news), headline (one short sentence for the anchor, starting "An '
                .'update on"), and report: one sentence of the story so far for anyone who missed it, then what is new since '
                .'last time said as a change ("since this morning…"), then what happens next or what we are watching for. 4 '
                .'to 6 short spoken sentences. If an earlier fact was wrong or revised, say so plainly. Use only the facts '
                .'given; keep names and numbers exact; never name Upstract. When the facts come from more than one outlet, draw on '
                .'at least two of them.',
                "STORY: {$s->title}\nALREADY TOLD ON AIR:\n{$told}\n\nWHAT WE KNOW NOW:\n- ".implode("\n- ", $s->known ?? [])
                .(($by = $this->evidenceByOutlet($s)) ? "\n{$by}" : '')
                .($cards ? "\nNEW FACT CARDS:\n{$cards}" : ''),
                550, ['type' => 'object', 'required' => ['has_update', 'headline', 'report'], 'properties' => ['has_update' => ['type' => 'boolean'],
                    'headline' => ['type' => 'string'], 'report' => ['type' => 'string']]], 0.3);
            $w = json_decode($r['content'], true);
        } catch (Throwable) {
            return null;
        }

        return ($w['has_update'] ?? false) && trim($w['report'] ?? '') !== '' ? [trim($w['headline']), trim($w['report'])] : null;
    }

    /** A reporter's line for one story, with the pictures that go with it. */
    private function storyLine(string $desk, array $x, bool $more): array
    {
        $s = $x['story'];

        return $this->line($desk, $this->transition($more).$this->withBreadth($s, $x['report']), $s->title, $this->storyVisuals($s, $x['report']),
            ['mood' => \App\Support\Moods::forStory($s), 'tags' => \App\Support\Moods::tagsForStory($s), 'story_id' => $s->id,
                'topics' => array_values(array_unique(array_filter([$s->kind, ...\App\Support\Topics::matches($s->title)]))), 'kicker' => trim(implode(' · ', array_filter([implode(', ', array_slice($s->places ?? [], 0, 2)),
                $s->happened_on?->format('F j'), $this->outletsLabel($s)])))]);
    }

    /** What to show while a story is told: its photo, where it happened, the place itself. Never the story's text again. */
    private function storyVisuals(Story $s, string $text = ''): array
    {
        $v = [];
        if ($s->image) {
            $v[] = ['type' => 'image', 'image' => $s->image, 'title' => $s->title];
        }
        // the map shades the countries and pins the specific places named (a gulf, a city, an island: Support/Pins)
        $pins = \App\Support\Pins::for($s, $text);
        if ($s->countries || $pins) {
            $v[] = ['type' => 'map', 'countries' => $s->countries ?? [], 'places' => array_slice($s->places ?? [], 0, 3), 'title' => $s->title, 'pins' => $pins];
        }
        foreach (array_slice($s->places ?? [], 0, 2) as $place) {
            $w = \App\Support\Images::wikipedia($place);
            if ($w && $w['url'] !== ($s->image['url'] ?? null) && \App\Support\Images::usable($w['url'])) {
                $v[] = ['type' => 'image', 'image' => $w, 'title' => $place, 'caption' => $place];
                break;
            }
        }

        return $v ?: [['type' => 'title', 'title' => $s->title, 'places' => $s->places ?? []]];
    }

    /** Ongoing situations (a war or crisis seen through many angles): up to two lines for the world desk. */
    private function threads(Analyst $llm): array
    {
        $threads = collect(Stories::threads(5))->reject(fn ($t) => $t['country'] === 'Mexico');
        $out = [];
        foreach ($threads->take(2) as $t) {
            $given = $this->written['threads'][$t['country']] ?? null;
            if (! $given && ! $this->written) {
                try {
                    $r = $llm->ask('broadcast.write',
                        'You write a short "ongoing situation" report for a calm TV news programme, to be READ ALOUD, about one country '
                        .'whose news today came in many separate angles: 4 to 5 short spoken sentences that name the situation and tie '
                        .'together the most important angles: what happened, who says what, what is at stake. Use only these headlines; '
                        .'attribute claims; keep names and numbers; no lists.',
                        $t['country'].":\n".collect($t['sample'])->map(fn ($x) => "- {$x['title']} ({$x['source']})")->implode("\n"), 450,
                        ['type' => 'object', 'required' => ['report'], 'properties' => ['report' => ['type' => 'string']]], 0.3);
                    $given = json_decode($r['content'], true)['report'] ?? null;
                } catch (Throwable) {
                    $given = null;
                }
            }
            if (is_array($given)) {
                $given = trim($given[0].' '.$given[1]);   // older hand-written form: [lead, report]
            }
            if (! $given) {
                continue;
            }
            $name = $t['country'] === 'United States of America' ? 'the United States' : $t['country'];
            $out[] = $this->line('world', $given, "The situation: {$name}", [
                ['type' => 'map', 'countries' => [$t['country']], 'places' => [], 'title' => "The situation: {$name}"],
                ['type' => 'list', 'heading' => "{$t['headlines']} headlines from {$t['outlets']} outlets in 24 hours", 'items' => collect($t['sample'])->take(5)->pluck('title')->all()],
            ]);
        }

        return $out;
    }

    /** Closer to home (local news): one line for the Americas desk, or null. */
    private function home(Analyst $llm, $stories): ?array
    {
        $local = Headline::whereIn('source_key', DashboardData::sourcesIn('local'))->where('published_at', '>=', now()->subHours(14))
            ->orderByDesc('published_at')->limit(40)->get()->map->englishTitle()->unique()
            ->reject(fn ($t) => array_diff(\App\Support\Gazetteer::countries($t), ['Mexico']))   // local outlets also carry world news
            ->take(12);
        if ($local->count() < 3) {
            return null;
        }
        $home = $this->written['home'] ?? null;
        if (! $home && ! $this->written) {
            try {
                $r = $llm->ask('broadcast.write',
                    'You write the "closer to home" report of a calm TV news programme for viewers near '.\App\Support\Home::area().', to be READ '
                    .'ALOUD: 3 to 4 short spoken sentences covering the two or three most useful local items (safety, roads, weather, '
                    .'services, public life). Use only these headlines; keep names and numbers; no lists.',
                    $local->map(fn ($t) => "- $t")->implode("\n"), 300,
                    ['type' => 'object', 'required' => ['report'], 'properties' => ['report' => ['type' => 'string']]], 0.3);
                $home = json_decode($r['content'], true)['report'] ?? null;
            } catch (Throwable) {
                $home = null;
            }
        }
        if (! $home) {
            return null;
        }
        $v = [];
        $area = \App\Support\Home::area();
        $region = \App\Support\Home::region() ?: \App\Support\Home::local();
        if (($w = \App\Support\Images::wikipedia($area)) && \App\Support\Images::usable($w['url'])) {
            $v[] = ['type' => 'image', 'image' => $w, 'title' => $area, 'caption' => $area];
        }
        $v[] = ['type' => 'map', 'countries' => array_filter([\App\Support\Home::country()]), 'places' => [\App\Support\Home::local()], 'title' => $region];

        return $this->line('americas', $home, "Closer to home: {$region}", $v);
    }

    /** A segment the anchor hands over: her toss, then the segment's own lines (any anchor lines in it dropped). */
    private function handOver(string $desk, string $toss, array $seg, ?array $visual = null): array
    {
        $lines = array_values(array_filter($seg['lines'], fn ($l) => $l['speaker'] !== 'anchor'));
        foreach ($lines as &$l) {
            $l['visuals'] ??= [$seg['visual'] ?? ['type' => 'title', 'title' => $seg['title']]];
            $l['chyron'] ??= $seg['title'];
        }
        unset($l);
        unset($seg['visual']);

        return ['lines' => [$this->toss($toss, $visual), ...$lines]] + $seg;
    }

    /**
     * The anchor moving the programme on ("To the world news now…"), over the programme's own card, or over the running
     * order of the part (`rundown()`): shown while she hands over, so it never adds a silent beat.
     */
    private function toss(string $text, ?array $visual = null): array
    {
        return $this->line('anchor', $text, null, [$visual ?? ['type' => 'brand']], ['mood' => 'level', 'gestures' => [[0.85, 'handOver']]]);
    }

    /**
     * The running-order card: the part's stories by their short titles, the one coming up highlighted and the ones done
     * dimmed. {type: 'rundown', heading, items: [short titles], at: index of the current one, marks: ['following' for a
     * followed story, else null] (only when the part has a followed story)}
     */
    public static function rundown(string $heading, array $shorts, int $at, array $marks = []): array
    {
        return ['type' => 'rundown', 'heading' => $heading, 'items' => array_values($shorts), 'at' => $at]
            + (array_filter($marks) ? ['marks' => array_values($marks)] : []);
    }

    /** A short title as the anchor says it after "with": a leading article in lower case ("with the Louvre heist"). */
    public static function spokenShort(string $short): string
    {
        return preg_replace_callback('/^(The|A|An)\b/u', fn ($m) => mb_strtolower($m[1]), trim($short));
    }

    /** "7 outlets" for the lower third (null under two: one outlet is no breadth). Never names an aggregator. */
    private function outletsLabel(Story $s): ?string
    {
        $b = $this->breadth[$s->id] ?? null;

        return $b && $b['count'] >= 2 ? $b['count'].' outlets' : null;
    }

    /**
     * A report with its breadth said at the end, for the few stories most widely reported in this edition ("Six other
     * outlets are reporting it too, and it is being picked up widely."). Aggregator entries (Upstract and the like) count
     * as "picked up widely" and are never named. The number is in words: no digit for the script check to look for.
     */
    private function withBreadth(Story $s, string $report): string
    {
        $b = $this->breadth[$s->id] ?? null;
        if (! $b || ! in_array($s->id, $this->spokenBreadth, true)) {
            return $report;
        }
        $others = $b['count'] - 1;
        $wide = $b['echo'] >= 3;
        $said = match (true) {
            $others >= 20 => 'More than twenty other outlets are reporting it too'.($wide ? ', and it is being picked up widely.' : '.'),
            $others >= 3 => ucfirst(Narrator::words($others)).' other outlets are reporting it too'.($wide ? ', and it is being picked up widely.' : '.'),
            $wide => 'It is being picked up widely.',
            default => '',
        };

        return $said === '' ? $report : rtrim($report).' '.$said;
    }

    /** The reporter's line out of an old-style segment (tech), with the segment's visual and title. */
    private function lineOf(array $seg): ?array
    {
        $l = collect($seg['lines'])->first(fn ($l) => $l['speaker'] !== 'anchor');

        return $l ? $l + ['visuals' => [$seg['visual']], 'chyron' => $seg['title']] : null;
    }

    /**
     * A lead-in joined to a sentence ("In other news, " + "In China…" → "In other news, in China…"): an opening
     * function word is lower-cased so it reads as one sentence; names and acronyms keep their capitals.
     */
    public static function lead(string $lead, string $text): string
    {
        if ($lead === '') {
            return $text;
        }

        return $lead.preg_replace_callback('/^(The|A|An|In|On|At|After|Before|For|From|With|Across|Since|Despite|During|Over|Under|Today|Tonight|This|These|That|Those|'
            .'There|Its|His|Her|Their|Our|Two|Three|Four|Five|Six|Several|Many|Some|Officials|Authorities|Police|Scientists|Researchers|Workers)\b/u',
            fn ($m) => mb_strtolower($m[1]), $text);
    }

    /**
     * The connections pass for one analyst's findings: the story line they belong after, or null. Strength 2: a name in
     * the finding (a strait, a country, a place) is in the story; strength 3: the story is the kind this analyst's data
     * bears on (Analysts::LINKS). Weaker links are not made. Returns [segment index, last line of that story, strength].
     */
    private function connect(array $segs, string $who, \Illuminate\Support\Collection $fs): ?array
    {
        $names = $fs->flatMap(fn ($f) => $f->data['names'] ?? [])->filter(fn ($n) => mb_strlen((string) $n) >= 4)->unique()->values();
        $best = null;
        foreach ($segs as $si => $seg) {
            foreach ($seg['lines'] as $li => $l) {
                if (empty($l['story_id']) || $l['speaker'] === 'anchor' || ($seg['lines'][$li + 1]['story_id'] ?? null) === $l['story_id']) {
                    continue;   // the last reporter line of each story
                }
                $st = Story::find($l['story_id']);
                $text = $st ? $st->title.' '.implode(' ', $st->known ?? []).' '.implode(' ', $st->places ?? []).' '.implode(' ', $st->countries ?? []) : $l['text'];
                $strength = $names->contains(fn ($n) => preg_match('/(?<![\p{L}])'.preg_quote($n, '/').'(?![\p{L}])/iu', $text)) ? 2
                    : (preg_match(\App\Support\Analysts::LINKS[$who] ?? '/$^/', $text) ? 3 : null);
                if ($strength && (! $best || $strength < $best[2])) {
                    $best = [$si, $li, $strength];
                }
            }
        }

        return $best;
    }

    /** Has this already been said? Most of a title's distinctive words (at least two) in what was told. */
    public static function toldAlready(string $title, string $told): bool
    {
        $words = array_values(array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($title)),
            fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, ['the', 'and', 'new', 'for', 'out', 'with', 'from', 'release', 'released', 'now'], true))));
        if (count($words) < 2) {
            return false;
        }
        $hit = count(array_filter($words, fn ($w) => preg_match('/\b'.preg_quote($w, '/').'\b/u', $told)));

        return $hit >= 2 && $hit / count($words) >= 0.6;
    }

        /** An analyst's line: their findings, most unusual first, with the range picture for each. */
    private function findingLine(string $key, string $who, \Illuminate\Support\Collection $fs): array
    {
        $first = $fs->first();
        $text = $fs->map(fn ($f) => $f->text)->implode(' ');
        $visuals = $fs->map(fn ($f) => ['type' => 'finding', 'analyst' => \App\Support\Analysts::STREAMS[$who]['label'], 'stream' => $f->stream, 'title' => $f->title,
            'unusual' => $f->unusual, 'value' => $f->data['value'] ?? null, 'unit' => $f->data['unit'] ?? null, 'band' => $f->data['band'] ?? null,
            'series' => array_slice($f->data['series'] ?? [], -120), 'place' => $f->data['place'] ?? null, 'confidence' => $f->data['confidence'] ?? null])->values()->all();
        $heavy = $first->score >= 0.6 || in_array($who, ['bruno', 'noah'], true) && $first->score >= 0.5;

        return $this->line($key, $text, $first->title, $visuals, ['mood' => $heavy ? 'concerned' : 'curious',
            'kicker' => 'Unusual: '.$first->unusual, 'topics' => \App\Support\Analysts::STREAMS[$who]['topics'], 'finding' => $fs->pluck('id')->all()]);
    }

    /** Between one story and the next, a reporter moves on in a few words. */
    private function transition(bool $more): string
    {
        static $i = 0;
        if (! $more) {
            return '';
        }

        return ['Also today, ', 'In other news, ', 'Elsewhere, ', 'Turning to another story, '][$i++ % 4];
    }

    private function line(string $speaker, string $text, ?string $chyron = null, ?array $visuals = null, array $more = []): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $text));
        // after a lead-in ("Also today, "), lower-case a leading article or preposition so it reads as one sentence
        if (preg_match('/^((?:Also today|In other news|Elsewhere|Turning to another story), )(.*)$/su', $text, $m)) {
            $text = self::lead($m[1], $m[2]);
        }

        // there is no neutral face: every line has a mood, the moods it moves through, and its gestures
        $mood = $more['mood'] ?? \App\Support\Moods::forText($text, self::DESK_MOOD[$speaker] ?? 'level');
        if ($this->night) {   // late at night: nothing jumpy (grave and concerned stay: they're right for the news)
            $mood = ['excited' => 'warm', 'urgent' => 'concerned', 'surprised' => 'curious', 'amused' => 'warm'][$mood] ?? $mood;
        }
        $more['mood'] = $mood;
        $more['beats'] ??= \App\Support\Moods::beats($text, $mood);
        $more['gestures'] ??= \App\Support\Moods::gestures($text, $mood);

        return array_filter(['speaker' => $speaker, 'text' => $text, 'chyron' => $chyron, 'visuals' => $visuals], fn ($v) => $v !== null) + $more;
    }

    /** Reporters no longer introduce themselves: the anchor hands over to them by name. */
    private function intro(string $desk): string
    {
        return '';
    }

    // --- where a story is told (the desks table) ---------------------------------------------------------------------

    /** Places that put a story in the Americas (as the Americas desk has always read them). */
    private const AMERICAS_PLACES = '/mexico|méxico|yucat|mérida|merida|united states|\bus\b|u\.s\.|canada|brazil|colombia|argentina|chile|peru|venezuela|cuba|guatemala|ecuador|bolivia|caribbean|haiti|panama|honduras|nicaragua|salvador|washington|california|texas|new york/u';

    /** Places that put a story in the United States (when it names no country). */
    private const US_PLACES = '/united states|\bus\b|\busa\b|u\.s\.|washington|white house|congress|capitol|california|texas|new york|florida/u';

    /** Climate stories about research (a study, a paper, measurements), not the weather: science and health's. */
    private const CLIMATE_RESEARCH = '/\b(study|studies|research|researchers?|scientists?|journal|paper|findings|data shows?|measurements?|satellite data|model(s|ling)?)\b/iu';

    private const CLIMATE_WEATHER = '/\b(storm|hurricane|typhoon|cyclone|flood(s|ing)?|heat ?wave|drought|wildfires?|rain(fall)?|snow|blizzard|tornado)\b/iu';

    /** The desks table (config `engine.broadcast.desks`): segment => what it takes and who tells it. */
    public static function deskTable(): array
    {
        return (array) config('engine.broadcast.desks', []);
    }

    /** The story's kind for the desks: a climate story about research reads as 'climate-research'. */
    public static function kindOf(Story $s): string
    {
        $kind = (string) ($s->kind ?? 'other');
        if ($kind === 'climate') {
            $text = $s->title.' '.($s->known[0] ?? '');
            if (! preg_match(self::CLIMATE_WEATHER, $s->title) && preg_match(self::CLIMATE_RESEARCH, $text)) {
                return 'climate-research';
            }
        }

        return $kind;
    }

    /** Is the story's main country (its first country, else its places) in the Americas? */
    public static function inAmericas(Story $s): bool
    {
        $main = mb_strtolower((string) ($s->countries[0] ?? ''));
        if ($main !== '' && (preg_match(self::AMERICAS_PLACES, $main) || preg_match(self::AMERICAS, $main) || str_contains($main, 'america'))) {
            return true;
        }

        return (bool) preg_match(self::AMERICAS_PLACES, mb_strtolower(implode(' ', $s->places ?? [])));
    }

    /** Is the story's main country the United States (its first country, else its places)? */
    public static function inUS(Story $s): bool
    {
        $main = mb_strtolower(trim((string) ($s->countries[0] ?? '')));
        if ($main !== '') {
            return (bool) preg_match('/^(united states( of america)?|usa|us|u\.s\.a?\.?)$/u', $main);
        }

        return (bool) preg_match(self::US_PLACES, mb_strtolower(implode(' ', $s->places ?? [])));
    }

    /**
     * Where a story is told: [segment, presenter role] from the desks table. Topic desks (no `region`) are tried first,
     * in the table's order, then the Americas (its main country there, or a kind it always takes), then the world. Within
     * a desk the part whose `where` fits ('us' / 'not-us'), else its first part on the air. $onAir(role) says whether
     * that presenter is on this edition (a desk with nobody on is passed over). Nothing fits: ['other', null], told
     * "In other news" (culture, other; sports is never aired).
     */
    public static function deskFor(Story $s, ?array $table = null, ?callable $onAir = null): array
    {
        $table ??= self::deskTable();
        $onAir ??= fn () => true;
        $kind = self::kindOf($s);
        $kinds = $kind === 'climate-research' ? ['climate-research', 'climate'] : [$kind];
        $topic = array_filter($table, fn ($d) => empty($d['region']));
        $regional = array_filter($table, fn ($d) => ($d['region'] ?? '') === 'americas') + array_filter($table, fn ($d) => ($d['region'] ?? '') === 'world');
        foreach ($kinds as $k) {
            foreach ($topic + $regional as $key => $d) {
                $takes = match ($d['region'] ?? null) {
                    'americas' => in_array($k, $d['always'] ?? [], true) || (in_array($k, $d['kinds'] ?? [], true) && self::inAmericas($s)),
                    default => in_array($k, $d['kinds'] ?? [], true) || in_array($k, $d['always'] ?? [], true),
                };
                if (! $takes) {
                    continue;
                }
                $parts = array_values(array_filter($d['parts'] ?? [], fn ($p) => $onAir($p['presenter'])));
                $us = self::inUS($s);
                $part = collect($parts)->first(fn ($p) => match ($p['where'] ?? null) { 'us' => $us, 'not-us' => ! $us, default => true }) ?? ($parts[0] ?? null);
                if ($part) {
                    return [$key, $part['presenter']];
                }
            }
        }

        return ['other', null];
    }

    /** deskFor() for this edition: only presenters on the air today. */
    private function placeOf(Story $s): array
    {
        return self::deskFor($s, self::deskTable(), fn ($role) => isset($this->cast[$role]));
    }

    /** How many stories a segment tells at most (own and followed). */
    private function capOf(string $desk): int
    {
        return $desk === 'other' ? self::OTHER_CAP : (int) (self::deskTable()[$desk]['cap'] ?? 4);
    }

    /** The stories (written, or updates) placed in a segment (and part), most important first. */
    private function placed(array $xs, string $desk, ?string $speaker = null): array
    {
        return collect($xs)->filter(fn ($x) => $x['desk'] === $desk && ($speaker === null || $x['speaker'] === $speaker))
            ->sortByDesc(fn ($x) => (float) $x['story']->importance)->values()->all();
    }

    /** A part's running order: its own stories, then its followed ones (marked). [[short, mark]…] */
    private function card(array $own, array $followed): array
    {
        return [...array_map(fn ($x) => [$x['story']->short(), null], $own), ...array_map(fn ($u) => [$u['story']->short(), 'following'], $followed)];
    }

    /** rundown()'s arguments after the heading, from a card: [shorts, at, marks]. */
    private static function cardArgs(array $card, int $at): array
    {
        return [array_column($card, 0), $at, array_column($card, 1)];
    }

    /**
     * The followed stories of a part: for each, the anchor's hand-off over the running order ("And an update on a story
     * we're following: here's Jag Wire with the Louvre heist.", or, now and then, "Jag, what's the latest on the Louvre
     * heist?"), then the field reporter's update. $opener: the part had nothing of its own, so the anchor says where we
     * are first ("To the world news now.").
     */
    private function followedLines(array $followed, array $card, int $at, string $heading, ?string $opener): array
    {
        $lines = [];
        foreach ($followed as $k => $u) {
            $lead = match (true) {
                $k > 0 => "And another update on a story we're following",
                $opener !== null => str_ends_with($opener, ',') ? "{$opener} an update on a story we're following" : "{$opener} An update on a story we're following",
                default => "And an update on a story we're following",
            };
            [$text, $variant] = self::handOff($this->seed, $u['story']->id, $lead, $u['reporter']['name'], $u['story']->short(), $this->editionKey, $this->lastVariant);
            if ($variant !== null) {
                $this->lastVariant = $variant;
            }
            $lines[] = $this->toss($text, count($card) > 1 ? self::rundown($heading, ...self::cardArgs($card, $at + $k)) : null);
            $lines[] = $this->followedLine($u, $variant !== null);
        }

        return $lines;
    }

    /** A field reporter's update on a followed story; after a direct question it may open by answering the anchor. */
    private function followedLine(array $u, bool $asked): array
    {
        $s = $u['story'];
        $text = $this->withBreadth($s, $u['report']);
        $ack = null;
        if ($asked) {
            $first = strtok($this->cast['anchor']['name'], ' ');
            $ack = [1 => "Thanks, {$first}.", 2 => "{$first},"][crc32($this->seed.'|ack|'.$s->id) % 3] ?? null;
            $text = match (true) {
                $ack === null => $text,
                str_ends_with($ack, ',') => self::lead("{$ack} ", $text),
                default => "{$ack} {$text}",
            };
        }

        return $this->line('field:'.$u['reporter']['id'], $text, $s->title, $this->storyVisuals($s, $u['report']), [
            'mood' => \App\Support\Moods::forStory($s), 'tags' => ['field', ...\App\Support\Moods::tagsForStory($s)], 'story_id' => $s->id,
            'topics' => array_values(array_unique(array_filter([$s->kind, ...\App\Support\Topics::matches($s->title)]))),
            'kicker' => implode(' · ', array_filter([\App\Support\Following::counter($s), $s->places[0] ?? null, $this->outletsLabel($s)]))]
            + ($ack ? ['ack' => $ack] : []));
    }

    /** The anchor's direct questions to a reporter ({first}, {short}, {when}). */
    public const ASKS = [
        '{first}, can you tell us more about {short}?',
        "{first}, what's the latest on {short}?",
        "{first}, what's new on {short} {when}?",
        '{first}, where do things stand with {short}?',
    ];

    /**
     * The hand-off to a reporter with a story: [text, variant]. About half the time (seeded by the edition and the
     * story, so a re-run says the same) the anchor asks the reporter directly by first name (ASKS; never the same
     * question twice in a row: $last), else the plain form "…: here's {name} with {short}." (variant null). The
     * direct form only when the short title reads as a noun phrase after "about" / "on" (addressable()).
     */
    public static function handOff(string $seed, int $storyId, string $lead, string $name, string $short, string $edition, ?int $last): array
    {
        $said = self::spokenShort($short);
        $h = crc32($seed.'|'.$storyId);
        if (self::addressable($said) && ($h >> 1) % 2 === 1) {
            $v = ($h >> 2) % count(self::ASKS);
            if ($v === $last) {
                $v = ($v + 1) % count(self::ASKS);
            }
            $when = ['morning' => 'this morning', 'midday' => 'this afternoon', 'evening' => 'this evening', 'overnight' => 'tonight'][$edition] ?? 'today';
            $ask = strtr(self::ASKS[$v], ['{first}' => strtok($name, ' '), '{short}' => $said, '{when}' => $when]);

            return ["{$lead}. {$ask}", $v];
        }

        return ["{$lead}: here's {$name} with {$said}.", null];
    }

    /**
     * Does a short title read as a noun phrase after "about" / "on"? It starts with an article ("the Louvre heist") or a
     * possessive ("Spain's general election") and has no verb a headline would use ("Flamingo numbers fall…" does not).
     */
    public static function addressable(string $said): bool
    {
        if (! preg_match("/^(the|a|an)\s|^\p{Lu}[\p{L}.\-]*['’]s\s/u", $said)) {
            return false;
        }

        return ! preg_match('/\b(is|are|was|were|be|been|has|have|had|will|would|can|could|may|says?|said|wins?|won|loses?|lost|falls?|fell|rises?|rose|kills?|killed|hits?|backs?|vows?|warns?|plans?|seeks?|faces?|calls?|gets?|takes?|took|makes?|opens?|ends?|begins?|starts?|launch(es|ed)?|announces?|announced|approves?|approved|rejects?|rejected|passes|passed|signs?|signed|cuts?|raises?|raised|resumes?|resumed|to|after|as)\b/iu', $said);
    }

    /**
     * What a desk says besides its stories (its first part): the world's ongoing situations and travel advisories, the
     * Americas' advisories and Closer to home, science and health's own sources and technology's subjects (each only
     * when the desk has fewer than two stories, own and followed).
     */
    private function deskExtras(Analyst $llm, string $desk, string $sp, array $lines, array $segs, $stories, int $toldHere, array $desks, array $items, array $updates): array
    {
        $out = [];
        if ($desk === 'world') {
            foreach ($this->threads($llm) as $t) {
                $more = count($lines) + count($out) > 0;
                $out[] = $t;
                $out[count($out) - 1]['text'] = self::lead($this->transition($more), $t['text']);
            }
        }
        // a US travel advisory raised or lowered in the last two days, at the desk its country belongs to
        if (in_array($desk, ['world', 'americas'], true) && ($a = $this->advisories($desk))) {
            $out[] = $a;
        }
        if ($desk === 'americas' && ($h = $this->home($llm, $stories))) {
            $h['text'] = (count($lines) + count($out) ? 'Closer to home now, in '.(\App\Support\Home::region() ?: \App\Support\Home::local()).'. ' : '').$h['text'];
            $out[] = $h;
        }
        // the science and health sources fill that desk when it has fewer than two stories (no model call)
        if ($desk === 'science' && $toldHere < 2) {
            $all = [...$lines, ...$out];
            $said = mb_strtolower(collect($segs)->flatMap(fn ($sg) => array_column($sg['lines'] ?? [], 'text'))->concat(array_column($all, 'text'))->implode(' '));
            // the technology desk still to come, and to be filled from the subjects: leave it the two items it needs
            $techNeeds = isset($this->cast['tech']) && array_search('tech', $desks, true) > array_search('science', $desks, true)
                && count(array_filter([...$items, ...$updates], fn ($x) => $x['desk'] === 'tech')) < 2;
            if ($sc = $this->scienceSubjects(3 - $toldHere, $said, $techNeeds)) {
                $sc['text'] = ($all ? 'And from the science and health sources we follow. ' : '').$sc['text'];
                $out[] = $sc;
            }
        }
        // the subjects fill the technology desk only when it has fewer than two stories
        if ($desk === 'tech' && $toldHere < 2 && ($t = $this->tech($llm)) && ($t = $this->lineOf($t))) {
            $t['text'] = (count($lines) + count($out) ? 'And from the subjects you follow. ' : '').$t['text'];
            $out[] = $t;
        }

        return $out;
    }

    private function markets(DashboardData $data): ?array
    {
        $m = $data->markets();
        $q = collect($m['quotes'] ?? [])->keyBy('symbol');
        // after Bitcoin's price, only when notable: fear and greed (extreme, or a new band) and the network's fees (unusual)
        $fee = $m['bitcoin_network']['fees']['fastestFee'] ?? null;
        $notes = \App\Support\MarketTalk::bitcoinNotes($m['fear_greed'] ?? null, $m['bitcoin_network'] ?? null,
            is_numeric($fee) ? \App\Support\Series::z('btc_fee_fast', (float) $fee) : null);
        // said for where each market is in its day (open, closed, a holiday), Bitcoin first (Support/MarketTalk)
        $text = (new \App\Support\MarketTalk(now()))->line($q->all(), $notes);
        if (! $text) {
            return null;
        }

        // the card shows what is said, in the order it is said (MarketTalk::order(), the pack's list): Bitcoin first in both, its notes on its own tile
        return ['key' => 'markets', 'title' => 'Markets', 'visual' => ['type' => 'markets', 'quotes' => collect(\App\Support\MarketTalk::said($q->all()))
            ->map(fn ($k) => ['symbol' => $k, 'name' => $q[$k]['name'], 'price' => $q[$k]['price'], 'change_pct' => $q[$k]['change_pct']]
                + ($k === 'BTC-USD' && $notes ? ['notes' => array_column($notes, 'card')] : []))->values()->all()],
            'lines' => [$this->line('anchor', 'A look at the markets.'), $this->line('business', $this->intro('business').$text)]];
    }

    private function tech(Analyst $llm): ?array
    {
        // technology NEWS from the subjects (tech, AI, space, science): not software release notes, which are news only to
        // their developers ("polkadot-stable4455-rc1 is now available": seen on air 2026-11-30)
        $hl = collect(app(Interests::class)->streams(1)['highlights'] ?? [])
            ->filter(fn ($h) => array_intersect($h['topics'] ?? [], self::TECH_TOPICS) && ! self::releaseNote($h['title'] ?? ''))
            ->reject(fn ($h) => in_array($h['title'] ?? '', $this->subjectsUsed, true))   // not what the science desk read out
            ->take(3);
        if ($hl->count() < 2) {
            return null;
        }
        $this->subjectsUsed = [...$this->subjectsUsed, ...$hl->pluck('title')->all()];
        try {
            if (isset($this->written['tech'])) {
                throw new \App\Support\Given($this->written['tech']);
            }
            $r = $llm->ask('broadcast.write',
                'You write a short science-and-technology segment for a calm TV news programme, to be READ ALOUD: one or two '
                .'spoken sentences per item, saying what it is and why it matters to someone who follows these subjects. Use only '
                .'the headline and source given; if a headline is unclear, just say what it announces. No lists.',
                $hl->map(fn ($h) => "- {$h['title']} ({$h['source']})")->implode("\n"), 350,
                ['type' => 'object', 'required' => ['report'], 'properties' => ['report' => ['type' => 'string']]], 0.3);
            $text = json_decode($r['content'], true)['report'] ?? null;
        } catch (\App\Support\Given $g) {
            $text = $g->value;
        } catch (Throwable) {
            $text = null;
        }
        if (! $text) {
            return null;
        }

        return ['key' => 'tech', 'title' => 'Your subjects', 'visual' => ['type' => 'list', 'heading' => 'From your subjects',
            'items' => $hl->map(fn ($h) => $h['title'].' — '.$h['source'])->values()->all()],
            'lines' => [$this->line('anchor', 'In technology,'), $this->line('tech', $this->intro('tech').$text)]];
    }

    /**
     * The science and health desk's fill, from data (no model call): WHO outbreak news of the last two days first, then
     * the day's subject highlights on medicine, science and space (FDA, EMA, phase-3 trial results, medRxiv said as not
     * yet peer-reviewed, NASA, ESA…), not release notes, not what this edition has said or the technology desk read.
     * At most $n items, one short sentence each; null when there is nothing.
     */
    private function scienceSubjects(int $n, string $said, bool $techNeeds): ?array
    {
        $who = Headline::where('source_key', 'who_outbreaks')->where('published_at', '>=', now()->subDays(2))->orderByDesc('published_at')->limit(2)->get()
            ->map(fn ($h) => ['title' => $h->englishTitle(), 'source' => 'WHO', 'source_key' => 'who_outbreaks', 'topics' => ['medicine']]);
        $all = collect(app(Interests::class)->streams(1)['highlights'] ?? [])->reject(fn ($h) => self::releaseNote($h['title'] ?? '')
            || in_array($h['title'] ?? '', $this->subjectsUsed, true));
        // medicine first (the technology desk never reads it), then science and space
        $hl = $all->filter(fn ($h) => array_intersect($h['topics'] ?? [], self::SCIENCE_TOPICS))
            ->sortBy(fn ($h) => in_array('medicine', $h['topics'] ?? [], true) ? 0 : 1)->values();
        // what the technology desk could read: a science or space item is taken from it only if it keeps the two it needs
        $techPool = $all->filter(fn ($h) => array_intersect($h['topics'] ?? [], self::TECH_TOPICS))->pluck('title');
        $taken = 0;
        $pick = collect();
        foreach ($who->concat($hl)->unique('title') as $h) {
            if ($pick->count() >= $n || trim((string) ($h['title'] ?? '')) === '' || self::toldAlready($h['title'], $said)) {
                continue;
            }
            $shared = $techPool->contains($h['title']);
            if ($shared && $techNeeds && $techPool->count() - $taken - 1 < 2) {
                continue;
            }
            $taken += $shared ? 1 : 0;
            $pick->push($h);
        }
        if ($pick->isEmpty()) {
            return null;
        }
        $this->subjectsUsed = [...$this->subjectsUsed, ...$pick->pluck('title')->all()];
        $text = $pick->map(fn ($h) => sprintf(self::SCIENCE_SAID[$h['source_key'] ?? ''] ?? 'From '.($h['source'] ?? 'our sources').': %s.',
            rtrim(\Illuminate\Support\Str::limit(trim((string) $h['title']), 160, '…'), '.!?')))->implode(' ');

        return $this->line('science', $text, 'From the science and health sources', [['type' => 'list', 'heading' => 'Science and health · from the sources we follow',
            'items' => $pick->map(fn ($h) => $h['title'].' — '.(($h['source_key'] ?? '') === 'rss_medrxiv' ? 'medRxiv (preprint, not peer-reviewed)' : ($h['source'] ?? '')))->all()]],
            ['topics' => ['science'], 'kicker' => 'From the sources · not our reporting']);
    }

    /** Countries the Americas desk takes a travel advisory for (else the world desk). */
    private const AMERICAS = '/mexico|canada|brazil|colombia|argentina|chile|peru|venezuela|cuba|guatemala|ecuador|bolivia|haiti|panama|honduras|nicaragua|salvador|'
        .'costa rica|belize|paraguay|uruguay|guyana|suriname|jamaica|bahamas|barbados|dominica|grenada|trinidad|tobago|saint|st\.|antigua|aruba|curacao|curaçao/i';

    /**
     * US State Department travel advisories raised or lowered in the last two days (Feeds\TravelAdvisories' `changes`),
     * those of this desk's countries (the Americas, or the rest of the world), at most two in one short line.
     */
    private function advisories(string $desk): ?array
    {
        $levels = [1 => 'exercise normal precautions', 2 => 'exercise increased caution', 3 => 'reconsider travel', 4 => 'do not travel'];
        $changes = collect(Snapshot::get('travel_advisories', 'changes')?->data ?? [])
            ->filter(fn ($c) => isset($c['country'], $c['from'], $c['to'], $c['at']) && Carbon::parse($c['at'])->gte(now()->subDays(2)))
            ->filter(fn ($c) => (bool) preg_match(self::AMERICAS, $c['country']) === ($desk === 'americas'))
            ->unique('country')->take(2)->values();
        if ($changes->isEmpty()) {
            return null;
        }
        $said = $changes->map(fn ($c) => sprintf('%s its travel advisory for %s to level %s, %s', $c['to'] > $c['from'] ? 'raised' : 'lowered', $c['country'],
            Narrator::words((int) $c['to']), $levels[(int) $c['to']] ?? strtolower((string) ($c['label'] ?? ''))));
        $text = 'For travellers: the US State Department has '.$said->implode(', and ').'.';

        return $this->line($desk, $text, 'US travel advisories', [
            ['type' => 'list', 'heading' => 'US travel advisories · changed', 'items' => $changes->map(fn ($c) => "{$c['country']}: level {$c['from']} → {$c['to']}"
                .' · '.ucfirst($levels[(int) $c['to']] ?? (string) ($c['label'] ?? '')))->all()],
            ['type' => 'map', 'countries' => $changes->pluck('country')->all(), 'places' => [], 'title' => 'US travel advisories'],
        ], ['mood' => 'level', 'topics' => ['transport']]);
    }

    /**
     * And finally: what people are sharing, talking about, searching and betting on. Attention, not news: Bluesky's
     * rising links and hashtags, how much people are talking about the owner's subjects, searches in the US and Mexico,
     * prediction markets, Wikipedia. Sports (and wrestling, reality TV) are filtered out (Support/Sports), then the model
     * picks the most interesting and writes it; a template in code if she can't.
     */
    private function trends(Analyst $llm, DashboardData $data): ?array
    {
        $p = $data->pulse();
        $sport = fn (?string ...$t) => \App\Support\Sports::is(...$t);
        $odds = collect($p['markets'] ?? [])->filter(fn ($m) => $m['change_24h'] !== null && abs($m['change_24h']) >= 5 && ! $sport($m['question'], $m['event'] ?? ''))
            ->sortByDesc(fn ($m) => abs($m['change_24h']))->take(3)->values();
        $spikes = collect($p['wikipedia']['spikes'] ?? [])->reject(fn ($a) => $sport($a['title']))->take(4)->pluck('title');
        $b = $p['bluesky'] ?? [];
        // links people share (not automatic posting: quake bots and the like have no place or people in them)
        $bots = '/volcanodiscovery|earthquake-?(track|report|alert)|emsc|usgs\.gov|weather\.gov|flightradar|pollen|tides/i';
        $links = collect($b['links_rising'] ?? [])->merge(collect($b['links'] ?? [])->take(5))->unique('key')
            ->reject(fn ($l) => ! $l['title'] || $sport($l['title'], $l['domain'] ?? '') || preg_match($bots, $l['domain'] ?? ''))
            ->sortByDesc(fn ($l) => $l['authors_1h'] * min(20, $l['ratio'] ?? 3))->take(5)->values();   // spreading fastest first
        $tags = collect($b['hashtags_rising'] ?? [])->filter(fn ($t) => $t['authors_1h'] >= 40 && ! $sport($t['key']))->take(5)->values();
        $talk = collect($b['topic_counts'] ?? [])->sortDesc()->take(5);
        // searches, but not what people search every day (the weather, the moon, the lottery, the horoscope)
        $evergreen = '/^(tiempo|clima|weather|pron[oó]stico|luna|moon|loter[ií]a|lottery|hor[oó]scopo|horoscope|noticias|news|traductor|translate|'
            .'dólar hoy|dolar hoy|precio del d[oó]lar|google|youtube|facebook|amazon)\b/iu';
        $searches = collect($p['searches'] ?? [])->map(fn ($rows) => collect($rows)
            ->reject(fn ($t) => ($t['sports'] ?? false) || $sport($t['query'], $t['news'][0]['title'] ?? '') || preg_match($evergreen, trim($t['query'])))
            ->filter(fn ($t) => ! empty($t['news'][0]['title']))->take(2)->values());   // only with a story beside it, to say what it is about
        // the same word trending in two countries is usually two different things (bono: Peru's aid, a Mexican loan bonus): keep one
        $seen = [];
        $searches = $searches->map(fn ($rows) => $rows->reject(function ($t) use (&$seen) {
            $k = mb_strtolower(trim($t['query']));
            $dup = isset($seen[$k]);
            $seen[$k] = true;

            return $dup;
        })->values());

        $items = [];   // the material, numbered for the model
        foreach ($links as $l) {
            $items[] = "BLUESKY, a link being shared by {$l['authors_1h']} people in the last hour (".($l['ratio'] ? "{$l['ratio']} times its usual" : 'new').", {$l['domain']}): {$l['title']}";
        }
        foreach ($tags as $t) {
            $items[] = "BLUESKY, a hashtag rising: {$t['key']} ({$t['authors_1h']} people in the last hour".($t['ratio'] ? ", {$t['ratio']} times usual" : '').')';
        }
        if ($talk->isNotEmpty()) {
            $items[] = 'BLUESKY, posts in the last hour about the viewer\'s own subjects: '.$talk->map(fn ($n, $k) => "{$k} {$n}")->implode(', ');
        }
        // searches rising in several countries at once come first: that's the world's curiosity
        $gl = Snapshot::get('search_trends', 'global')?->data ?? [];
        foreach (collect($gl['worldwide'] ?? [])->reject(fn ($t) => $t['sports'] || $sport($t['query'], $t['news'][0]['title'] ?? '') || empty($t['news'][0]['title']))->take(2) as $t) {
            $names = collect($t['countries'])->map(fn ($c) => ['US' => 'the US', 'MX' => 'Mexico', 'BR' => 'Brazil', 'CA' => 'Canada', 'GB' => 'Britain', 'DE' => 'Germany',
                'FR' => 'France', 'IN' => 'India', 'JP' => 'Japan', 'ID' => 'Indonesia', 'AU' => 'Australia', 'NG' => 'Nigeria', 'ZA' => 'South Africa'][$c] ?? $c);
            $items[] = 'SEARCHES rising in '.count($t['countries']).' countries at once ('.$names->implode(', ').": the term \"{$t['query']}\" — the news story Google shows with it: {$t['news'][0]['title']}";
        }
        foreach ($searches as $geo => $rows) {
            foreach ($rows as $t) {
                $items[] = 'SEARCHES by people in '.($geo === 'MX' ? 'Mexico' : ($geo === 'US' ? 'the United States' : $geo)).": the term \"{$t['query']}\""
                    .(isset($t['traffic']) ? " ({$t['traffic']}+ searches)" : '')." — the news story Google shows with it (it may be from another country): {$t['news'][0]['title']}";
            }
        }
        foreach ($odds as $m) {
            $items[] = sprintf('PREDICTION MARKETS: %d percent on "%s", %s %d points in a day', round($m['prob']), rtrim($m['question'], '?'), $m['change_24h'] > 0 ? 'up' : 'down', abs(round($m['change_24h'])));
        }
        if ($spikes->isNotEmpty()) {
            $items[] = 'WIKIPEDIA, articles read far more than usual: '.$spikes->implode(', ');
        }
        if (! $items) {
            return null;
        }

        $w = $this->written['trends'] ?? null;   // hand-written: [text, [screen items]]
        if (! $w && ! $this->written) {
            try {
                $r = $llm->ask('broadcast.write',
                    'You write the last segment of a TV news programme, "what people are watching", READ ALOUD by the culture and '
                    .'trends reporter. The material is ATTENTION, not news: what people share on Bluesky, talk about, search for '
                    .'and bet on. Start with TWO of the Bluesky links (the ones listed first are spreading fastest), then pick 2 or 3 '
                    .'other items; 4 to 6 short spoken sentences in all. Go ONE SOURCE AT A TIME and name each source ONCE, at the start of '
                    .'its group, never again: "On Bluesky, people are sharing a story about A, and another about B." then "In Mexico, '
                    .'people are searching for C." then "On Wikipedia, …", "Bettors give …". Within a group, vary the wording; do not '
                    .'repeat the same sentence opening. Return the groups in order, each with its source and its text. Report each item exactly as '
                    .'given: never combine two items, never add a place, person, cause or number that is not in that item, and '
                    .'if a search term could mean several things, say what the news beside it is about. Skip anything about '
                    .'sports, pro wrestling, reality TV or celebrity gossip, and anything crude or unclear (such as a hashtag '
                    .'whose meaning is not obvious). No commentary, no lessons, no closing line (one is added). No hashtag '
                    .'symbols or URLs. Also return items: 3 to 5 very short labels for the screen, one per item you used.',
                    "MATERIAL:\n- ".implode("\n- ", $items), 600,
                    ['type' => 'object', 'required' => ['groups', 'items'], 'properties' => [
                        'groups' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['source', 'text'],
                            'properties' => ['source' => ['type' => 'string'], 'text' => ['type' => 'string']]]],
                        'items' => ['type' => 'array', 'items' => ['type' => 'string']]]], 0.5);
                $j = json_decode($r['content'], true);
                $text = self::groupsText($j['groups'] ?? []);
                if ($text !== '') {
                    $w = [$text.' Remember, this is conversation and curiosity, not fact.', array_slice($j['items'] ?? [], 0, 5)];
                }
            } catch (Throwable) {
            }
        }
        if (! $w) {   // the template: links, markets, Wikipedia
            $parts = [];
            if ($links->isNotEmpty()) {
                $parts[] = 'On Bluesky, the links people are sharing most this hour: '.$links->take(2)->pluck('title')->map(fn ($t) => '"'.rtrim($t, '.').'"')->implode(', and ').'.';
            }
            foreach ($odds->take(2) as $i => $m) {
                $parts[] = sprintf(($i === 0 ? 'On prediction markets, bettors now give' : 'Bettors also give').' %d percent to "%s", %s %d points in a day.', round($m['prob']),
                    rtrim($m['question'], '?'), $m['change_24h'] > 0 ? 'up' : 'down', abs(round($m['change_24h'])));
            }
            if ($spikes->isNotEmpty()) {
                $parts[] = 'On Wikipedia, many more people than usual are reading about '.($spikes->count() > 1 ? $spikes->slice(0, -1)->implode(', ').' and '.$spikes->last() : $spikes->first()).'.';
            }
            if (! $parts) {
                return null;
            }
            $w = [implode(' ', $parts).' Remember, this is conversation and curiosity, not fact.',
                [...$links->take(2)->map(fn ($l) => 'Shared: '.$l['title'])->all(), ...$odds->take(2)->map(fn ($m) => round($m['prob']).'% · '.$m['question'])->all(),
                    ...$spikes->take(2)->map(fn ($t) => 'Wikipedia: '.$t)->all()]];
        }

        return ['key' => 'trends', 'title' => 'What people are watching', 'visual' => ['type' => 'list', 'heading' => 'Conversation and curiosity, not facts', 'items' => array_values($w[1])],
            'lines' => [$this->line('trends', $w[0])]];
    }

    /**
     * The trends segment from the model's groups, one source at a time: the source is named once, at the start of its group
     * (the owner heard "On Bluesky, …" before every item). Later sentences in a group that name it again lose that opening.
     */
    public static function groupsText(array $groups): string
    {
        $out = [];
        foreach ($groups as $g) {
            $src = trim((string) ($g['source'] ?? ''));
            $text = trim((string) ($g['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $sentences = preg_split('/(?<=[.!?])\s+/u', $text);
            foreach ($sentences as $k => &$sen) {
                if ($k > 0 && $src !== '') {
                    $q = preg_quote($src, '/');
                    $sen = preg_replace_callback('/^(also\s+)?(?:on|in|from|over on)\s+'.$q.'\s*,?\s*/iu', fn ($m) => ($m[1] ?? '') !== '' ? 'Also, ' : '', $sen);
                    $sen = preg_replace('/^(a|another) (story|link) (being|people are) shared (on '.$q.' )?is\s+/iu', 'Also shared: ', $sen);
                    $sen = mb_strtoupper(mb_substr($sen, 0, 1)).mb_substr($sen, 1);
                }
            }
            unset($sen);
            $out[] = implode(' ', $sentences);
        }

        return trim(implode(' ', $out));
    }

    /**
     * The Earth's weather at home: now, today or tonight, tomorrow, and any official warnings. The sky (the Sun, the
     * aurora, meteor showers, launches) is space weather's since 2026-11-30. Null when there is nothing to say.
     */
    private function weather(DashboardData $data, string $tz, \Carbon\CarbonInterface $now): ?array
    {
        $home = app(\App\Views\Pages::class)->home();
        $text = '';
        $days = [];
        if ($wx = $home['forecast'] ?? null) {
            $c = $wx['current'];
            $label = strtolower(\App\Support\WeatherCodes::label($c['code'] ?? 0));
            $text = sprintf('In %s right now it is %d degrees%s, %s.', $home['name'], round($c['temp']),
                abs($c['feels'] - $c['temp']) >= 2 ? sprintf(', feeling like %d', round($c['feels'])) : '', $label);
            $days = collect($wx['daily'] ?? [])->filter(fn ($d) => Carbon::createFromTimestamp($d['t'], $tz)->gte($now->copy()->startOfDay()))->take(3)->values();
            foreach ($days->take(2) as $i => $d) {
                $day = Carbon::createFromTimestamp($d['t'], $tz);
                $when = match (true) {
                    $day->isSameDay($now) => $now->hour < 15 ? 'Today' : 'Tonight',
                    $day->isSameDay($now->copy()->addDay()) => 'Tomorrow',
                    default => $day->format('l'),
                };
                if ($when === 'Tonight') {
                    $text .= sprintf(' Tonight, a low of %d.', round($d['min']));

                    continue;
                }
                $text .= sprintf(' %s, a high of %d and a low of %d%s.', $when, round($d['max']), round($d['min']),
                    ($d['rain'] ?? 0) >= 30 ? sprintf(', with %s %d percent chance of rain', preg_match('/^(8|11|18)/', (string) $d['rain']) ? 'an' : 'a', $d['rain']) : '');
            }
        }
        $warn = collect($data->warnings(Location::where('is_home', true)->value('id') ?? 0));
        if ($warn->isNotEmpty()) {
            $text .= ' There '.($warn->count() > 1 ? 'are '.$warn->count().' official warnings' : 'is an official warning').' for the area: '
                .$warn->take(2)->map(fn ($w) => $w['event_en'] ?? $w['event'] ?? 'a warning')->implode(' and ').'.';
        }
        if (trim($text) === '') {
            return null;
        }

        return ['key' => 'weather', 'title' => 'Weather', 'visual' => ['type' => 'weather', 'place' => $home['name'] ?? 'Home',
            'current' => $home['forecast']['current'] ?? null, 'days' => $days instanceof \Illuminate\Support\Collection ? $days->all() : [], 'tz' => $tz],
            'lines' => [$this->line('anchor', 'And now the weather.'), $this->line('weather', $this->intro('weather').trim($text))]];
    }

    /** Hazards the weather presenter mentions at most (hazardsLine). */
    private const HAZARDS = 2;

    /**
     * Hazards worth a word from the weather presenter though they are below the analysts' thresholds and no told story
     * covers them: every tropical system the Hurricane Center has active (any strength: name, wind, movement), a GDACS
     * orange or red alert of the last two days that no story is linked to, a volcano with new activity in the
     * Smithsonian's report of the last two days. At most HAZARDS of them, in that order; null when there are none.
     */
    private function hazardsLine(\Illuminate\Support\Collection $stories): ?array
    {
        $told = mb_strtolower($stories->filter()->map(fn ($s) => $s->title.' '.implode(' ', array_filter((array) ($s->known ?? []), 'is_string')))->implode(' '));
        $covered = fn (string $name) => trim($name) !== '' && preg_match('/(?<![\p{L}])'.preg_quote(mb_strtolower(trim($name)), '/').'(?![\p{L}])/u', $told);
        $found = [];   // [said, card item, pin|null], in order of priority
        $pin = fn (string $name, $lat, $lon) => is_numeric($lat) && is_numeric($lon) ? ['name' => $name, 'lat' => (float) $lat, 'lon' => (float) $lon] : null;
        $names = [];
        foreach (\App\Support\Tropics::active() as $s) {
            if ($covered($s['name'])) {
                continue;
            }
            $names[] = mb_strtolower($s['name']);
            $found[] = [sprintf('%s %s has winds of %d kilometres an hour%s', $s['class'], $s['name'], $s['kmh'],
                $s['dir'] !== null && $s['kmh_move'] ? sprintf(' and is moving %s at %d kilometres an hour', $s['dir'], $s['kmh_move']) : ''),
                "{$s['class']} {$s['name']} · {$s['kt']} kt".($s['dir'] !== null ? " · moving {$s['dir']}" : ''), $pin($s['name'], $s['lat'], $s['lon'])];
        }
        $gdacs = \App\Models\Event::where('kind', 'gdacs')->where('severity', '>=', 2)->where('occurred_at', '>=', now()->subDays(2))
            ->whereNotIn('id', \App\Models\StoryEvent::pluck('event_id'))->orderByDesc('severity')->orderByDesc('occurred_at')->limit(10)->get()
            ->reject(fn ($e) => ($e->data['type'] ?? '') === 'DR' || in_array(mb_strtolower((string) ($e->data['event_name'] ?? '')), $names, true)
                || $covered((string) ($e->data['event_name'] ?? '')))
            ->unique(fn ($e) => ($e->data['type'] ?? '').'|'.($e->data['country'] ?? $e->title));
        foreach ($gdacs as $e) {
            $level = ($e->data['alert_level'] ?? '') ?: ($e->severity >= 3 ? 'red' : 'orange');
            $what = strtolower((string) ($e->data['type_name'] ?? 'disaster'));
            $where = (string) ($e->data['country'] ?? '');
            $found[] = [sprintf('the disaster alert system GDACS has %s %s alert for %s %s%s', $level === 'orange' ? 'an' : 'a', $level,
                preg_match('/^[aeiou]/', $what) ? 'an' : 'a', $what, $where !== '' ? ' in '.$where : ''),
                'GDACS '.$level.': '.ucfirst($what).($where !== '' ? ' · '.$where : ''), $pin($where !== '' ? $where : $what, $e->latitude, $e->longitude)];
        }
        $volcanoes = \App\Models\Event::where('kind', 'volcano')->where('occurred_at', '>=', now()->subDays(2))->where('data->status', 'New Activity')
            ->orderByDesc('occurred_at')->limit(6)->get();
        foreach ($volcanoes as $e) {
            $name = trim(preg_replace('/:.*$/', '', (string) $e->title));   // "Etna (Italy): new activity"
            $bare = trim(preg_replace('/\s*\(.*$/', '', $name));
            if ($covered($bare)) {
                continue;
            }
            $found[] = ['the volcano '.(preg_match('/^(.+?)\s*\((.+)\)$/', $name, $m) ? "{$m[1]}, in {$m[2]}," : $name).' shows new activity',
                'Volcano: '.$name.' · new activity', $pin($bare, $e->latitude, $e->longitude)];
        }
        if (! $found) {
            return null;
        }
        $found = array_slice($found, 0, self::HAZARDS);
        $said = array_column($found, 0);
        $text = 'Also on the hazards map: '.(count($said) > 1 ? $said[0].'. And '.$said[1] : $said[0]).'.';
        $visuals = [['type' => 'list', 'heading' => 'Hazards to know about', 'items' => array_column($found, 1)]];
        if ($pins = array_values(array_filter(array_column($found, 2)))) {
            $visuals[] = ['type' => 'map', 'countries' => [], 'places' => array_column($pins, 'name'), 'title' => 'Hazards to know about', 'pins' => $pins];
        }

        return $this->line('weather', $text, 'Hazards to know about', $visuals, ['mood' => 'concerned', 'topics' => ['weather']]);
    }

    /**
     * Around the planet: the slow readings (El Niño, coral heat stress, CO2, Arctic ice) on their card, with the Earth and
     * systems note when it is fresh (else the readings in words, from data). Only when one of them has changed since they
     * last aired, or a week has passed (Support/Vitals); a hand-written edition's `earth` is always said.
     */
    private function planet(\Carbon\CarbonInterface $now): ?array
    {
        $v = \App\Models\Snapshot::get('planet', 'vitals')?->data ?? [];
        $given = $this->written['earth'] ?? null;
        if (! $given && ! \App\Support\Vitals::due($v, $now)) {
            return null;
        }
        $note = $given ?? \App\Models\Summary::where('kind', 'earth_note')->where('created_at', '>=', now()->subHours(8))->latest()->value('content');
        $text = $note ? 'Around the planet now. '.$note : self::vitalsText($v);
        if (! $text) {
            return null;
        }
        $this->vitalsAired = $v;

        return $this->line('weather', $text, 'Earth and systems',
            [['type' => 'vitals', 'enso' => $v['enso'] ?? null, 'coral' => isset($v['coral']) ? ['reef' => \App\Feeds\PlanetVitals::reef()] + $v['coral'] : null, 'co2' => $v['co2'] ?? null, 'ice' => $v['ice_north'] ?? null]]);
    }

    /** The vitals in words, from the readings alone (no model): what each is now. */
    public static function vitalsText(array $v): ?string
    {
        $p = [];
        if (isset($v['enso']['state'], $v['enso']['oni'])) {
            $p[] = $v['enso']['state'] === 'neutral' ? sprintf('The Pacific is neutral, neither El Niño nor La Niña, with the index at %s.', self::signedWords((float) $v['enso']['oni']))
                : sprintf('In the Pacific, a %s, with the index at %s.', $v['enso']['state'], self::signedWords((float) $v['enso']['oni']));
        }
        if (isset($v['coral']['alert'])) {
            $p[] = sprintf('On %s, coral heat stress is at %s.', \App\Feeds\PlanetVitals::reef(), strtolower((string) $v['coral']['alert']));
        }
        if (isset($v['co2']['ppm'])) {
            $p[] = sprintf('Carbon dioxide at Mauna Loa is %s parts per million%s.', number_format((float) $v['co2']['ppm'], 1),
                isset($v['co2']['change']) ? sprintf(', %s %s in a year', $v['co2']['change'] >= 0 ? 'up' : 'down', number_format(abs((float) $v['co2']['change']), 1)) : '');
        }
        if (isset($v['ice_north']['mkm2'], $v['ice_north']['anomaly'])) {
            $a = (float) $v['ice_north']['anomaly'];
            $p[] = sprintf('Arctic sea ice covers %s million square kilometres, %s %s the normal for the date.', number_format((float) $v['ice_north']['mkm2'], 2),
                number_format(abs($a), 2), $a < 0 ? 'below' : 'above');
        }

        return $p ? 'Around the planet now. '.implode(' ', $p) : null;
    }

    private static function signedWords(float $x): string
    {
        return ($x < 0 ? 'minus ' : ($x > 0 ? 'plus ' : '')).number_format(abs($x), 1);
    }

    /**
     * Space weather (since 2026-11-30 its own segment, presented by the space-weather analyst): the Sun and the magnetic
     * field (and any aurora at the owner's places), then the sky calendar (meteor showers, eclipses, the moon), then the rocket
     * launches of the coming week. One line, and one voice file, per thing shown. From data; null when there is nothing.
     */
    private function space(DashboardData $data, Narrator $narrator, string $tz, \Carbon\CarbonInterface $now): ?array
    {
        $lines = [];
        $s = $data->space();
        $parts = [];
        $tiles = [];
        $b = $s['bands'] ?? [];
        $sun = [];
        if (is_numeric($b['sunspots'] ?? null)) {
            $sun[] = sprintf('%d sunspots', $b['sunspots']);
            $tiles[] = ['label' => 'Sunspots', 'value' => (string) (int) $b['sunspots'], 'unit' => '', 'note' => ''];
        }
        if (is_numeric($b['solar_flux'] ?? null)) {
            $sun[] = sprintf('a solar flux of %d', $b['solar_flux']);
            $tiles[] = ['label' => 'Solar flux', 'value' => (string) (int) $b['solar_flux'], 'unit' => 'sfu', 'note' => ''];
        }
        if ($sun) {
            $flares = preg_match('/^([ABCMX])/i', (string) ($b['xray'] ?? ''), $m) ? strtoupper($m[1]) : null;
            $parts[] = 'On the Sun: '.implode(' and ', $sun).($flares ? sprintf('; flares are at %s level%s.', $flares,
                in_array($flares, ['M', 'X'], true) ? ', which is strong' : '') : '.');
            if ($flares) {
                $tiles[] = ['label' => 'X-ray flares', 'value' => (string) ($b['xray'] ?? $flares), 'unit' => '', 'note' => in_array($flares, ['M', 'X'], true) ? 'strong' : 'quiet', 'warn' => in_array($flares, ['M', 'X'], true)];
            }
        }
        $kp = collect($s['kp'] ?? [])->last();
        $peak = collect($s['kp_forecast'] ?? [])->max('kp');
        if ($kp) {
            $k = round((float) $kp['v']);
            $field = $k >= 5 ? sprintf('in a G%d geomagnetic storm', min(5, $k - 4)) : ($k >= 4 ? 'unsettled' : 'quiet');
            $parts[] = sprintf('Earth\'s magnetic field is %s, with a Kp index of %d%s.', $field, $k,
                $peak !== null && round((float) $peak) > $k ? sprintf(', and the forecast peaks at %d over the next three days', round((float) $peak)) : '');
            $tiles[] = ['label' => 'Kp index', 'value' => (string) $k, 'unit' => '', 'note' => $peak !== null ? 'forecast peak '.round((float) $peak) : '', 'warn' => $k >= 5];
        }
        // the extras, only when notable and at most SPACE_EXTRAS of them: NOAA radio-blackout and radiation alerts of the
        // last 12 hours, the predicted arrival time of a coronal mass ejection, the shortwave bands
        $extras = 0;
        if ($alert = self::radioAlerts($s['alerts'] ?? [])) {
            $parts[] = $alert['said'];
            foreach ($alert['tiles'] as $t) {
                $tiles[] = $t;
            }
            $extras++;
        }
        $arrive = collect($s['cmes']['arrivals'] ?? [])->filter(fn ($a) => $a['arrival'] >= time())->sortBy('arrival')->first();
        if ($arrive) {
            $at = \Carbon\Carbon::createFromTimestamp((int) $arrive['arrival'], $tz);
            $day = $at->isSameDay($now) ? 'today' : ($at->isSameDay($now->copy()->addDay()) ? 'tomorrow' : 'on '.$at->format('l'));
            // the time is an extra; the day is always said
            $time = $extras < self::SPACE_EXTRAS ? ', at around '.Narrator::time($at).' '.($at->hour < 5 || $at->hour >= 21 ? 'at night' : ($at->hour < 12 ? 'in the morning'
                : ($at->hour < 18 ? 'in the afternoon' : 'in the evening'))).' our time' : '';
            $extras += $time !== '' ? 1 : 0;
            $parts[] = 'A cloud of solar material is forecast to reach Earth '.$day.$time.'.';
            $tiles[] = ['label' => 'CME arrival', 'value' => $at->format('D H:i'), 'unit' => '', 'note' => 'forecast, our time', 'warn' => true];
        }
        $aurora = collect($s['aurora'] ?? [])->filter(fn ($a) => $a['chance'] >= 10)->take(3);
        if ($aurora->isNotEmpty()) {
            $parts[] = 'The chance of seeing the northern lights tonight: '.$aurora->map(fn ($a) => $a['chance'].' percent at '.$a['place'])->implode(', ').'.';
        }
        if ($extras < self::SPACE_EXTRAS && ($ham = self::bandsSaid($b['bands'] ?? []))) {
            $parts[] = $ham['said'];
            $tiles[] = $ham['tile'];
        }
        if ($parts) {
            // the board holds six: the plain readings give way to the warnings
            foreach (['Solar flux', 'Sunspots'] as $drop) {
                if (count($tiles) > 6) {
                    $tiles = array_values(array_filter($tiles, fn ($t) => $t['label'] !== $drop));
                }
            }
            $lines[] = $this->line('space', implode(' ', $parts), 'The Sun and the magnetic field',
                [['type' => 'tiles', 'heading' => 'Space weather now', 'tiles' => $tiles ?: [['label' => 'Kp index', 'value' => '–', 'unit' => '', 'note' => '']]]], ['mood' => 'curious']);
        }
        // the sky calendar: meteor showers, eclipses, the seasons, the moon (no holidays: the opening has those)
        if ($sky = $narrator->skyEvents($tz)) {
            $lines[] = $this->line('space', $sky['text'], 'Coming up in the sky', [['type' => 'list', 'heading' => 'Coming up in the sky', 'items' => $sky['items']]], ['mood' => 'curious']);
        }
        if ($l = $this->launches($data, $tz, $now)) {
            $lines[] = $l;
        }
        if (! $lines) {
            return null;
        }

        return ['key' => 'space', 'title' => 'Space weather', 'lines' => $lines];
    }

    /** Space weather's extras said at most in one edition (radio alerts, a CME's arrival time, the shortwave bands). */
    private const SPACE_EXTRAS = 2;

    /**
     * NOAA's radio-blackout (R) and solar radiation storm (S) alerts of the last 12 hours, when notable: R2 or more, or
     * any S. One sentence and a tile per scale; null when there is none.
     */
    public static function radioAlerts(array $alerts): ?array
    {
        $max = ['R' => 0, 'S' => 0];
        foreach ($alerts as $a) {
            if (Carbon::parse($a['at'])->lt(now()->subHours(12))) {
                continue;
            }
            preg_match_all('/\b([RS])([1-5])\b/', ($a['message'] ?? '').' '.($a['title'] ?? ''), $m, PREG_SET_ORDER);
            foreach ($m as [, $scale, $n]) {
                $max[$scale] = max($max[$scale], (int) $n);
            }
        }
        $words = [1 => 'minor', 2 => 'moderate', 3 => 'strong', 4 => 'severe', 5 => 'extreme'];
        $said = [];
        $tiles = [];
        if ($max['R'] >= 2) {
            $said[] = "a radio blackout at R{$max['R']}, which is {$words[$max['R']]}";
            $tiles[] = ['label' => 'Radio blackout', 'value' => 'R'.$max['R'], 'unit' => '', 'note' => $words[$max['R']], 'warn' => true];
        }
        if ($max['S'] >= 1) {
            $said[] = "a solar radiation storm at S{$max['S']}, which is {$words[$max['S']]}";
            $tiles[] = ['label' => 'Radiation storm', 'value' => 'S'.$max['S'], 'unit' => '', 'note' => $words[$max['S']], 'warn' => true];
        }
        if (! $said) {
            return null;
        }

        return ['said' => 'In the last twelve hours, NOAA has warned of '.implode(', and ', $said).'.', 'tiles' => $tiles];
    }

    /**
     * The shortwave bands (HamQSL), when notable: the high bands (12 and 10 metres) good by day, or three bands or more
     * poor by day. One sentence and a tile; null on an ordinary day.
     */
    public static function bandsSaid(array $bands): ?array
    {
        $day = collect($bands)->map(fn ($b) => strtolower((string) ($b['day'] ?? '')));
        if (($day['12m-10m'] ?? '') === 'good') {
            return ['said' => 'For radio amateurs, the high shortwave bands, twelve and ten metres, are good by day.',
                'tile' => ['label' => 'Shortwave', 'value' => 'Open', 'unit' => '', 'note' => '12–10 m good by day', 'warn' => false]];
        }
        if ($day->filter(fn ($v) => $v === 'poor')->count() >= 3) {
            return ['said' => 'For radio amateurs, shortwave conditions are poor on most bands by day.',
                'tile' => ['label' => 'Shortwave', 'value' => 'Poor', 'unit' => '', 'note' => 'most bands by day', 'warn' => true]];
        }

        return null;
    }

    /** The rocket launches of the coming week (Launch Library), soonest first, at most three, said in home time. */
    private function launches(DashboardData $data, string $tz, \Carbon\CarbonInterface $now): ?array
    {
        $soon = collect($data->launches(12))->filter(function ($l) use ($now) {
            $t = isset($l['net']) ? \Carbon\Carbon::parse($l['net']) : null;

            return $t && $t->gte($now->copy()->subHour()) && $t->lte($now->copy()->addDays(7));
        })->sortBy('net')->take(3)->values();
        if ($soon->isEmpty()) {
            return null;
        }
        $said = $soon->map(function ($l) use ($tz, $now) {
            $t = \Carbon\Carbon::parse($l['net'])->tz($tz);
            $day = $t->isSameDay($now) ? 'today' : ($t->isSameDay($now->copy()->addDay()) ? 'tomorrow' : 'on '.$t->format('l'));
            $part = $t->hour < 5 || $t->hour >= 21 ? 'at night' : ($t->hour < 12 ? 'in the morning' : ($t->hour < 18 ? 'in the afternoon' : 'in the evening'));
            [$rocket, $mission] = self::launchNames($l);
            $from = trim(explode(',', (string) ($l['location'] ?? ''))[0]);
            $sure = in_array($l['status'] ?? null, ['Go', 'TBC'], true) ? '' : 'no earlier than ';

            return trim(($l['provider'] ?? null ? $l['provider'].'\'s ' : '').$rocket.($mission ? ' with '.$mission : '').', '.$sure.$day.' at '.Narrator::time($t).' '.$part.' our time'
                .($from !== '' ? ', from '.$from : ''));
        });
        $text = ($soon->count() > 1 ? 'Rocket launches this week: ' : 'One rocket launch this week: ').$said->implode('; ').'.';
        $pins = $soon->filter(fn ($l) => isset($l['latitude'], $l['longitude']))->map(fn ($l) => ['name' => trim(explode(',', (string) ($l['location'] ?? $l['pad'] ?? ''))[0]),
            'lat' => $l['latitude'], 'lon' => $l['longitude']])->unique('name')->values()->all();
        $visuals = [['type' => 'list', 'heading' => 'Rocket launches · the next 7 days', 'items' => $soon->map(function ($l) use ($tz) {
            [$rocket, $mission] = self::launchNames($l);

            return \Carbon\Carbon::parse($l['net'])->tz($tz)->format('D j M, H:i').' · '.$rocket.($mission ? ': '.$mission : '').(($l['provider'] ?? null) ? ' — '.$l['provider'] : '');
        })->all()]];
        if ($pins) {
            $visuals[] = ['type' => 'map', 'countries' => [], 'places' => array_column($pins, 'name'), 'title' => 'Rocket launches', 'pins' => $pins];
        }

        return $this->line('space', $text, 'Rocket launches', $visuals, ['mood' => 'excited', 'topics' => ['space']]);
    }

    /** [rocket, mission] from a launch: "Falcon 9 Block 5 | Starlink Group 10-5" → ["Falcon 9 Block 5", "Starlink Group 10-5"]. */
    private static function launchNames(array $l): array
    {
        $parts = array_map('trim', explode('|', (string) ($l['name'] ?? '')));

        $mission = $l['mission'] ?? $parts[1] ?? null;
        // the launch library writes "Unknown Payload" (or "TBD") when a mission is secret or not announced: say nothing
        if ($mission !== null && preg_match('/^(unknown( payload)?|tbd|tba|n\/a)$/i', trim($mission))) {
            $mission = null;
        }

        return [$l['rocket'] ?? $parts[0] ?? 'a rocket', $mission];
    }

    /**
     * The cyber report's data line (the owner: "a quiet day with one outage still has substance"): the past day's service
     * outages and internet disruptions, ransomware claims, the week's data breaches and newly exploited flaws, with the
     * counts and the notable items, from data. A quiet day is said in one line, but only when no cyber story is told
     * and the feeds have ever reported anything (no data at all: nothing).
     */
    private function cyberReport(DashboardData $data, bool $stories): ?array
    {
        $day = now()->subDay();
        $week = now()->subDays(7);
        $ev = fn (string $kind, $since) => \App\Models\Event::where('kind', $kind)->where('occurred_at', '>=', $since);
        $outages = $ev('outage', $day)->orderByDesc('severity')->get();
        // internet disruptions as the cyber page counts them (DashboardData::cyber): measured, not BGP alone, half an hour or more
        $internet = $ev('internet_outage', $day)->where('data->datasource', '!=', 'bgp')->where('data->hours', '>=', 0.5)->orderByDesc('occurred_at')->limit(12)->get()
            ->map(fn ($e) => ['title' => $e->title, 'data' => $e->data ?? []])->unique(fn ($e) => $e['data']['country'] ?? $e['title'])->values();
        $ransom = $ev('ransomware', $day)->get();
        $breaches = $ev('breach', $week)->orderByDesc('magnitude')->get();
        $kev = $ev('kev', $week)->orderByDesc('occurred_at')->get();
        $counts = ['Service outages' => $outages->unique(fn ($e) => $e->data['provider'] ?? $e->title)->count(), 'Internet disruptions' => $internet->count(),
            'Ransomware claims' => $ransom->count(), 'Data breaches · 7 days' => $breaches->count(), 'Exploited flaws · 7 days' => $kev->count()];
        $parts = [];
        $items = [];
        if ($counts['Service outages']) {
            $worst = $outages->unique(fn ($e) => $e->data['provider'] ?? $e->title)->take(2);
            $names = $worst->map(fn ($e) => $e->data['provider'] ?? strtok($e->title, ':'))->values();
            $parts[] = sprintf('%s logged %s in the past day%s.', $counts['Service outages'] === 1 ? 'One service\'s status page' : ucfirst(Narrator::words(min(59, $counts['Service outages']))).' services\' status pages',
                $counts['Service outages'] === 1 ? 'a problem' : 'problems', $names->isNotEmpty() ? ($counts['Service outages'] === 1 ? ': '.$names[0] : ', among them '.$names->implode(' and ')) : '');
            foreach ($worst as $e) {
                $items[] = 'Outage: '.$e->title;
            }
        }
        if ($counts['Internet disruptions']) {
            $where = $internet->take(3)->map(fn ($e) => $e['data']['country'] ?? preg_replace('/^Internet disruption: /', '', $e['title']))->values();
            $hours = $internet->max(fn ($e) => (float) ($e['data']['hours'] ?? 0));
            $parts[] = 'The internet was disrupted in '.(count($where) > 1 ? $where->slice(0, -1)->implode(', ').' and '.$where->last() : $where->first())
                .($hours >= 1 ? sprintf(', for up to %s hours.', Narrator::words(min(59, (int) round($hours)))) : '.');
            foreach ($where->take(2) as $w) {
                $items[] = 'Internet: '.$w;
            }
        }
        if ($counts['Ransomware claims']) {
            $top = $ransom->groupBy(fn ($e) => $e->data['group'] ?? strtok($e->title, ' '))->sortByDesc(fn ($g) => $g->count())->keys()->first();
            $parts[] = sprintf('Ransomware gangs claimed %s %s in the past day%s; these are their own claims, not confirmed attacks.', $ransom->count() === 1 ? 'one' : $ransom->count(),
                $ransom->count() === 1 ? 'victim' : 'victims', $top && $ransom->count() > 1 ? ', the most active '.ucfirst((string) $top) : '');
        }
        if ($counts['Data breaches · 7 days']) {
            $big = $breaches->first();
            $name = preg_replace('/^Data breach: | \(.*\)$/', '', (string) $big->title);
            $parts[] = sprintf('%s this week, the largest at %s%s.', $breaches->count() === 1 ? 'One data breach came to light' : ucfirst(Narrator::words(min(59, $breaches->count()))).' data breaches came to light',
                $name, $big->magnitude ? sprintf(', %s accounts', number_format((float) $big->magnitude)) : '');
            $items[] = 'Breach: '.$name;
        }
        if ($counts['Exploited flaws · 7 days']) {
            $what = $kev->take(2)->map(fn ($e) => preg_replace('/^Actively exploited: | \(CVE-[\d-]+\)$/', '', (string) $e->title))->values();
            $parts[] = sprintf('And the US cyber agency CISA added %s to its list of flaws being exploited right now, among them %s.',
                $kev->count() === 1 ? 'one' : $kev->count(), $what->count() > 1 ? $what->implode(' and ') : $what->first());
            foreach ($what as $w) {
                $items[] = 'Exploited: '.$w;
            }
        }
        if (! $parts) {
            $ever = \App\Models\Event::whereIn('kind', ['outage', 'internet_outage', 'ransomware', 'breach', 'kev'])->exists();
            if ($stories || ! $ever) {
                return null;
            }
            $parts[] = 'A quiet day online: no service or internet outages, no new ransomware claims, and nothing new on the list of exploited flaws.';
        }
        $tiles = collect($counts)->map(fn ($n, $label) => ['label' => $label, 'value' => (string) $n, 'unit' => '', 'note' => '', 'warn' => false])->values()->all();
        $visuals = [['type' => 'tiles', 'heading' => 'Online · the past day', 'tiles' => $tiles]];
        if ($items) {
            $visuals[] = ['type' => 'list', 'heading' => 'Notable', 'items' => array_slice($items, 0, 5)];
        }

        return $this->line('cyber', implode(' ', $parts), 'The day online', $visuals, ['topics' => ['technology'], 'kicker' => 'Cyber report · the past day']);
    }

    /**
     * The facts of a story for its writer, by outlet and taken in turn from each (so one outlet's article cannot fill the
     * list), with the outlets that carried it. the owner: "each episode seems to lean into one or two trending sources".
     */
    private function evidenceByOutlet(Story $s): string
    {
        $byOutlet = $s->facts()->where('tier', '!=', 'data')->orderByDesc('id')->limit(40)->get()->groupBy(fn ($f) => $f->source_name ?: 'unnamed');
        $picked = [];
        for ($round = 0; count($picked) < 10 && $round < 6; $round++) {
            $any = false;
            foreach ($byOutlet as $outlet => $facts) {
                if (isset($facts[$round]) && count($picked) < 10) {
                    $picked[] = '- '.$facts[$round]->line();
                    $any = true;
                }
            }
            if (! $any) {
                break;
            }
        }
        $b = $this->breadth[$s->id] ?? $s->breadth();
        $out = $picked ? "FACTS BY OUTLET (taken in turn from each outlet):\n".implode("\n", $picked) : '';
        if ($b['count'] >= 2) {
            $out .= ($out ? "\n" : '').'OUTLETS REPORTING IT: '.implode(', ', array_slice($b['outlets'], 0, 12)).($b['echo'] ? " (and picked up by {$b['echo']} aggregator entries)" : '');
        }

        return $out;
    }
}
