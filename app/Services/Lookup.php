<?php

namespace App\Services;

use App\Models\Broadcast;
use App\Models\DailyDigest;
use App\Models\Location;
use App\Models\Snapshot;
use App\Models\Story;
use App\Models\Summary;
use App\Support\Sports;
use App\Support\Spots;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Looking things up for Archon on Discord. The model cannot reach the database, and must not: it first says what it
 * needs to answer (plan), in a fixed vocabulary, and the newsroom runs those fixed, read-only lookups (run) and adds
 * what they find to its briefing. Nothing it writes is ever run as a query: search phrases are cut into words and
 * matched with LIKE by the same code the Ask page uses; the kinds are an enumeration.
 *
 * What may be looked up is public news data. The weather names the places the owner follows, so it is for the owner's own
 * people only (`full`).
 */
class Lookup
{
    /** Characters of looked-up text added to a briefing (about 1.2k tokens). */
    public const MAX = 5000;

    /**
     * The catalogue: every kind of local record the model may ask for, with the words it is told it by. To let it reach
     * another record, add a line here, a method of the same name that returns its text, and (if a message should
     * bring it up without her asking) a pattern in TRIGGERS.
     */
    public const CATALOGUE = [
        'markets' => 'Bitcoin (price, network fees, backlog, block height), stock indexes, oil, gold, currencies, fear and greed',
        'weather' => 'current weather at the places Archon follows',
        'edition' => 'what the latest news edition said, part by part',
        'claims' => 'unverified claims in circulation, with first and last seen',
        'summary' => 'the latest written overviews of the world situation and of the day',
        'launches' => 'upcoming rocket launches: rocket, mission, time, place',
        'hazards' => 'earthquakes, tropical storms and hurricanes, volcanic eruptions, wildfires, severe storms and disaster alerts, measured, biggest first',
        'space' => 'the Sun and near space now: solar activity, flares, solar wind, geomagnetic storms, aurora chances, asteroids passing, shortwave radio conditions, where the space station is',
        'trending' => 'what people are reading: most-read Wikipedia articles and the top of Hacker News',
        'cyber' => 'computer security: the internet threat level and vulnerabilities being exploited now',
        'conditions' => 'outdoor conditions at the spots Archon follows: snow at the ski areas (new, on the ground, coming), surf, sea for diving',
        'watches' => 'early-warning watches Archon has open now (quakes, storms, sea, air, space, supply) and the ones that ended recently',
        'planet' => 'the planet\'s vitals: El Niño or La Niña, coral heat stress, carbon dioxide, Arctic and Antarctic sea ice',
        'sky' => 'the sky calendar: eclipses, meteor showers, full and new moons, solstices and equinoxes, public holidays',
        'supply' => 'supply chains: ships through the chokepoints (Hormuz, Suez, Panama…), fuel prices, the world food price index',
    ];

    public const KINDS = ['markets', 'weather', 'edition', 'claims', 'summary', 'launches', 'hazards', 'space', 'trending', 'cyber', 'conditions',
        'watches', 'planet', 'sky', 'supply'];

    /** Words in a message that bring a record up without asking the model (plain text: lower case, no accents). */
    private const TRIGGERS = [
        'launches' => 'rockets?|launch(es|ed|ing)?|liftoff|lift-off|spacex|starship|falcon|artemis|sls|soyuz|ariane|rocket lab|blue origin|new glenn|long march',
        'hazards' => 'earthquakes?|quakes?|tremors?|tsunamis?|hurricanes?|cyclones?|typhoons?|volcano(es)?|eruptions?|seismic|tropical (storms?|depressions?)|wildfires?|bushfires?',
        'space' => 'solar (flares?|storms?|activity|wind|cycle)|sunspots?|geomagnetic|auroras?|northern lights|coronal|cme|asteroids?|space weather|kp index|space station|iss',
        'cyber' => 'cve|zero-day|0-day|ransomware|vulnerabilit(y|ies)|exploit(s|ed)?',
        'conditions' => 'snow report|ski(ing)? conditions|powder|surf (report|conditions|forecast)|swell',
        'markets' => 'mempool|bitcoin (network|fees?)|block height|fear (and|&) greed',
        'watches' => 'early[- ]warnings?|open watch(es)?|any watch(es)?',
        'planet' => 'el nino|la nina|enso|sea ice|coral (bleaching|heat)|carbon dioxide|co2|mauna loa',
        'sky' => 'eclipses?|meteor showers?|meteors|full moon|new moon|moon phases?|solstice|equinox',
        'supply' => 'chokepoints?|strait of hormuz|suez canal|panama canal|bab el-mandeb|shipping lanes?|food prices?|food price index|fuel prices?|gas prices?|gasolina',
    ];

    private const PLANNER = <<<'TXT'
You prepare an answer for Archon, an assistant that answers questions about the news and about itself. Archon already has: its own state, what it is producing, the titles of today's top stories and a few headlines matching the question's own words. You decide what ELSE should be looked up in {newsroom}'s local records before answering. You do not answer the question.

Reply with JSON only:
- "search": up to 3 short search phrases (2 to 4 key words each, in English) for news stories the question is about. Think of the names a headline would use (people, places, organisations, the thing itself), not the words of the question. No filler such as "latest", "news", "today", "price", "update", and no years. Empty if the question is not about news.
- "data": the local records the question needs, by name, else empty:
%s
A town or city named in the question is looked up by itself (weather, local news, warnings): no need to ask for it.

Greetings, thanks, small talk and questions about Archon itself need nothing: {"search": [], "data": []}.
TXT;

    /** Words a planner adds that match everything and mean nothing. */
    private const FILLER = ['latest', 'news', 'update', 'updates', 'development', 'developments', 'price', 'prices', 'market', 'markets', 'cap', 'data',
        'results', 'statistics', 'conflict', 'situation', 'report', 'reports', 'current', 'recent', 'new', 'live', 'status', 'info', 'information', 'story', 'stories'];

    public function __construct(private Analyst $analyst, private AskContext $ask, private DashboardData $data) {}

