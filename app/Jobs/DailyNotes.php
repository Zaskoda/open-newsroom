<?php

namespace App\Jobs;

use App\Models\DailyDigest;
use App\Models\Event;
use App\Models\Headline;
use App\Models\Location;
use App\Models\LogEntry;
use App\Models\Metric;
use App\Models\Snapshot;
use App\Services\DashboardData;
use App\Services\Analyst;
use App\Support\Headlines;
use App\Support\Topics;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Support\Activity;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;

/**
 * Layer 1 of the daily digest: Qwen's private REFERENCE NOTES for one day.
 *
 * All headlines of the last 24 h (world, aggregators, cyber, local) are too many for the
 * model's context window, so this is a small map-reduce:
 *   map     batches of ~100 headlines → the storylines in each batch (JSON)
 *   reduce  all storylines + a fact block computed by code + yesterday's storylines
 *           → one notes document: storylines, connections, trends, outliers
 *
 * Stored as daily_digests(kind=notes) for the home location's date; re-running on the
 * same day replaces that day's notes. Then runs DailySummary (layer 2) right away.
 */
class DailyNotes implements ShouldQueue, ShouldBeUnique
{
    use Queueable;


    public int $timeout = 5400;   // 90 min: the digest reads ~900 headlines in batches

    public int $uniqueFor = 21600;   // no second copy while one waits (the lock lifts when it runs); 6 h at most

    private const BATCH = 100;

    public function __construct(public bool $withSummary = true)
    {
        $this->onQueue('llm-bulk');   // long work: runs when no quick model job (checks, translation, narration) is waiting
    }

    public function uniqueId(): string
    {
        return 'daily-digest';
    }

    /** Can go back in line while the analyst is unreachable (up to ~1 h), but one real error ends it. */
    public int $tries = 20;

    public int $maxExceptions = 1;

    /** Never too late; held back while the analyst is unreachable (retried). See Middleware\Fresh. */
    public function middleware(): array
    {
        return [new \App\Jobs\Middleware\Fresh(null, true)];
    }

