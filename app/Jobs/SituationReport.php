<?php

namespace App\Jobs;

use App\Jobs\Middleware\Fresh;
use App\Models\Headline;
use App\Models\Location;
use App\Models\LogEntry;
use App\Models\Snapshot;
use App\Models\Story;
use App\Models\StoryItem;
use App\Models\Summary;
use App\Services\Analyst;
use App\Services\DashboardData;
use App\Services\SignalDetector;
use App\Services\Stories;
use App\Support\Activity;
use App\Support\Gazetteer;
use App\Support\Headlines;
use App\Support\Topics;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;

/**
 * The situation report (Qwen 3.5 9B), every 30 minutes (every 10 until 2026-11-29). It keeps a list of ITEMS, each with
 * a key, a bullet of text, when it was first seen and until when it stays current:
 *
 *   1. Carry over items from the previous report that are still current:
 *        - conditions (market moves, Kp storm, active storm, gusts, bad air, kite wind…)
 *          stay while SignalDetector still sees them, with fresh numbers;
 *        - events (a quake, an alert, a major headline) stay until they expire.
 *   2. New findings from SignalDetector (plain code, thresholds in config).
 *   3. New headlines (world outlets + aggregators + local news, near-duplicates merged): the model
 *      picks the important/breaking/unusual ones from a numbered list (JSON output).
 *   4. The model writes one bullet per NEW item. Carried items keep their text.
 *
 * Code decides what is current, not the model: given its previous report as text,
 * a small model copies stale items, so it only ever writes up new ones.
 */