    /**
     * What the model says should be looked up: ['search' => string[], 'data' => string[]]. Never throws: a planner that
     * fails or rambles means nothing is looked up, and the question is answered from the briefing as before.
     */
    public function plan(string $conversation): array
    {
        $none = ['search' => [], 'data' => []];
        try {
            $catalogue = collect(self::CATALOGUE)->map(fn ($d, $k) => "  \"{$k}\" ({$d})")->implode(",\n").'.';
            $r = $this->analyst->ask('ask', sprintf(str_replace('{newsroom}', (string) config('newsroom.name'), self::PLANNER), $catalogue), $conversation, 140, ['type' => 'object', 'required' => ['search', 'data'], 'properties' => [
                'search' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 3],
                'data' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::KINDS], 'maxItems' => 4],
            ]], 0.1);
            $text = preg_replace('/<think>.*?<\/think>/s', '', (string) ($r['content'] ?? ''));
            $j = json_decode(preg_match('/\{.*\}/s', $text, $m) ? $m[0] : '', true);
        } catch (Throwable $e) {
            logger()->warning('lookup: no plan: '.$e->getMessage());

            return $none;
        }
        if (! is_array($j)) {
            logger()->warning('lookup: the plan was not JSON: '.Str::limit((string) ($r['content'] ?? ''), 200));

            return $none;
        }

        return [
            'search' => collect((array) ($j['search'] ?? []))->filter(fn ($s) => is_string($s))->map(fn ($s) => Str::limit(trim($s), 60, ''))
                ->filter()->unique()->take(3)->values()->all(),
            'data' => collect((array) ($j['data'] ?? []))->filter(fn ($k) => in_array($k, self::KINDS, true))->unique()->take(4)->values()->all(),
        ];
    }

    /** The text of what a plan finds, for the end of the briefing ('' when it finds nothing). */
    public function run(array $plan, string $question, string $audience = 'full'): string
    {
        $parts = [];
        $phrases = collect($plan['search'] ?? []);
        if ($phrases->isNotEmpty()) {
            $parts[] = $this->stories($phrases);
            $parts[] = $this->headlines($phrases);
        }
        foreach ($plan['data'] ?? [] as $kind) {
            $parts[] = match ($kind) {
                'markets' => $this->markets(),
                'weather' => $audience === 'full' ? $this->weather($question.' '.$phrases->implode(' ')) : '',
                'edition' => $this->edition($phrases),
                'claims' => $this->claims($phrases->isNotEmpty() ? $phrases : collect([$question])),
                'summary' => $this->summary(),
                'launches' => $this->launches(),
                'hazards' => $this->hazards(),
                'space' => $this->space(),
                'trending' => $this->trending(),
                'cyber' => $this->cyber(),
                'conditions' => $this->conditions(),
                'watches' => $this->watches($audience === 'full'),
                'planet' => $this->planet($audience === 'full'),
                'sky' => $this->sky($audience === 'full'),
                'supply' => $this->supply($audience === 'full'),
                default => '',
            };
        }
        foreach ($plan['places'] ?? [] as $id) {
            array_unshift($parts, $this->place((int) $id, $audience === 'full'));
        }
        $parts = array_values(array_filter($parts));
        if (! $parts) {
            return '';
        }
        // "no story matches" is worth saying only when nothing else was found: beside real findings it reads as "I know nothing"
        $real = array_values(array_filter($parts, fn ($p) => ! str_starts_with($p, 'STORIES: none')));
        $parts = $real ?: $parts;
        $out = 'LOOKED UP FOR THIS QUESTION (from '.config('newsroom.name')."'s own records, just now)\nAnswer from this first: give the facts and figures it holds that bear on what was said, "
            ."plainly, without describing yourself or your status. Say you do not know only about what is not here.\n\n".implode("\n\n", $parts);

        return mb_strlen($out) > self::MAX ? mb_substr($out, 0, self::MAX - 1).'…' : $out;
    }

    /**
     * What a message calls for by itself, without asking the model: a place the newsroom follows that it names, and the
     * launch list when it talks of rockets. ['data' => string[], 'places' => int[]]; also what lets Archon chime in.
     */
    public function auto(string $text): array
    {
        // "Stephen's Pass" is "Stephens Pass": apostrophes are dropped on both sides
        $plain = self::bare($text);
        $places = Location::where('is_active', true)->get()->filter(fn (Location $l) => collect($l->newsNames())
            ->contains(fn ($n) => mb_strlen($n) >= 4 && self::has($plain, self::bare($n))))->take(2)->pluck('id')->all();
        $data = collect(self::TRIGGERS)->filter(fn ($words) => preg_match('/(?<![\p{L}])('.$words.')(?![\p{L}])/u', $plain))->keys()->all();

        return ['data' => $data, 'places' => array_values($places)];
    }

    /**
     * Whether an unasked remark is about news it holds: a headline of the last week sharing two of its words (one, if
     * it has only one). A single common word in common ("world", "where") is chance, and not worth a chime.
     */
    public function relevant(string $text): bool
    {
        $words = $this->words(collect([$text]));
        if ($words->isEmpty()) {
            return false;
        }
        $need = min(2, $words->count());

        if ($this->storiesWith($words, $need)->isNotEmpty()) {
            return true;
        }

        return collect(explode("\n", $this->ask->matching($words->implode(' '), 30)))
            ->contains(fn ($l) => str_starts_with($l, '- ') && ! Sports::is($l)
                && $words->filter(fn ($w) => self::has(AskContext::plain(Str::after($l, ': ')), $w))->count() >= $need);
    }

    /** Plain text without apostrophes, for matching names as people type them. */
    private static function bare(string $s): string
    {
        return preg_replace('/[\'’`]/u', '', AskContext::plain($s));
    }

    /** One spot's outdoor conditions in a line ('' when it has none): snow, surf, the sea for diving. */
    private static function spot(?array $d): string
    {
        if (! $d || ($d['at'] ?? 0) < time() - 12 * 3600) {
            return '';
        }
        $out = [];
        if ($sn = $d['snow'] ?? null) {
            $out[] = sprintf('snow: %s cm new in the last 24 hours, %s cm on the ground, %s cm forecast in the next 3 days, %s°C', round((float) ($sn['past24'] ?? 0), 1),
                round(100 * (float) ($sn['depth'] ?? 0)), round((float) ($sn['next72'] ?? 0), 1), isset($sn['temp']) ? round((float) $sn['temp']) : '?');
        }
        if (in_array('surf', $d['sports'] ?? [], true) && ($r = Spots::surf($d))) {
            $out[] = 'surf: '.Str::after($r['said'], $d['name'].' ');
        }
        if (in_array('dive', $d['sports'] ?? [], true) && ($r = Spots::dive($d))) {
            $out[] = 'diving: '.Str::after($r['said'], "'s ");
        }
        $kt = collect($d['wind'] ?? [])->take(6)->avg('kt');
        if ($out && $kt !== null) {
            $out[] = 'wind about '.round($kt).' knots';
        }

        return implode('; ', $out);
    }

    /** Conditions at every spot followed for a sport. */
    private function conditions(): string
    {
        $rows = collect(Spots::all())->map(fn ($d) => ($l = self::spot($d)) ? '- '.$d['name'].': '.$l.'.' : null)->filter()->take(30);

        return $rows->isEmpty() ? 'CONDITIONS: none held right now.' : "CONDITIONS AT THE SPOTS (forecast model data, not a resort's own report)\n".$rows->implode("\n");
    }

    /** A plan with what the message calls for by itself added to it. */
    public function with(array $plan, array $auto): array
    {
        return ['search' => $plan['search'] ?? [], 'data' => array_values(array_unique([...($plan['data'] ?? []), ...$auto['data']])),
            'places' => $auto['places']];
    }

    /** One followed place that was named: weather, forecast, warnings, what is near, and the news naming it. */
    private function place(int $id, bool $full): string
    {
        $p = $this->data->place($id);
        if (! $p) {
            return '';
        }
        $c = $p['place'];
        $out = 'PLACE: '.$c['name'].', '.implode(', ', array_filter([$c['region'] ?? null, $c['country'] ?? null])).($full && $c['is_home'] ? ' (home)' : '')
            .'. Local time '.now($c['timezone'] ?? 'UTC')->format('H:i').'.';
        if ($w = $p['forecast']['current'] ?? null) {
            $out .= sprintf("\n- Now: %s°C (feels %s), humidity %s%%, wind %s km/h.", round((float) $w['temp']), round((float) ($w['feels'] ?? $w['temp'])), $w['humidity'] ?? '?', round((float) ($w['wind'] ?? 0)));
        }
        $days = collect($p['forecast']['daily'] ?? [])->take(4)->map(fn ($d) => sprintf('%s %s to %s°C, %s%% chance of rain or snow', now($c['timezone'] ?? 'UTC')->setTimestamp((int) $d['t'])->format('D'),
            round((float) ($d['min'] ?? 0)), round((float) ($d['max'] ?? 0)), $d['rain'] ?? '?'));
        if ($days->isNotEmpty()) {
            $out .= "\n- Forecast: ".$days->implode('; ').'.';
        }
        if ($spot = self::spot(Snapshot::get('spots', 'loc_'.$id)?->data)) {
            $out .= "\n- Conditions (forecast model data, not the resort's own report): ".$spot.'.';
        }
        if (isset($p['around']['air']['aqi']['v'])) {
            $out .= "\n- Air quality index: ".$p['around']['air']['aqi']['v'].'.';
        }
        $warn = collect($p['warnings'] ?? [])->take(3)->map(fn ($w) => Str::limit((string) ($w['title'] ?? $w['event'] ?? json_encode($w)), 140));
        $out .= "\n- Official warnings: ".($warn->isNotEmpty() ? $warn->implode('; ') : 'none').'.';
        $near = collect($p['nearby'] ?? [])->take(3)->map(fn ($e) => Str::limit((string) ($e['title'] ?? ''), 100).' ('.$e['km'].' km away)');
        if ($near->isNotEmpty()) {
            $out .= "\n- Nearby in the last week: ".$near->implode('; ').'.';
        }
        $stories = collect($p['stories']['naming'] ?? [])->reject(fn ($s) => Sports::is((string) $s['title']))->take(3)
            ->map(fn ($s) => '  - '.Str::limit((string) $s['title'], 120).(($s['lead'] ?? null) ? ': '.Str::limit((string) $s['lead'], 160) : ''));
        $news = collect($p['news'] ?? [])->reject(fn ($n) => Sports::is((string) $n['title']))->take(5)
            ->map(fn ($n) => '  - '.Str::limit((string) $n['title'], 130).' ('.$n['source'].', '.substr((string) $n['at'], 0, 10).')');
        $out .= "\n- News naming it in the last 7 days: ".($stories->isEmpty() && $news->isEmpty()
            ? 'none. (It is a place I watch; I have its weather and conditions, but no outlet I read has written about it this week.)'
            : "\n".$stories->concat($news)->implode("\n"));
        // the places batch (Support/Happenings), for the owner's audience: what is going on there, compactly
        if ($full && ($h = $p['happenings'] ?? null)) {
            if ($h['travel'] ?? null) {
                $out .= "\n- Airport ({$h['travel']['airport']}, FAA): ".$h['travel']['text'];
            }
            if ($hol = $h['holiday'] ?? null) {
                $out .= "\n- Public holiday soon: {$hol['name']}, ".Carbon::parse($hol['date'])->format('l j M').'.';
            }
            if ($h['events'] ?? []) {
                $out .= "\n- Coming up (recurring events from Wikidata and the Wikivoyage guide; months are usual, not confirmed): "
                    .collect($h['events'])->take(4)->map(fn ($e) => $e['name'].' ('.($e['date'] ? Carbon::parse($e['date'])->format('j M') : $e['when_short']).')')->implode('; ').'.';
            }
            $local = collect($h['headlines'] ?? [])->reject(fn ($n) => Sports::is((string) $n['title']))->take(3)
                ->map(fn ($n) => '  - '.Str::limit((string) $n['title'], 130).' ('.($n['outlet'] ?: $n['source']).', '.substr((string) $n['at'], 0, 10).')');
            if ($local->isNotEmpty()) {
                $out .= "\n- Local news (its own news search and Wikipedia's Current events; signals, not checked):\n".$local->implode("\n");
            }
            if ($g = $h['guide'] ?? null) {
                $out .= "\n- What the Wikivoyage travel guide says happens there (a guide's description, not news): ".Str::limit((string) $g['text'], 240);
            }
        }

        return $out;
    }

    /** Earthquakes, storms and disasters of the last day, the worst first. */
    private function hazards(): string
    {
        $rows = collect($this->data->hazards(24, 1, 40))->sortByDesc(fn ($e) => [(int) ($e['severity'] ?? 0), (float) ($e['magnitude'] ?? 0)])->take(10)
            ->map(fn ($e) => sprintf('- [%s] %s (%s UTC)', $e['kind'] ?? '?', Str::limit((string) ($e['title'] ?? ''), 140), Carbon::parse($e['at'])->utc()->format('j M H:i')));

        $loose = $this->unreported();

        return ($rows->isEmpty() ? 'HAZARDS: nothing notable measured in the last 24 hours.'
            : "HAZARDS (measured, last 24 hours, the biggest first: USGS earthquakes, storms, disaster alerts)\n".$rows->implode("\n"))
            .(($more = $this->natural()) ? "\n".$more : '')
            .($loose ? "\n".$loose : '');
    }

    /**
     * The hazards below the earthquake list: every tropical system the Hurricane Center has active (depressions and
     * tropical storms too), new volcanic activity (the Smithsonian's weekly report) and the US volcanoes at an elevated
     * alert level, and NASA EONET's severe storms and wildfires of the last three days.
     */
    private function natural(): string
    {
        $out = [];
        $storms = collect(\App\Support\Tropics::active())->take(5)->map(fn ($s) => sprintf('- %s %s: winds %d kt (%d km/h)%s%s.', $s['class'], $s['name'], $s['kt'], $s['kmh'],
            $s['pressure'] ? ", pressure {$s['pressure']} mb" : '', $s['dir'] !== null && $s['mph'] !== null ? ", moving {$s['dir']} at {$s['mph']} mph ({$s['kmh_move']} km/h)" : ''));
        if ($storms->isNotEmpty()) {
            $out[] = "TROPICAL SYSTEMS ACTIVE NOW (NOAA National Hurricane Center; every strength)\n".$storms->implode("\n");
        }
        $at = fn ($e) => $e->occurred_at->utc()->format('j M');
        $volc = \App\Models\Event::where('kind', 'volcano')->where('occurred_at', '>=', now()->subDays(8))->orderByDesc('severity')->orderByDesc('occurred_at')->limit(5)->get()
            ->map(fn ($e) => '- '.$e->title.' (reported '.$at($e).')'.(($e->data['summary'] ?? null) ? ': '.Str::limit((string) $e->data['summary'], 160) : ''));
        $elevated = collect(Snapshot::get('volcanoes', 'us_elevated')?->data ?? [])->take(6)
            ->map(fn ($v) => ($v['name'] ?? '?').' ('.strtolower((string) ($v['alert'] ?? '?')).', aviation code '.strtolower((string) ($v['color'] ?? '?')).')');
        if ($volc->isNotEmpty() || $elevated->isNotEmpty()) {
            $out[] = "VOLCANOES (Smithsonian/USGS weekly report: new and ongoing activity)\n".$volc->implode("\n")
                .($elevated->isNotEmpty() ? ($volc->isNotEmpty() ? "\n" : '').'- US volcanoes at an elevated alert level (USGS): '.$elevated->implode('; ').'.' : '');
        }
        $eonet = \App\Models\Event::where('occurred_at', '>=', now()->subDays(3))
            ->where(fn ($q) => $q->where('kind', 'fire')->orWhere(fn ($q) => $q->where('kind', 'eonet')->where('data->category_id', 'severeStorms')))
            ->orderByRaw("kind = 'eonet' desc")->orderByDesc('magnitude')->orderByDesc('occurred_at')->limit(6)->get()
            ->map(fn ($e) => '- ['.($e->kind === 'fire' ? 'wildfire' : 'severe storm').'] '.Str::limit((string) $e->title, 110)
                .($e->magnitude ? ' ('.round((float) $e->magnitude).' '.($e->data['magnitude_unit'] ?? '').')' : '').' (last update '.$at($e).')');
        if ($eonet->isNotEmpty()) {
            $out[] = "NATURAL EVENTS (NASA EONET, last 3 days: severe storms and wildfires)\n".$eonet->implode("\n");
        }

        return implode("\n", $out);
    }

    /**
     * Significant measured events (Services\DataFacts: by exposure, not size alone) that no story is about yet: the
     * measurement is all there is, and the answer can say so.
     */
    private function unreported(): string
    {
        try {
            $df = app(DataFacts::class);
            $rows = $df->significant(24)
                ->reject(fn ($x) => \App\Models\StoryEvent::whereIn('event_id', [$x['event']->id, ...$x['dupes']])->exists())
                ->take(3)->map(fn ($x) => '- '.Str::limit(implode(' ', array_slice($df->facts($x['event']), 0, 4)), 300));
        } catch (Throwable $e) {
            logger()->warning('lookup: unreported events: '.$e->getMessage());

            return '';
        }

        return $rows->isEmpty() ? '' : "MEASURED, NO COVERAGE YET (significant by who and what is near it; no outlet's story about it yet)\n".$rows->implode("\n");
    }

    /** The Sun and near space, as measured now. */
    private function space(): string
    {
        $s = $this->data->space();
        $out = [];
        if ($b = $s['bands'] ?? null) {
            $out[] = sprintf('- The Sun: %s sunspots, solar flux %s, X-ray level %s, solar wind %s km/s; geomagnetic field %s.', $b['sunspots'] ?? '?', $b['solar_flux'] ?? '?',
                $b['xray'] ?? '?', isset($b['solar_wind']) ? round((float) $b['solar_wind']) : '?', strtolower((string) ($b['geomag_field'] ?? '?')));
            if ($b['bands'] ?? null) {
                $out[] = '- Shortwave radio: '.collect($b['bands'])->map(fn ($v, $k) => "{$k} ".strtolower($v['day'] ?? '?').' by day, '.strtolower($v['night'] ?? '?').' by night')->implode('; ').'.';
            }
        }
        if ($kp = collect($s['kp'] ?? [])->last()) {
            $peak = collect($s['kp_forecast'] ?? [])->max('kp');
            $out[] = '- Planetary Kp index now '.round((float) $kp['v'], 1).' (5 or more is a geomagnetic storm)'.($peak !== null ? '; forecast peak in the coming days '.round((float) $peak, 1) : '').'.';
        }
        foreach (collect($s['alerts'] ?? [])->take(3) as $a) {
            $out[] = '- Space weather notice ('.Carbon::parse($a['at'])->utc()->format('j M').'): '.Str::limit((string) $a['title'], 120);
        }
        foreach (collect($s['cmes']['cmes'] ?? [])->take(2) as $c) {
            $out[] = sprintf('- Coronal mass ejection seen %s UTC, %s km/s.', str_replace(['T', 'Z'], [' ', ''], (string) ($c['at'] ?? '?')), $c['speed'] ?? '?');
        }
        if ($s['cmes'] ?? null) {
            $arrivals = collect($s['cmes']['arrivals'] ?? []);
            $out[] = '- Ejections expected to reach Earth: '.($arrivals->isEmpty() ? 'none forecast.'
                : $arrivals->take(2)->map(fn ($a) => Carbon::createFromTimestamp((int) $a['arrival'])->utc()->format('j M H:i').' UTC')->implode(', ').'.');
        }
        if ($s['aurora'] ?? null) {
            $out[] = '- Aurora chance tonight: '.collect($s['aurora'])->take(5)->map(fn ($a) => $a['place'].' '.$a['chance'].'%')->implode(', ').'.';
        }
        $rocks = collect($s['small']['close'] ?? [])->filter(fn ($r) => ($r['at'] ?? 0) >= now()->getTimestamp())->sortBy('at')->take(3);
        if ($rocks->isNotEmpty()) {
            $out[] = '- Asteroids passing: '.$rocks->map(fn ($r) => sprintf('%s on %s at %s lunar distances, about %s m across', $r['name'],
                Carbon::createFromTimestamp((int) $r['at'])->utc()->format('j M'), $r['ld'], $r['size_m'] ?? '?'))->implode('; ').'.';
        }
        if ($iss = $this->data->iss()['current'] ?? null) {
            $out[] = sprintf('- The space station is over %.1f°, %.1f° at %s km.', $iss['lat'], $iss['lon'], round((float) $iss['alt_km']));
        }

        return $out ? "THE SUN AND NEAR SPACE (measured; NOAA, NASA)\n".implode("\n", $out) : 'SPACE: nothing held right now.';
    }

    private function trending(): string
    {
        $t = $this->data->trending();
        $wiki = collect($t['wikipedia']['articles'] ?? [])->reject(fn ($a) => Sports::is((string) $a['title']))->take(8)
            ->map(fn ($a) => $a['title'].' ('.number_format((int) $a['views']).' views'.(($a['ratio'] ?? 0) >= 5 ? ', '.round((float) $a['ratio']).' times its usual' : '').')');
        $hn = collect($t['hackernews'] ?? [])->take(8)->map(fn ($h) => '  - '.Str::limit((string) $h['title'], 110).' ('.($h['score'] ?? 0).' points)');
        $out = [];
        if ($wiki->isNotEmpty()) {
            $out[] = 'MOST READ ON WIKIPEDIA ('.($t['wikipedia']['date'] ?? '?').'; interest, NOT fact): '.$wiki->implode('; ').'.';
        }
        if ($hn->isNotEmpty()) {
            $out[] = "TOP OF HACKER NEWS (technology readers)\n".$hn->implode("\n");
        }

        return implode("\n", $out);
    }

    private function cyber(): string
    {
        $c = $this->data->cyber(6);
        $out = [];
        if ($c['infocon'] ?? null) {
            $out[] = '- Internet threat level (SANS Infocon): '.($c['infocon']['status'] ?? '?').'.';
        }
        if ($c['kev'] ?? null) {
            $out[] = '- Known exploited vulnerabilities (CISA): '.($c['kev']['added_7d'] ?? '?').' added in the last 7 days.';
            foreach (collect($c['kev']['recent'] ?? [])->take(5) as $k) {
                $out[] = '  - '.Str::limit((string) $k['title'], 120).' ('.substr((string) $k['at'], 0, 10).')';
            }
        }

        return $out ? "COMPUTER SECURITY\n".implode("\n", $out) : '';
    }

    /** The next launches, soonest first. */
    private function launches(): string
    {
        $tz = \App\Support\Home::tz();
        $rows = collect($this->data->launches(6))->map(fn ($l) => sprintf('- %s: %s (%s UTC; %s at home). %s. From %s. Status: %s.%s', Carbon::parse($l['net'])->diffForHumans(),
            $l['name'] ?? '?', Carbon::parse($l['net'])->utc()->format('D j M H:i'), Carbon::parse($l['net'])->tz($tz)->format('D H:i'), $l['provider'] ?? '?',
            Str::limit((string) ($l['location'] ?? '?'), 70), $l['status_name'] ?? ($l['status'] ?? '?'),
            ($l['mission_description'] ?? null) ? ' '.Str::limit((string) $l['mission_description'], 170) : ''));

        return $rows->isEmpty() ? 'LAUNCHES: none held right now.' : "UPCOMING ROCKET LAUNCHES (the launch schedule ".config('newsroom.name')." tracks)\n".$rows->implode("\n");
    }

    /** The words of the phrases that can find something: no filler, no years; accents removed. */
    private function words(Collection $phrases): Collection
    {
        return $phrases->flatMap(fn ($p) => $this->ask->keywords($p))->map(fn ($w) => AskContext::plain($w))
            ->reject(fn ($w) => in_array($w, self::FILLER, true) || preg_match('/^(19|20)\d\d$/', $w))->unique()->values();
    }

    /** A whole word of the text (or its plain plural): "market" is not in "supermarket". */
    private static function has(string $plainText, string $word): bool
    {
        return (bool) preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(s|es|\'s|’s)?(?![\p{L}\p{N}])/u', $plainText);
    }

    /** Stories of the last two weeks whose title or known facts hold at least $need of the words: [['s' => Story, 'hits' => words]]. */
    private function storiesWith(Collection $words, int $need): Collection
    {
        $q = Story::where('last_seen_at', '>=', now()->subDays(14))
            ->where(fn ($w) => $words->each(fn ($word) => $w->orWhere('title', 'like', '%'.preg_replace('/[aeiouncáéíóúñü]/u', '_', $word).'%')
                ->orWhere('known', 'like', '%'.preg_replace('/[aeiouncáéíóúñü]/u', '_', $word).'%')));

        return $q->orderByDesc('last_seen_at')->limit(400)->get()
            ->reject(fn ($s) => Sports::is((string) $s->title))
            ->map(function ($s) use ($words) {
                $text = AskContext::plain($s->title.' '.implode(' ', array_filter((array) ($s->known ?? []), 'is_string')));

                return ['s' => $s, 'hits' => $words->filter(fn ($w) => self::has($text, $w))->values()];
            })
            ->filter(fn ($x) => $x['hits']->count() >= $need);
    }

    /**
     * The stories of the last two weeks that best match the phrases, each told in its layers: the NARRATIVE (our title
     * and what we know), the FACTS (each with where it comes from), or, with no facts, that it is SIGNALS ONLY. Found by
     * whole words in titles and "what we know", then by the full-text search (Services\Search: word stems, and the facts
     * and articles too, so a story is found by what its facts say).
     */
    private function stories(Collection $phrases): string
    {
        $words = $this->words($phrases);
        if ($words->isEmpty()) {
            return '';
        }
        $need = min(2, $words->count());   // one word in common is chance; two is a subject
        $found = $this->storiesWith($words, $need);
        // a rare word counts for more than a common one, and a story matching two words beats one matching one
        $df = $found->flatMap(fn ($x) => $x['hits'])->countBy();
        $best = $found->sortByDesc(fn ($x) => [round($x['hits']->sum(fn ($w) => 1 + 1 / max(1, $df[$w] ?? 1)), 4), empty($x['s']->known) ? 0 : 1,
            $x['s']->last_seen_at?->timestamp, (float) $x['s']->importance])
            ->map(fn ($x) => $x['s'])->take(3)->values();
        if ($best->count() < 3) {
            $best = $best->concat($this->searched($phrases)->reject(fn ($s) => $best->contains('id', $s->id)))->take(3)->values();
        }
        if ($best->isEmpty()) {
            return 'STORIES: none in the last two weeks match "'.$phrases->implode('", "').'".';
        }

        return "STORIES (each: our summary, then the facts it rests on and where each comes from)\n".$best->map(function (Story $s) {
            $known = collect($s->known ?? [])->filter()->take(4)->map(fn ($k) => '  - '.Str::limit((string) $k, 200))->implode("\n");
            $facts = $s->facts()->orderByRaw("tier = 'data' desc")->latest()->limit(5)->get();
            $out = '* '.Str::limit((string) $s->title, 130).' ['.($s->confirmed_at ? 'confirmed' : 'not yet confirmed').', '.(int) $s->sources.' sources, first seen '
                .$s->first_seen_at?->format('j M').', last '.$s->last_seen_at?->format('j M H:i').' UTC]'
                .($known ? "\n  What we know (our summary):\n".$known : '');
            if ($facts->isNotEmpty()) {
                return $out."\n  Facts (the record):\n".$facts->map(fn ($f) => '  - '.Str::limit((string) $f->text, 160).' ('.self::factFrom($f).')')->implode("\n");
            }
            // older stories have fact cards (articles read) but no separate facts yet
            $cards = $s->cards()->latest()->limit(2)->get()->map(fn ($c) => '  - '.Str::limit((string) $c->summary, 160).' (read in an article ['.($c->source_name ?: 'a source').'])')->implode("\n");
            if ($cards) {
                return $out."\n  From the articles we read:\n".$cards;
            }
            $heads = $s->headlines();
            $n = (clone $heads)->count();
            $outlets = (clone $heads)->distinct()->count('source_key');

            return $out."\n  SIGNALS ONLY: ".($n ? "{$n} headlines from {$outlets} outlets are talking about this; " : '')
                .'we have not read an article, so nothing here is established.';
        })->implode("\n");
    }

    /** Where a fact comes from, in words the model can repeat. */
    private static function factFrom(\App\Models\StoryFact $f): string
    {
        $src = $f->source_name ?: 'a source';
        $from = match ($f->tier) {
            'data' => "measured by {$src}",
            'summary' => "from the outlet's summary [{$src}]",
            default => "read in an article [{$src}]",
        };

        return $f->claimed_by ? "claimed by {$f->claimed_by}; {$from}" : $from;
    }

    /** Stories the full-text search finds for the phrases (every word of a phrase, any form of it), best first. */
    private function searched(Collection $phrases): Collection
    {
        try {
            $search = app(Search::class);
            $ids = collect();
            foreach ($phrases as $p) {
                foreach ($search->find((string) $p, ['story', 'fact', 'article'], 12, now()->subDays(14), false) as $r) {
                    $ids->push(match ($r['kind']) {
                        'story' => $r['ref'],
                        'fact' => \App\Models\StoryFact::whereKey($r['ref'])->value('story_id'),
                        default => \App\Models\StoryItem::where('item_type', 'headline')
                            ->where('item_id', \App\Models\Article::whereKey($r['ref'])->value('headline_id'))->value('story_id'),
                    });
                }
            }
            $ids = $ids->filter()->unique()->values();
            $stories = Story::whereIn('id', $ids)->whereNull('merged_into')->where('last_seen_at', '>=', now()->subDays(14))->get()->keyBy('id');

            return $ids->map(fn ($id) => $stories[$id] ?? null)->filter()->reject(fn ($s) => Sports::is((string) $s->title))->values();
        } catch (Throwable $e) {
            logger()->warning('lookup: search failed: '.$e->getMessage());

            return collect();
        }
    }

    private function headlines(Collection $phrases): string
    {
        $words = $this->words($phrases);
        if ($words->isEmpty()) {
            return '';
        }
        $need = min(2, $words->count());
        $lines = collect(explode("\n", $this->ask->matching($words->implode(' '), 40)))
            ->filter(fn ($l) => str_starts_with($l, '- ') && ! Sports::is($l))
            ->filter(fn ($l) => $words->filter(fn ($w) => self::has(AskContext::plain($l), $w))->count() >= $need)
            // the same title from two outlets says nothing twice
            ->unique(fn ($l) => AskContext::plain(Str::after($l, ': ')))->take(8);

        return $lines->isEmpty() ? '' : "MORE HEADLINES (last 7 days; [category] source, date: title)\n".$lines->implode("\n");
    }

    /** Bitcoin first, always. */
    private function markets(): string
    {
        $m = $this->data->markets();
        $quotes = collect($m['quotes'] ?? [])->sortBy(fn ($q) => ($q['name'] ?? '') === 'Bitcoin' ? 0 : 1)->values();
        if ($quotes->isEmpty()) {
            return 'MARKETS: no quotes held right now.';
        }
        $rows = $quotes->map(fn ($q) => sprintf('- %s: %s %s (%+.2f%% on the day, %+.2f%% on the month)', $q['name'] ?? '?', number_format((float) ($q['price'] ?? 0), 2),
            $q['currency'] ?? '', (float) ($q['change_pct'] ?? 0), (float) ($q['month_pct'] ?? 0)));
        // Bitcoin's own network, and the crypto fear and greed index, right after Bitcoin's price
        $btc = [];
        if ($n = $m['bitcoin_network'] ?? null) {
            $f = $n['fees'] ?? [];
            $z = isset($f['fastestFee']) ? \App\Support\Series::z('btc_fee_fast', (float) $f['fastestFee']) : null;
            $btc[] = '- Bitcoin network (mempool.space): fees '.($f['fastestFee'] ?? '?').' sat/vB for the next block, '.($f['halfHourFee'] ?? '?').' within half an hour, '
                .($f['hourFee'] ?? '?').' within an hour, '.($f['economyFee'] ?? '?').' economy'.($z !== null ? sprintf(' (%s for the network)', $z >= 2 ? 'unusually high' : ($z <= -1.5 ? 'unusually low' : 'about usual')) : '')
                .'; '.(isset($n['mempool_tx']) ? number_format((int) $n['mempool_tx']).' transactions waiting' : 'backlog unknown')
                .(isset($n['mempool_vsize_mb']) ? " ({$n['mempool_vsize_mb']} MB)" : '').'; block height '.(isset($n['height']) ? number_format((int) $n['height']) : '?');
        }
        if ($fg = $m['fear_greed'] ?? null) {
            $btc[] = '- Crypto fear and greed index: '.($fg['value'] ?? '?').' ('.($fg['label'] ?? '?').'); yesterday '.($fg['yesterday'] ?? '?').', a week ago '.($fg['week_ago'] ?? '?');
        }
        $at = ($quotes->first()['name'] ?? '') === 'Bitcoin' ? 1 : 0;
        $rows = $rows->slice(0, $at)->concat($btc)->concat($rows->slice($at));

        return 'MARKETS (latest quotes'.(($m['updated'] ?? null) ? ', fetched '.substr((string) $m['updated'], 0, 16).' UTC' : '').")\n".$rows->implode("\n");
    }

    /**
     * The early-warning watches open now (urgent first) and those ended in the last two days. Watches tied to a place
     * name the places Archon follows and why they matter there: those are for the owner's people only; anyone else hears
     * the ones tied to no place.
     */
    private function watches(bool $full): string
    {
        $w = $this->data->watches(true);
        $mine = fn ($x) => $full || $x['place_id'] === null;
        $open = collect($w['open'] ?? [])->filter($mine)->take(10);
        $ended = collect($w['ended'] ?? [])->filter($mine)->filter(fn ($x) => $x['ended'] >= now()->subDays(2)->getTimestamp())->take(6);
        $when = fn (int $t) => Carbon::createFromTimestamp($t)->utc()->format('j M H:i');
        $head = 'EARLY-WARNING WATCHES (Archon\'s own early warnings from measured data'.($full ? '' : '; public ones only, not tied to a place').')';
        if ($open->isEmpty() && $ended->isEmpty()) {
            return $head."\nNone open now, and none ended in the last two days.";
        }
        $out = [$head, $open->isEmpty() ? 'Open now: none.' : 'Open now, the most urgent first:'];
        foreach ($open as $x) {
            $out[] = sprintf('- [%s] %s%s (%s%s; since %s UTC%s)', str_replace('_', ' ', $x['level']), Str::limit((string) $x['title'], 140),
                $x['detail'] ? ': '.Str::limit((string) $x['detail'], 160) : '', $x['confidence'] ?? 'measured', $x['official'] ? ', official' : '',
                $when($x['since']), $full && $x['place'] ? '; at '.$x['place'].($x['why'] ? ': '.Str::limit((string) $x['why'], 100) : '') : '');
        }
        if ($ended->isNotEmpty()) {
            $out[] = 'Ended in the last two days:';
            foreach ($ended as $x) {
                $out[] = '- '.Str::limit((string) $x['title'], 140).' (ended '.$when($x['ended']).' UTC'.($full && $x['place'] ? ', '.$x['place'] : '').')';
            }
        }

        return implode("\n", $out);
    }

    /** The planet's slow readings (El Niño, coral, CO₂, sea ice); for the owner's people, the latest Earth and systems note too. */
    private function planet(bool $full): string
    {
        $p = $this->data->planet();
        $v = $p['vitals'] ?? [];
        $out = [];
        if (isset($v['enso']['oni'])) {
            $out[] = sprintf('- El Niño–Southern Oscillation: %s, ocean index (ONI) %+.1f%s.', $v['enso']['state'] ?? '?', (float) $v['enso']['oni'],
                isset($v['enso']['season']) ? ' for '.$v['enso']['season'] : '');
        }
        if (isset($v['coral']['alert'])) {
            $out[] = sprintf('- Coral heat stress on '.\App\Feeds\PlanetVitals::reef().' (NOAA Coral Reef Watch): %s, %s degree heating weeks, sea %s°C (%+.1f°C against normal)%s.', $v['coral']['alert'],
                $v['coral']['dhw'] ?? '?', $v['coral']['sst'] ?? '?', (float) ($v['coral']['anomaly'] ?? 0), isset($v['coral']['date']) ? ', '.$v['coral']['date'] : '');
        }
        if (isset($v['co2']['ppm'])) {
            $out[] = sprintf('- Carbon dioxide at Mauna Loa: %s ppm%s%s.', number_format((float) $v['co2']['ppm'], 1),
                isset($v['co2']['change']) ? sprintf(', %+.1f in a year', (float) $v['co2']['change']) : '', isset($v['co2']['date']) ? ' ('.$v['co2']['date'].')' : '');
        }
        foreach (['ice_north' => 'Arctic', 'ice_south' => 'Antarctic'] as $k => $name) {
            if (isset($v[$k]['mkm2'])) {
                $a = isset($v[$k]['anomaly']) ? (float) $v[$k]['anomaly'] : null;
                $out[] = sprintf('- %s sea ice: %s million km²%s%s.', $name, number_format((float) $v[$k]['mkm2'], 2),
                    $a !== null ? sprintf(', %s million km² %s normal for the date', number_format(abs($a), 2), $a < 0 ? 'below' : 'above') : '', isset($v[$k]['date']) ? ' ('.$v[$k]['date'].')' : '');
            }
        }
        $text = $out ? "THE PLANET'S VITALS (NOAA, NSIDC: the slow readings)\n".implode("\n", $out) : 'PLANET: no readings held right now.';
        // the note speaks of the sea, air and fuel at home: the owner's people only
        if ($full && ($n = $p['note'] ?? null)) {
            $text .= "\nEARTH AND SYSTEMS NOTE (written ".Carbon::createFromTimestamp($n['at'])->utc()->format('j M H:i')." UTC)\n".Str::limit((string) $n['content'], 900);
        }

        return $text;
    }

    /**
     * The sky calendar of the next 60 days: eclipses, meteor showers, moon phases, solstices and equinoxes. Holidays and
     * home times (they say where home is) only for the owner's people.
     */
    private function sky(bool $full): string
    {
        $s = $this->data->sky(60);
        $rows = collect($s['events'] ?? [])->filter(fn ($e) => $full || $e['kind'] !== 'holiday')
            ->reject(fn ($e) => $e['kind'] === 'moon' && ! in_array($e['title'], ['Full Moon', 'New Moon'], true))   // the quarters are noise
            ->take(14)->map(function ($e) use ($full) {
                $detail = collect(explode(' · ', (string) ($e['detail'] ?? '')))->filter()->reject(fn ($d) => ! $full && stripos($d, 'home') !== false)->implode(', ');
                $when = $full ? Carbon::parse($e['date'])->format('D j M').(($e['time'] ?? null) ? ' '.$e['time'].' home time' : '')
                    : Carbon::parse($e['at'] ?? $e['date'])->utc()->format('D j M');

                return '- '.$when.': '.$e['title'].($e['kind'] === 'holiday' ? ' (public holiday'.($detail !== '' ? ', '.$detail : '').')' : ($detail !== '' ? ' ('.$detail.')' : ''));
            });

        return $rows->isEmpty() ? 'SKY: nothing on the calendar held right now.' : "THE SKY AND THE CALENDAR (next 60 days; USNO, meteor shower peaks, public holidays)\n".$rows->implode("\n");
    }

    /**
     * Supply chains: ships through the chokepoints (with the usual number), the FAO food price index with its change, and
     * for the owner's people the fuel prices at the places Archon follows in Mexico.
     */
    private function supply(bool $full): string
    {
        $s = $this->data->supply();
        $out = [];
        $choke = collect($s['chokepoints'] ?? [])->filter(fn ($c) => $c['summary'])->take(8)->map(function ($c) {
            $b = \App\Support\Series::baseline("transits:{$c['id']}");

            return '- '.$c['name'].': '.$c['summary'].($b && $b->n >= 24 ? '; usually about '.round($b->mean).' a day' : '').'.';
        });
        if ($choke->isNotEmpty()) {
            $out[] = "SHIPS THROUGH THE CHOKEPOINTS (IMF PortWatch, daily transits)\n".$choke->implode("\n");
        }
        $fao = \App\Models\Metric::where('name', 'fao:food')->orderByDesc('observed_at')->limit(13)->get();
        if ($fao->isNotEmpty()) {
            $now = $fao->first();
            $pct = fn ($old) => $old && $old->value ? sprintf('%+.1f%%', 100 * ($now->value / $old->value - 1)) : null;
            $month = $pct($fao->get(1));
            $year = $fao->count() >= 13 ? $pct($fao->get(12)) : null;
            $out[] = sprintf('FAO FOOD PRICE INDEX (2014–2016 = 100): %s for %s%s%s.', number_format((float) $now->value, 1), $now->observed_at->format('F Y'),
                $month ? ", {$month} on the month before" : '', $year ? ", {$year} on a year earlier" : '');
        }
        if ($full) {
            $kinds = fn ($f) => collect(['regular', 'premium', 'diesel'])->filter(fn ($t) => isset($f['types'][$t]['median']));
            $fuel = collect($s['fuel'] ?? [])->filter(fn ($f) => $kinds($f)->isNotEmpty())->take(6)
                ->map(fn ($f) => '- '.$f['place'].': '.$kinds($f)->map(fn ($t) => $t.' '.number_format((float) $f['types'][$t]['median'], 2))->implode(', ')
                    .' pesos a litre (median of up to '.collect($f['types'])->max('stations').' stations within 25 km)');
            if ($fuel->isNotEmpty()) {
                $out[] = "FUEL PRICES AT THE PLACES ARCHON FOLLOWS IN MEXICO (CRE open data)\n".$fuel->implode("\n");
            }
        }

        return $out ? implode("\n", $out) : 'SUPPLY: nothing held right now.';
    }

    /** The places named in the question (else home), with today's range. */
    private function weather(string $about): string
    {
        $about = AskContext::plain($about);
        $all = collect($this->data->locations())->filter(fn ($p) => isset($p['weather']['current']));
        $named = $all->filter(fn ($p) => Str::contains($about, AskContext::plain((string) $p['name'])));
        $pick = $named->isNotEmpty() ? $named->take(6) : $all->filter(fn ($p) => $p['is_home'])->take(1);
        if ($pick->isEmpty()) {
            return 'WEATHER: none held right now.';
        }
        $out = "WEATHER NOW\n".$pick->map(function ($p) {
            $c = $p['weather']['current'];
            $t = $p['weather']['today'] ?? [];

            return sprintf('- %s%s: %s°C (feels %s), humidity %s%%, wind %s km/h%s', $p['name'], $p['is_home'] ? ' (home)' : '', round((float) $c['temp']), round((float) ($c['feels'] ?? $c['temp'])),
                $c['humidity'] ?? '?', round((float) ($c['wind'] ?? 0)),
                $t ? sprintf('; today %s to %s°C, %s%% chance of rain or snow', round((float) ($t['min'] ?? 0)), round((float) ($t['max'] ?? 0)), $t['rain'] ?? 0) : '');
        })->implode("\n");
        if ($named->isEmpty()) {
            $out .= "\nOther places I follow: ".Location::ordered()->where('is_home', false)->limit(20)->pluck('name')->implode(', ').'.';
        }

        return $out;
    }

    /** What the latest news edition said: the segments matching the phrases, else the start of each. */
    private function edition(Collection $phrases): string
    {
        $b = Broadcast::where('show', 'news')->where('status', 'ready')->orderByDesc('id')->first();
        if (! $b) {
            return 'EDITION: none is ready yet.';
        }
        $words = $this->words($phrases);
        $segs = collect($b->segments ?? [])->map(fn ($s) => ['title' => (string) ($s['title'] ?? ''),
            'text' => collect($s['lines'] ?? [])->pluck('text')->filter()->implode(' ')])->filter(fn ($s) => $s['text'] !== '' && ! Sports::is($s['title']));
        $hit = $words->isEmpty() ? collect() : $segs->filter(fn ($s) => $words->contains(fn ($w) => Str::contains(AskContext::plain($s['title'].' '.$s['text']), $w)));
        $rows = $hit->isNotEmpty() ? $hit->take(3)->map(fn ($s) => '- '.$s['title'].': '.Str::limit($s['text'], 700))
            : $segs->take(12)->map(fn ($s) => '- '.$s['title'].': '.Str::limit($s['text'], 160));

        return 'THE LATEST EDITION (the '.Broadcast::named($b->edition).' edition of '.$b->date->format('j F').'; what was said'
            .($hit->isNotEmpty() ? ', the parts that match' : ', the start of each part').")\n".$rows->implode("\n");
    }

    private function claims(Collection $phrases): string
    {
        $words = $this->words($phrases);
        try {
            $all = collect($this->analyst->claims(200));
        } catch (Throwable) {
            return '';
        }
        $rows = $all->filter(fn ($c) => $words->isEmpty() || $words->contains(fn ($w) => Str::contains(AskContext::plain((string) $c['text']), $w)))
            ->reject(fn ($c) => Sports::is((string) $c['text']))->take(6);
        if ($rows->isEmpty()) {
            return 'CLAIMS: no tracked claim matches.';
        }

        return "TRACKED CLAIMS (unverified assertions in circulation: NOT facts)\n".$rows->map(fn ($c) => sprintf('- "%s" (first seen %s, last %s; %d news, %d social mentions)',
            Str::limit((string) $c['text'], 200), substr((string) $c['first_seen'], 0, 10), substr((string) $c['last_seen'], 0, 10), $c['news'] ?? 0, $c['social'] ?? 0))->implode("\n");
    }

    private function summary(): string
    {
        $out = [];
        if ($s = Summary::latestOf('world_brief')) {
            $out[] = 'WORLD BRIEF (written '.$s->created_at->format('j M H:i')." UTC)\n".Str::limit((string) $s->content, 1200);
        }
        if ($s = Summary::latestOf('situation')) {
            $out[] = 'LATEST CHECK ('.$s->created_at->format('H:i')." UTC)\n".Str::limit((string) $s->content, 700);
        }
        if ($d = DailyDigest::where('kind', 'public')->orderByDesc('date')->first()) {
            $out[] = 'DAILY SUMMARY ('.$d->date->toDateString().")\n".Str::limit((string) $d->content, 1000);
        }

        return implode("\n\n", $out);
    }
}