    public function handle(Analyst $llm): void
    {
        Activity::start('llm', 'Daily digest', 'gathering the last 24 h of headlines');
        $__summary = null;
        try {
            $tz = Location::where('is_home', true)->value('timezone') ?? 'UTC';
            $date = now($tz)->toDateString();
            $t0 = microtime(true);

            // --- the day's headlines, near-duplicates merged -----------------------------------
            // balanced like the 10-minute check: a cap per outlet and per kind, so one busy feed (Upstract can
            // post ~3,000 a day) can't swamp the digest or make it run out of time. ~900 headlines at most.
            $titles = collect();
            foreach (['news' => ['', 40, 600], 'aggregator' => ['', 150, 150], 'cyber' => ['[Cyber] ', 15, 60],
                'local' => ['['.\App\Support\Home::local().'] ', 40, 80], 'official' => ['[Official] ', 10, 40]] as $category => [$prefix, $perSource, $max]) {
                $titles = $titles->concat(Headline::whereIn('source_key', DashboardData::sourcesIn($category))
                    ->where('published_at', '>=', now()->subDay())->orderByDesc('published_at')->get()
                    ->groupBy('source_key')->flatMap(fn ($g) => $g->take($perSource))->sortByDesc('published_at')->take($max)
                    ->map(fn ($h) => $prefix.$h->englishTitle()));
            }
            $titles = Headlines::dedupe($titles);

            // stories already group the day's coverage (and the analyst has summarised the big ones): use them, and
            // only ask the model to find storylines among headlines that are in no story (local, official, cyber…)
            $dayStories = \App\Models\Story::whereNull('merged_into')->where('last_seen_at', '>=', now()->subDay())
                ->where('importance', '>', 0)->orderByDesc('importance')->limit(40)->get();
            $fromStories = collect();
            if ($dayStories->count() >= 10) {
                $fromStories = $dayStories->map(fn ($s) => ['story' => $s->title.($s->happened_on ? ' (happened '.$s->happened_on->format('M j').')' : '')
                    .($s->known ? ' — '.implode(' ', array_slice($s->known, 0, 2)) : ''),
                    'headlines' => $s->sources, 'places' => array_slice($s->places ?? [], 0, 4), 'kind' => $s->kind ?? 'other']);
                $inStory = \App\Models\StoryItem::where('item_type', 'headline')->where('created_at', '>=', now()->subDays(2))->pluck('item_id')->flip();
                $titles = collect();
                foreach (['local' => ['['.\App\Support\Home::local().'] ', 50], 'official' => ['[Official] ', 25], 'cyber' => ['[Cyber] ', 25]] as $category => [$prefix, $max]) {
                    $titles = $titles->concat(Headline::whereIn('source_key', DashboardData::sourcesIn($category))
                        ->where('published_at', '>=', now()->subDay())->orderByDesc('published_at')->get()
                        ->reject(fn ($h) => isset($inStory[$h->id]))
                        // a local item must be about home's country: local papers also print world news, which the model then "localises"
                        ->reject(fn ($h) => $category === 'local' && \App\Support\Home::country() && array_diff(\App\Support\Gazetteer::countries($h->englishTitle()), [\App\Support\Home::country()]))
                        ->take($max)->map(fn ($h) => $prefix.$h->englishTitle()));
                }
                $titles = Headlines::dedupe($titles);
                // ongoing situations (wars, crises) whose many angles never became single stories
                foreach (\App\Services\Stories::threads(4) as $t) {
                    $fromStories->push(['story' => "Ongoing situation in {$t['country']}: ".collect($t['sample'])->take(5)->pluck('title')->implode('; '),
                        'headlines' => $t['headlines'], 'places' => [$t['country']], 'kind' => 'other']);
                }
            }

            // --- map: storylines per batch -----------------------------------------------------
            $stories = $fromStories;
            $batches = $titles->chunk(self::BATCH);
            foreach ($batches->values() as $n => $batch) {
                Activity::step('llm', sprintf('finding storylines: batch %d of %d (%d headlines)', $n + 1, $batches->count(), $titles->count()),
                    0.7 * $n / max(1, $batches->count()));
                $r = $llm->ask('daily.storylines', 
                    'You are analysing a batch of news headlines from the last 24 hours. Group them into STORYLINES: '
                    .'headlines about the same event, conflict, crisis, policy or trend belong together. For each storyline give a '
                    .'short description (max 20 words, specific: who/what/where), how many headlines belong to it, the places '
                    .'involved, and a kind. Skip one-off trivia, celebrity, sports and lifestyle unless it is a big story. '
                    .'Items marked [Cyber] are security news, ['.\App\Support\Home::local().'] are local news for the reader\'s home. '
                    .'Keep names and numbers exactly as written in the headlines; never merge different organisations or people.',
                    $batch->values()->map(fn ($h, $i) => ($i + 1).'. '.$h)->implode("\n"), 900,
                    ['type' => 'object', 'required' => ['stories'], 'properties' => ['stories' => ['type' => 'array', 'maxItems' => 12,
                        'items' => ['type' => 'object', 'required' => ['story', 'headlines', 'places', 'kind'], 'properties' => [
                            'story' => ['type' => 'string'], 'headlines' => ['type' => 'integer'],
                            'places' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 4],
                            'kind' => ['type' => 'string', 'enum' => ['conflict', 'politics', 'economy', 'disaster', 'climate', 'health',
                                'cyber', 'tech', 'crime', 'society', 'local', 'other']],
                        ]]]]], 0.1);
                $stories = $stories->concat(json_decode($r['content'], true)['stories'] ?? []);
            }

            // --- reduce: one notes document ----------------------------------------------------
            $storyLines = $stories->sortByDesc('headlines')->map(fn ($s) => sprintf('- (%d) [%s] %s — %s',
                $s['headlines'], $s['kind'], $s['story'], implode(', ', $s['places'])))->implode("\n");
            // the notes are the analyst's own memory: kept on the analyst, read back through its API
            $yesterday = $llm->memories('daily_notes', ['before' => $date, 'limit' => 1])[0] ?? null;
            $prior = $yesterday ? $this->section($yesterday['content'], 'Main storylines', 1500) : '(no notes for yesterday)';

            Activity::step('llm', "writing reference notes from {$stories->count()} storylines", 0.72);
            $r = $llm->ask('daily.notes', 
                'You keep private reference notes for a personal world-monitoring dashboard; a later step uses them to write '
                .'public daily summaries, so be factual, specific and dense. Using the storylines (with headline counts), the '
                .'facts from the data, and yesterday\'s storylines, write today\'s notes in Markdown with exactly these sections:'
                ."\n## Main storylines\n(8-12 bullets, biggest first: what is happening, where, scale, and whether it is new, "
                ."continuing from yesterday, escalating or fading)\n## Connections\n(how storylines relate: same actors or regions, "
                ."cause and effect, one crisis feeding another)\n## Trends\n(what is growing or shrinking compared with yesterday; "
                ."patterns across many headlines)\n## Data signals\n(the notable numbers from the facts: markets, quakes, storms, "
                ."outages, cyber)\n## Attention\n(what people bet on and look up: market odds, search and Wikipedia spikes; these are "
            ."beliefs and curiosity, NOT facts)\n## Your interests\n(the most notable items from the reader's specialized subjects: "
            ."releases, announcements, trends; one line each; say plainly if nothing stood out)\n## Your topics\n(developments on the reader's topics of interest: "
            .Topics::promptLine()."; say plainly if there were none)\n## ".\App\Support\Home::local()." & home\n(local news, weather, anything affecting daily life)\n## Watch list\n(things "
                .'that could become big). Merge duplicate storylines. Only use the information given: keep every name and number '
            .'exactly as given and never attribute an action to an organisation or person the storyline does not name.',
                "Date: {$date}.\n\nSTORYLINES FROM TODAY'S HEADLINES:\n{$storyLines}\n\nFACTS FROM THE DATA (last 24 h):\n"
                .self::facts()."\n\nATTENTION DATA (what people bet on / look up — not facts):\n".self::attention()
            ."\n\nINTEREST HIGHLIGHTS (specialized subjects the reader follows; not world news):\n".self::interestLines()
            ."\n\nYESTERDAY'S MAIN STORYLINES:\n{$prior}",
                2200, null, 0.1);

            $llm->remember('daily_notes', $date, trim($r['content']), [
                'model' => $r['model'], 'headlines' => $titles->count(), 'batches' => $titles->chunk(self::BATCH)->count(),
                'storylines' => $stories->count(), 'seconds' => round(microtime(true) - $t0), 'generated_at' => now()->toIso8601String(),
            ]);

            $__summary = "{$titles->count()} headlines → {$stories->count()} storylines";
            if ($this->withSummary) {
                Activity::step('llm', 'writing the public daily summary from the last 7 days', 0.85);
                app()->call([new DailySummary, 'handle']);   // layer 2 right away, in the same queue slot
            }
        } finally {
            Activity::finish('llm', $__summary);
        }
    }

    /** Numbers worth knowing, computed by code so the model doesn't have to guess them. */
    /** Facts from the data feeds (not headlines) for a time window. Also used by the hourly world brief. */
    public static function facts(?\Carbon\CarbonInterface $since = null): string
    {
        $since ??= now()->subDay();
        $lines = [];
        $quakes = Event::where('kind', 'earthquake')->where('occurred_at', '>=', $since);
        $max = (clone $quakes)->orderByDesc('magnitude')->first();
        $lines[] = sprintf('Earthquakes M2.5+: %d; M5+: %d; largest: %s', (clone $quakes)->count(),
            (clone $quakes)->where('magnitude', '>=', 5)->count(), $max?->title ?? 'none');
        $gdacs = Event::where('kind', 'gdacs')->where('severity', '>=', 2)->where('updated_at', '>=', $since)->pluck('title');
        $lines[] = 'Disaster alerts (orange/red): '.($gdacs->isEmpty() ? 'none' : $gdacs->take(6)->implode('; '));
        $storms = collect(Snapshot::get('nhc_storms', 'active')?->data ?? []);
        $lines[] = 'Active tropical storms: '.($storms->isEmpty() ? 'none' : $storms->map(fn ($s) => "{$s['classification']} {$s['name']}")->implode(', '));
        $lines[] = sprintf('Max Kp index: %s', Metric::where('name', 'kp_index')->where('observed_at', '>=', $since)->max('value') ?? '?');
        $q = collect(Snapshot::get('markets', 'quotes')?->data ?? []);
        $lines[] = 'Markets (day change): '.$q->filter(fn ($x) => $x['change_pct'] !== null)
            ->map(fn ($x) => sprintf('%s %+.1f%%', $x['name'], $x['change_pct']))->implode(', ');
        $outages = Event::where('kind', 'outage')->where('severity', '>=', 2)->where('occurred_at', '>=', $since)->pluck('title');
        $lines[] = 'Major service outages: '.($outages->isEmpty() ? 'none' : $outages->take(5)->implode('; '));
        $lines[] = sprintf('Cyber: %d new actively-exploited vulnerabilities (CISA KEV), %d ransomware claims, SANS InfoCON %s',
            Event::where('kind', 'kev')->where('occurred_at', '>=', $since->copy()->startOfDay())->count(),
            Event::where('kind', 'ransomware')->where('occurred_at', '>=', $since)->count(),
            Snapshot::get('sans_infocon', 'current')?->data['status'] ?? '?');
        $warn = collect(Snapshot::get('warnings', 'active')?->data ?? []);
        $places = \App\Models\Location::pluck('name', 'id');
        $lines[] = 'Official warnings: '.($warn->isEmpty() ? 'none' : $warn->sortByDesc('level')->take(6)
            ->map(fn ($w) => ($w['event_en'] ?? $w['event']).' — '.($w['location_id'] ? ($places[$w['location_id']] ?? '').', ' : '').mb_strimwidth($w['area'], 0, 60, '…'))->implode('; '));
        $travel = collect(Snapshot::get('travel_advisories', 'changes')?->data ?? [])->filter(fn ($c) => $c['at'] >= $since->toIso8601String());
        $lines[] = 'US travel advisory changes: '.($travel->isEmpty() ? 'none' : $travel->map(fn ($c) => "{$c['country']} level {$c['from']}→{$c['to']}")->implode('; '));
        $net = Event::where('kind', 'internet_outage')->where('occurred_at', '>=', $since)->where('data->datasource', '!=', 'bgp')->pluck('title')->unique();
        $lines[] = 'Country internet disruptions: '.($net->isEmpty() ? 'none' : $net->take(6)->implode('; '));
        $breaches = Event::where('kind', 'breach')->where('occurred_at', '>=', $since)->pluck('title');
        $lines[] = 'Newly published data breaches: '.($breaches->isEmpty() ? 'none' : $breaches->take(5)->implode('; '));
        $launches = collect(app(\App\Services\DashboardData::class)->cyberProducts(5))->filter(fn ($p) => ($p['at'] ?? '') >= $since->toIso8601String());
        $lines[] = 'New security products & services: '.($launches->isEmpty() ? 'none' : $launches->pluck('title')->implode('; '));
        $claims = collect(Snapshot::get('claims', 'resurfaced')?->data ?? [])->filter(fn ($c) => ($c['detected_at'] ?? '') >= $since->toIso8601String());
        $lines[] = 'Claims circulating again after 7+ days of silence (unverified): '.($claims->isEmpty() ? 'none'
            : $claims->map(fn ($c) => "\"{$c['text']}\" (quiet {$c['silent_days']} days)")->implode('; '));
        $home = app(\App\Views\Pages::class)->home();
        if ($d = $home['forecast']['daily'][0] ?? null) {
            $lines[] = sprintf('Weather at home (%s): high %d°C, low %d°C, rain chance %d%%, wind to %d km/h', $home['name'],
                round($d['max']), round($d['min']), $d['rain'] ?? 0, round($d['gust_max'] ?? 0));
        }
        $hn = collect(Snapshot::get('hackernews', 'top')?->data ?? [])->sortByDesc('score')->take(5)->pluck('title');
        $lines[] = 'Top tech discussions (Hacker News, not news reporting): '.($hn->isEmpty() ? 'none' : $hn->implode('; '));
        $important = LogEntry::where('created_at', '>=', $since)->where('severity', '>=', 2)->orderByDesc('severity')->limit(12)->pluck('headline');
        $lines[] = 'Situation-log highlights (important/critical): '.($important->isEmpty() ? 'none' : $important->implode('; '));

        return '- '.implode("\n- ", $lines);
    }

    /** Attention signals for the notes, clearly separated from the news facts. */
    /** Top-scored items from the reader's subjects (App\\Services\\Interests), one line each. */
    public static function interestLines(int $n = 12): string
    {
        $topics = collect(config('engine.topic_groups'))->flatMap(fn ($g) => $g['topics']);
        $h = collect(app(\App\Services\Interests::class)->streams(2)['highlights'] ?? [])->take($n);

        return $h->isEmpty() ? '- none' : $h->map(fn ($x) => '- ['.collect($x['topics'])->map(fn ($t) => $topics[$t] ?? $t)->implode(', ')
            .'] '.$x['title'].' ('.$x['source'].($x['why'] ? '; '.implode('; ', $x['why']) : '').')')->implode("\n");
    }

    public static function attention(): string
    {
        $lines = [];
        $markets = collect(Snapshot::get('prediction_markets', 'markets')?->data ?? [])->filter(fn ($m) => $m['change_24h'] !== null)
            ->sortByDesc(fn ($m) => abs($m['change_24h']))->take(6);
        foreach ($markets as $m) {
            $lines[] = sprintf('Market: "%s" %.0f%% (%+.0f pts/24 h)', $m['question'], $m['prob'], $m['change_24h']);
        }
        foreach (Snapshot::get('wikipedia', 'top')?->data['spikes'] ?? [] as $a) {
            $lines[] = sprintf('Wikipedia spike: %s (%s× usual)', $a['title'], $a['ratio']);
        }
        foreach (['US', 'MX'] as $geo) {
            $q = collect(Snapshot::get('search_trends', $geo)?->data ?? [])->reject(fn ($t) => $t['sports'])->take(5)->pluck('query');
            if ($q->isNotEmpty()) {
                $lines[] = "Rising searches ({$geo}): ".$q->implode(', ');
            }
        }

        $b = Snapshot::get('bluesky', 'trends')?->data;
        if ($b) {
            $tags = collect($b['hashtags_rising'] ?? [])->take(6)->map(fn ($t) => '#'.$t['key'])->implode(', ');
            $links = collect($b['links_rising'] ?? [])->filter(fn ($l) => $l['title'] ?? null)->take(4)
                ->map(fn ($l) => "\"{$l['title']}\" ({$l['authors_1h']} sharers/hour)")->implode('; ');
            if ($tags) {
                $lines[] = "Rising on Bluesky (hashtags): {$tags}";
            }
            if ($links) {
                $lines[] = "Rising on Bluesky (shared links): {$links}";
            }
        }

        return $lines ? '- '.implode("\n- ", $lines) : '- none';
    }

    /** One "## Section" of a Markdown document, trimmed to $max characters. */
    public static function section(string $doc, string $title, int $max): string
    {
        $part = preg_match('/^##\s*'.preg_quote($title, '/').'\s*$(.*?)(?=^##\s|\z)/msi', $doc, $m) ? trim($m[1]) : $doc;

        return mb_strimwidth($part, 0, $max, '…');
    }
}