class SituationReport implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 21600;   // no second copy while one waits (the lock lifts when it runs); 6 h at most   // runs every 10 minutes

    /** Findings that describe an ongoing condition: current while the detector still sees them. */
    private const CONDITIONS = ['market', 'vix', 'kp', 'storm', 'gust', 'temp', 'aqi', 'kite', 'mil', 'fng', 'outage', 'internet', 'infocon', 'odds', 'warn'];

    /** Feeds whose findings describe ATTENTION (what people bet on / look up), not reported events. */
    private const ATTENTION_FEEDS = ['prediction markets', 'wikipedia attention', 'search trends', 'bluesky'];

    /** How long an event-type item stays "still current", in hours. */
    private const EVENT_HOURS = ['quake' => 6, 'gdacs' => 12, 'swpc' => 6, 'launch' => 3, 'btcmove' => 3,
        'quakespike' => 3, 'thunder' => 2, 'news' => 8, 'kev' => 12, 'breach' => 12, 'ransom' => 6, 'wiki' => 12, 'search' => 6, 'travel' => 24, 'claim' => 12, 'bsky' => 6];

    private const MAX_ONGOING = 8;

    public function __construct()
    {
        $this->onQueue('llm');
    }

    /** Waits at most 15 min in line; skipped while the analyst is unreachable. See Middleware\Fresh. */
    public function middleware(): array
    {
        return [new Fresh(15, false)];
    }

    public function handle(Analyst $llm): void
    {
        Activity::start('llm', 'Situation check', 'looking for unusual signals');
        $__summary = null;
        try {
            $last = Summary::latestOf('situation');
            $since = $last ? $last->created_at->max(now()->subHours(3)) : now()->subHour();
            $detector = new SignalDetector($since);
            $findings = $detector->detect();
            $stillTrue = $detector->stillTrue();
            $seconds = 0;
            $r = [];

            // --- 1. new items from the detector -----------------------------------------------
            $new = collect($findings)->map(fn ($f) => [
                'key' => $f['key'], 'feed' => $f['feed'], 'level' => $f['level'], 'fact' => $f['text'],
            ] + $this->classify($f));

            // --- 2. new headlines: let the model pick the major ones ---------------------------
            // World outlets + Upstract (a wide aggregator: catches what our own feeds miss) + home's local news.
            // at most $perSource from each outlet, so busy feeds can't drown out the others (every region gets heard)
            // a new headline about an OLD event: tell the model when the event began (from its story's happened date)
            $began = [];
            $ids = Headline::where('created_at', '>=', $since)->pluck('id');
            $storyOf = StoryItem::where('item_type', 'headline')->whereIn('item_id', $ids)->pluck('story_id', 'item_id');
            $happened = Story::whereIn('id', $storyOf->unique())->whereNotNull('happened_on')->pluck('happened_on', 'id');
            foreach ($storyOf as $hid => $sid) {
                $d = isset($happened[$sid]) ? Carbon::parse($happened[$sid]) : null;
                if ($d && $d->lt(now()->subHours(36)->startOfDay())) {
                    $began[$hid] = ' [continuing: began '.$d->format('D M j').']';
                }
            }
            $localName = \App\Support\Home::local();   // home's local news, labelled "[Lisbon] …"
            $localTag = "[{$localName}] ";
            $storyOfTitle = [];
            $titles = function (string $category, int $limit, string $prefix = '', int $perSource = 99) use ($since, $began, $storyOf, &$storyOfTitle, $localTag) {
                return Headline::where('created_at', '>=', $since)
                    ->whereIn('source_key', DashboardData::sourcesIn($category))->orderByDesc('published_at')->limit(400)->get()
                    ->groupBy('source_key')->flatMap(fn ($g) => $g->take($perSource))->sortByDesc('published_at')->take($limit)
                // local papers also print world news: only items about home's country get the local label
                    ->map(function ($h) use ($prefix, $began, &$storyOfTitle, $storyOf, $localTag) {
                        $t = ($prefix === $localTag && \App\Support\Home::country() && array_diff(Gazetteer::countries($h->englishTitle()), [\App\Support\Home::country()]) ? '' : $prefix).$h->englishTitle().($began[$h->id] ?? '');
                        $storyOfTitle[$h->englishTitle()] = $storyOf[$h->id] ?? null;   // which story each headline belongs to

                        return $t;
                    });
            };
            // aggregators are signal, not reporting: instead of their headlines, say what is SPREADING on them
            $all = $titles('news', 60, '', 4)->concat($this->echoLines())
                ->concat($titles('cyber', 15, '[Cyber] '))->concat($titles('local', 20, $localTag))
                ->concat($titles('official', 15, '[Official] '));
            // ★ = matches the reader's topics of interest: listed first so they are never cut, and need a lower bar
            $starred = $all->filter(fn ($h) => Topics::matches($h))->map(fn ($h) => '★ '.$h);
            $headlines = $this->dedupeSimilar($starred->concat($all->reject(fn ($h) => Topics::matches($h))));
            $previous = $this->previousItems($last);
            if ($headlines->isNotEmpty()) {
                Activity::step('llm', "reading {$headlines->count()} new headlines", 0.3);
                [$major, $s] = $this->triage($llm, $headlines);   // [{title, importance, category}]
                $seconds += $s;
                foreach ($major as $m) {
                    $h = $m['title'];
                    // the same story told again (by another outlet, or already listed as still current)
                    if ($previous->contains(fn ($it) => $this->similar($it['fact'] ?? $it['text'], $h))
                        || $new->contains(fn ($it) => $this->similar($it['fact'], $h))) {
                        continue;
                    }
                    $local = str_starts_with($h, $localTag);
                    $plain = trim(preg_replace('/^(★ )?(\[('.preg_quote($localName, '/').'|Cyber|Official)\] )?|\s*\[continuing: began [^\]]*\]$/u', '', $h));
                    $storyId = $storyOfTitle[$plain] ?? null;
                    $new->push(['story_id' => $storyId, 'key' => 'news:'.substr(sha1($h), 0, 12), 'feed' => $local ? $localName : (str_starts_with($h, '[Cyber]') ? 'cyber' : 'news'),
                        'level' => $m['importance'] === 'critical' ? 'major' : 'notable', 'fact' => $h,
                        'severity' => ['critical' => 3, 'high' => 2, 'medium' => 1][$m['importance']] ?? 1,
                        'category' => $local && in_array($m['category'], ['local', 'other', 'politics']) ? 'local'
                            : (['economy' => 'markets_down', 'other' => 'news'][$m['category']] ?? $m['category'])]);
                }
            }

            // --- 3. carry over what is still current ------------------------------------------
            $newKeys = $new->pluck('key')->all();
            // a new development on a story replaces what was said about that story before ("about to" → "happened")
            $newStories = $new->pluck('story_id')->filter()->all();
            $ongoing = $previous
                ->reject(fn ($it) => in_array($it['key'], $newKeys))            // replaced by a newer version
                ->reject(fn ($it) => $newStories && in_array($it['story_id'] ?? $this->storyFor($it), $newStories))
                ->filter(fn ($it) => $this->stillCurrent($it, $stillTrue))
                ->map(function ($it) use ($stillTrue) {
                    // conditions get today's numbers (written by code, so they stay accurate)
                    if (isset($stillTrue[$it['key']])) {
                        $it['text'] = $stillTrue[$it['key']]['text'];
                    }
                    $it['new'] = false;
                    if (! isset($it['category'])) {   // items from before categories existed
                        $it += $this->classify(['key' => $it['key'], 'level' => $it['level'], 'text' => $it['text']]);
                    }

                    return $it;
                })
                // what to keep when there are too many: major first, then home's local news, then by severity
                // reported news before automatic data alerts of the same level, then home news, severity, and newer first
                ->sortByDesc(fn ($it) => ($it['level'] === 'major') * 1000 + str_starts_with($it['key'], 'news:') * 100
                    + (($it['feed'] ?? '') === $localName) * 50 + ($it['severity'] ?? 1) * 10 + (strtotime($it['first_seen'] ?? 'now') / 1e9))
                ->take(self::MAX_ONGOING)->values();

            // --- 4. the model writes one bullet per NEW item ----------------------------------
            $written = collect();
            if ($new->isNotEmpty()) {
                Activity::step('llm', "writing {$new->count()} new item".($new->count() === 1 ? '' : 's'), 0.7);
                [$texts, $r] = $this->write($llm, $new);
                $seconds += $r['seconds'];
                $written = $new->values()->map(fn ($it, $i) => $it + [
                    'text' => $texts[$i]['sentence'] ?? $it['fact'], 'headline' => $texts[$i]['headline'] ?? $it['fact'],
                    'first_seen' => now()->toIso8601String(),
                    'expires' => $this->expiry($it)->toIso8601String(), 'new' => true,
                ]);
            }

            $items = $written->sortByDesc(fn ($it) => $it['level'] === 'major')->values()->concat($ongoing)->values();
            $quiet = $items->isEmpty();
            $__summary = sprintf('%d new · %d still current · %d headlines read', $written->count(), $ongoing->count(), $headlines->count());
            Summary::create([
                'kind' => 'situation', 'model' => $llm->lastModel ?? 'none', 'seconds' => $seconds,
                'content' => $this->asText($items, $since),
                'input_hash' => hash('sha256', json_encode($items)),
                'tokens_in' => $r['tokens_in'] ?? null, 'tokens_out' => $r['tokens_out'] ?? null,
                'meta' => ['since' => $since->toIso8601String(), 'quiet' => $quiet, 'items' => $items->all(),
                    'new_count' => $written->count(), 'findings' => $findings, 'headline_count' => $headlines->count(),
                    'llm_called' => $headlines->isNotEmpty() || $new->isNotEmpty()],
            ]);

            // --- 4b. an important development on a known story: rewrite that story now, whatever the gear
            $developed = $written->filter(fn ($it) => ($it['story_id'] ?? null) && ($it['severity'] ?? 1) >= 2)->pluck('story_id')->unique()->values();
            foreach ($developed as $sid) {
                Story::whereKey($sid)->update(['written_at' => null, 'developed_at' => now()]);
            }
            if ($developed->isNotEmpty()) {
                WriteStories::dispatch($developed->all())->onQueue('llm');   // the quick queue: next in line
            }

            // --- 5. the situation log (second kiosk): one pithy line per new thing + routine updates
            if (LogEntry::count() === 0) {
                // first run: seed the log with what is already current
                foreach ($ongoing as $it) {
                    $c = $this->classify(['key' => $it['key'], 'level' => $it['level'], 'text' => $it['text']]);
                    LogEntry::add('item:'.$it['key'], $c['category'], $c['severity'], $it['headline'] ?? $it['text'], null, null, 'Qwen · '.$it['feed']);
                }
            }
            foreach ($written as $it) {
                LogEntry::add('item:'.$it['key'], $it['category'], $it['severity'], $it['headline'], $it['text'],
                    null, $it['feed'] === $localName ? "{$localName} news · Qwen" : 'Qwen · '.$it['feed']);
            }
            $this->routineLog();
        } finally {
            Activity::finish('llm', $__summary);
        }
    }

    /**
     * Routine (grey) entries written by code, once an hour each, taking turns so they don't arrive
     * together: home weather in the first third of the hour, HF bands in the second, markets in the last.
     */
    private function routineLog(): void
    {
        $third = intdiv(now()->minute, 20);
        $home = Location::where('is_home', true)->first();
        $w = $home ? Snapshot::get('weather', 'loc_'.$home->id)?->data : null;
        if ($w && $third === 0) {
            $c = $w['current'];
            $dirs = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];
            $next = collect($w['hourly'])->take(12);
            LogEntry::add('weather:'.now()->format('YmdH'), 'weather', 0,
                sprintf('%s %d°C, wind %s %d kt', $home->name, round($c['temp']), $dirs[round($c['dir'] / 45) % 8], round($c['wind'])),
                sprintf('Next 12 h: %d–%d°C, wind up to %d kt, gusts %d kt, rain chance up to %d%%.',
                    $next->min('temp'), $next->max('temp'), $next->max('wind'), $next->max('gust'), $next->max('rain')),
                $home->name, 'weather');
        }
        $b = Snapshot::get('hamqsl', 'current')?->data;
        if ($b && $third === 1) {
            $good = collect($b['bands'])->filter(fn ($v) => $v['day'] === 'Good')->keys()->implode(', ');
            LogEntry::add('bands:'.$b['updated'], 'space', 0,
                sprintf('HF bands: %s good · SFI %d · K %d', $good ?: 'none', $b['solar_flux'], $b['k_index']),
                sprintf('Geomagnetic field %s, noise %s, solar wind %d km/s.',
                    str_replace('vr ', 'very ', strtolower($b['geomag_field'])), $b['signal_noise'], $b['solar_wind']),
                null, 'HamQSL');
        }
        $q = collect(Snapshot::get('markets', 'quotes')?->data ?? [])->keyBy('symbol');
        if ($third === 2 && $q->has('^GSPC') && $q['^GSPC']['at'] > now()->subMinutes(90)->timestamp) {   // only while markets trade
            $fmt = fn ($s, $label) => isset($q[$s]) && $q[$s]['change_pct'] !== null ? sprintf('%s %+.1f%%', $label, $q[$s]['change_pct']) : null;
            LogEntry::add('markets:'.now()->format('YmdH'), ($q['^GSPC']['change_pct'] ?? 0) < 0 ? 'markets_down' : 'markets_up', 0,
                implode(' · ', array_filter([$fmt('^GSPC', 'S&P'), $fmt('^IXIC', 'Nasdaq'), $fmt('BTC-USD', 'BTC'), $fmt('CL=F', 'Oil')])),
                null, null, 'markets');
        }
    }

    /** @return array{0: Collection<int,array{title:string,importance:string,category:string}>, 1: float} picks + seconds */
    private function triage(Analyst $llm, Collection $headlines): array
    {
        $pick = $llm->ask('situation.triage',
            'You triage news headlines for a personal world-monitoring dashboard. The reader only wants to know what is '
            .'IMPORTANT, BREAKING or UNUSUAL in the world right now. Return the numbers of headlines that qualify, e.g. '
            .'a war starting or sharply escalating, an attack on a country or across a border, a disaster with many deaths, '
            .'a head of state dying or being ousted, a coup, a market crash, a major terror attack, a major infrastructure or '
            .'internet outage, a dangerous outbreak, a nuclear incident, something genuinely surprising of global significance. '
            .'NOT wanted: trending or viral stories, memes, celebrities, entertainment, sports, product launches, business '
            .'deals, opinion and analysis, court rulings, protests, single crimes, policy debates. '
            .'Items marked ['.\App\Support\Home::local().'] are local news for the reader\'s home: for those, important means it affects daily life '
            .'there (hurricane or storm, flooding, power or water outage, road or airport closure, serious crime wave, '
            .'public-health alert). Items marked [Cyber] are security news: pick only major incidents (an attack disrupting '
            .'hospitals, governments, infrastructure or a big company\'s services; a huge breach; a critical flaw being '
            .'mass-exploited), or a MAJOR new security product or service (from a big vendor or a government, e.g. a national cyber service or a new platform from Microsoft, Google, CrowdStrike); never minor product updates, advice, research write-ups or arrests. '
            .'Items marked [Official] are statements by governments, the UN or the WHO (what they announced, not independent '
            .'reporting): pick only consequential ones (sanctions, emergencies, new disease outbreaks, major orders or treaties), '
            .'never ceremonies, observances, visits or routine statements. '
            .'Headlines marked ★ match the reader\'s TOPICS OF INTEREST ('.Topics::promptLine().'): for those, "medium" importance '
            .'is enough to pick them, unless they are trivial. '
            .'Lines marked [Echo] or [Aggregators only] are NOT reports: they say how much something is spreading on news aggregators. '
            .'Pick an [Echo] line only if that story is important and not already covered by a headline in the list; pick an [Aggregators only] '
            .'line only if it looks like a significant event that outlets may not have reported yet (it will be treated as unconfirmed). '
            .'Headlines marked [continuing: began …] are new reports about an event that began days ago: pick one only if it '
            .'reports an important NEW development (an escalation, an end, a big new number), never just more coverage of the same event. '
            .'If several headlines are the same story, pick only one. For each pick give its importance '
            .'(critical = war, mass casualties, catastrophe; high = serious; medium = worth knowing) and a category. '
            .'Most hours, the answer is an empty list.',
            $headlines->map(fn ($h, $i) => ($i + 1).'. '.$h)->implode("\n"), 220,
            ['type' => 'object', 'required' => ['picks'], 'properties' => ['picks' => ['type' => 'array', 'maxItems' => 5,
                'items' => ['type' => 'object', 'required' => ['n', 'importance', 'category'], 'properties' => [
                    'n' => ['type' => 'integer'],
                    // critical: people dying / war / disaster on a large scale; high: serious; medium: worth knowing
                    'importance' => ['type' => 'string', 'enum' => ['critical', 'high', 'medium']],
                    'category' => ['type' => 'string', 'enum' => ['conflict', 'terror', 'disaster', 'storm', 'flood', 'fire',
                        'earthquake', 'politics', 'economy', 'health', 'outage', 'cyber', 'space', 'local', 'other']],
                ]]]]]);
        $picks = collect(json_decode($pick['content'], true)['picks'] ?? [])
            ->map(fn ($p) => isset($headlines[$p['n'] - 1]) ? ['title' => $headlines[$p['n'] - 1]] + $p : null)
            ->filter()->unique('title')->values();

        return [$picks, $pick['seconds']];
    }

    private function write(Analyst $llm, Collection $new): array
    {
        $list = $new->values()->map(fn ($it, $i) => ($i + 1).". [{$it['level']}] "
            .(in_array($it['feed'], self::ATTENTION_FEEDS) ? 'ATTENTION (not a reported fact) — ' : '')."{$it['feed']}: {$it['fact']}")->implode("\n");
        $r = $llm->ask('situation.write',
            'You write entries for the hourly situation report of a personal world-monitoring dashboard. For EACH numbered item '
            .'write (1) a pithy headline of at most 10 words, like a news ticker, with the key number and place; and (2) one clear, '
            .'factual sentence (max 30 words) with the details. Return them in the same order, one per item. '
            .'Resurfaced claims are unverified: say a claim "is circulating again" and how long it had been quiet, never state it as fact. '
            .'Official warnings and announcements: say who issued them ("The US Weather Service warns…", "The WHO reports…"). '
            .'Items marked ATTENTION describe what people bet on or look up, not events that happened: phrase them that way '
            .'("Prediction markets now give…", "Searches for … spiked", "Many people are reading about…"). '
            .'An item marked [Echo] is a story spreading on aggregators: say it is widely shared, with what the story is. An item marked '
            .'[Aggregators only] is NOT confirmed by outlets: write "Reports circulating on aggregators say …", never as fact. '
            .'An item marked [continuing: began …] is a development in an older event: write it as such ("…, the latest in …", "now …"), '
            .'not as if the event just started. '
            .'Do not add anything that is not in the item.',
            'Now: '.now('UTC')->format('D H:i')." UTC.\n\n".$list, 90 * $new->count(),
            ['type' => 'object', 'required' => ['items'], 'properties' => ['items' => ['type' => 'array',
                'minItems' => $new->count(), 'maxItems' => $new->count(),
                'items' => ['type' => 'object', 'required' => ['headline', 'sentence'],
                    'properties' => ['headline' => ['type' => 'string'], 'sentence' => ['type' => 'string']]]]]]);

        return [json_decode($r['content'], true)['items'] ?? [], $r];
    }

    /** Icon category + severity (0 routine … 3 critical) for a detector finding. */
    private function classify(array $f): array
    {
        $prefix = explode(':', $f['key'])[0];
        $major = $f['level'] === 'major';
        $text = strtolower($f['text']);
        $f['value'] ??= str_contains($text, ' down ') ? -1 : 1;   // older items don't carry the number

        return match ($prefix) {
            'quake' => ['category' => str_contains($text, 'tsunami') ? 'tsunami' : 'earthquake', 'severity' => $major ? 3 : 2],
            'quakespike' => ['category' => 'earthquake', 'severity' => 1],
            'gdacs' => ['category' => match (true) {
                str_contains($text, 'cyclone') => 'storm', str_contains($text, 'flood') => 'flood',
                str_contains($text, 'volcan') => 'volcano', str_contains($text, 'fire') => 'fire',
                str_contains($text, 'tsunami') => 'tsunami', str_contains($text, 'earthquake') => 'earthquake',
                default => 'disaster'
            }, 'severity' => $major ? 3 : 2],
            'storm' => ['category' => 'storm', 'severity' => $major ? 3 : 2],
            'kp', 'swpc' => ['category' => 'space', 'severity' => $major ? 2 : 1],
            'market' => ['category' => ($f['value'] ?? 0) < 0 ? 'markets_down' : 'markets_up',
                'severity' => ($f['value'] ?? 0) <= -5 ? 3 : ($major ? 2 : 1)],
            'vix' => ['category' => 'markets_down', 'severity' => $major ? 2 : 1],
            'btcmove', 'fng' => ['category' => 'crypto', 'severity' => $major ? 2 : 1],
            'gust', 'temp', 'thunder' => ['category' => 'weather', 'severity' => $major ? 3 : 2],
            'kite' => ['category' => 'kite', 'severity' => 1],
            'aqi' => ['category' => 'air', 'severity' => $major ? 3 : 2],
            'mil' => ['category' => 'aircraft', 'severity' => 1],
            'launch' => ['category' => 'launch', 'severity' => 0],
            'outage' => ['category' => 'outage', 'severity' => max(1, min(3, (int) ($f['value'] ?? 1)))],
            'internet' => ['category' => 'internet', 'severity' => 2],
            'kev' => ['category' => 'cyber', 'severity' => (int) ($f['value'] ?? 1) >= 2 ? 2 : 1],
            'infocon' => ['category' => 'cyber', 'severity' => max(1, (int) ($f['value'] ?? 1))],
            'breach' => ['category' => 'cyber', 'severity' => ($f['value'] ?? 0) >= 50_000_000 ? 3 : 2],
            'ransom' => ['category' => 'cyber', 'severity' => 1],
            'odds' => ['category' => 'odds', 'severity' => $major ? 2 : 1],
            'wiki', 'search', 'bsky' => ['category' => 'attention', 'severity' => 1],
            'warn' => ['category' => str_contains($text, 'tsunami') ? 'tsunami' : 'warning', 'severity' => $major ? 3 : 2],
            'travel' => ['category' => 'travel', 'severity' => $major ? 2 : 1],
            'claim' => ['category' => 'claim', 'severity' => 1],
            default => ['category' => 'news', 'severity' => $major ? 2 : 1],
        };
    }

    private function dedupeSimilar(Collection $titles): Collection
    {
        return Headlines::dedupe($titles);
    }

    private function similar(string $a, string $b): bool
    {
        return Headlines::similar($a, $b);
    }

    /** Items of the previous report. Reports from before items existed only have findings: use those. */
    private function previousItems(?Summary $last): Collection
    {
        if (! $last) {
            return collect();
        }
        if (isset($last->meta['items'])) {
            return collect($last->meta['items']);
        }

        // older reports: gather their findings from the last 24 h (newest first, one per key)
        return Summary::where('kind', 'situation')->where('created_at', '>=', now()->subDay())->latest()->get()
            ->flatMap(fn ($rep) => collect($rep->meta['findings'] ?? [])->map(fn ($f) => [
                'key' => $f['key'], 'feed' => $f['feed'], 'level' => $f['level'], 'fact' => $f['text'], 'text' => $f['text'],
                'first_seen' => $rep->created_at->toIso8601String(),
                'expires' => $this->expiry(['key' => $f['key'], 'level' => $f['level']])->toIso8601String(),
            ]))
            ->unique('key')->values();
    }

    /**
     * What is spreading on aggregators (Upstract, Google News searches), as a few lines instead of 40 headlines:
     *  [Echo] a story with many aggregator entries in the last 3 hours;
     *  [Aggregators only] an UNCONFIRMED story (3+ similar aggregator entries, no outlet yet): possibly breaking before our outlets report it.
     */
    private function echoLines(): Collection
    {
        $lines = Story::live()->whereNotNull('confirmed_at')->where('echo_recent', '>=', 3)->orderByDesc('echo_recent')->limit(6)->get()
            ->map(fn ($s) => "[Echo] {$s->title} — {$s->echo_recent} aggregator entries in 3 h ({$s->sources} outlets reporting)");
        // what only aggregators talk about: the unconfirmed stories (grouped by the story builder)
        $talk = Stories::unconfirmed(5)->map(fn ($s) => "[Aggregators only] {$s->title} ({$s->echo} entries, not yet in our outlets' reporting)");

        return $lines->concat($talk);
    }

    /** The live story an item is about (for items saved before items carried their story): 2+ shared words with its title. */
    private function storyFor(array $it): ?int
    {
        static $stories = null;
        $stories ??= Stories::top(40, 0)->map(fn ($s) => ['id' => $s->id,
            'w' => Stories::words($s->title.' '.implode(' ', array_slice($s->known ?? [], 0, 2)))]);
        $mine = Stories::words(($it['headline'] ?? '').' '.($it['text'] ?? ''));
        $best = $stories->map(fn ($s) => [$s['id'], count(array_intersect_key($mine, $s['w']))])->sortByDesc(1)->first();

        return $best && $best[1] >= 3 ? $best[0] : null;
    }

    private function stillCurrent(array $it, array $stillTrue): bool
    {
        if (now()->greaterThan($it['expires'] ?? now()->subMinute())) {
            return false;
        }
        $prefix = explode(':', $it['key'])[0];

        // a condition is current only while the detector still sees it
        return in_array($prefix, self::CONDITIONS) ? isset($stillTrue[$it['key']]) : true;
    }

    private function expiry(array $it)
    {
        $prefix = explode(':', $it['key'])[0];
        if (in_array($prefix, self::CONDITIONS)) {
            return now()->addDay();                              // until the condition ends (max a day)
        }
        $hours = self::EVENT_HOURS[$prefix] ?? 6;
        if ($prefix === 'quake' && $it['level'] === 'major') {
            $hours = 24;
        }

        return now()->addHours($hours);
    }

    /** Plain-text version (Reports page, API, older views). */
    private function asText(Collection $items, $since): string
    {
        $new = $items->where('new', true);
        $old = $items->where('new', false);
        $out = [];
        $out[] = $new->isEmpty() ? 'No new developments since '.$since->copy()->utc()->format('H:i').' UTC.' : 'New:';
        foreach ($new as $it) {
            $out[] = '- '.$it['text'];
        }
        if ($old->isNotEmpty()) {
            $out[] = 'Still current:';
            foreach ($old as $it) {
                $out[] = '- '.$it['text'].' (since '.\Illuminate\Support\Carbon::parse($it['first_seen'])->utc()->format('H:i').' UTC)';
            }
        }
        if ($items->isEmpty()) {
            return 'All quiet: nothing notable since '.$since->copy()->utc()->format('H:i').' UTC.';
        }

        return implode("\n", $out);
    }
}
