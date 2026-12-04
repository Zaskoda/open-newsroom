<?php

namespace App\Jobs;

use App\Models\Event;
use App\Models\Headline;
use App\Models\Location;
use App\Models\Metric;
use App\Models\Snapshot;
use App\Models\Summary;
use App\Services\Analyst;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Support\Activity;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/**
 * Ask the local LLM to summarise recent data. Three kinds:
 *
 *   world_brief      what's happening: headlines + significant quakes/alerts/storms
 *   space_brief      HF radio / space weather in plain language (for ham radio)
 *   locations_brief  weather across your locations + a kiteboarding note for home
 *
 * Each kind builds a compact text "context" from the database. If that context is
 * identical to last time (hash match), we skip the LLM call — nothing changed.
 * Dispatched by the scheduler (routes/console.php) onto the `llm` queue, which has
 * exactly one worker, because the model server can only do one thing at a time.
 */
class GenerateSummary implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 21600;   // no second copy while one waits (the lock lifts when it runs); 6 h at most   // don't stack duplicates if the model is busy

    public function __construct(public string $kind, public bool $force = false)
    {
        $this->onQueue('llm');
    }

    public function uniqueId(): string
    {
        return $this->kind;
    }

    /** Waits at most 45 min in line; skipped while the analyst is unreachable. See Middleware\Fresh. */
    public function middleware(): array
    {
        return [new \App\Jobs\Middleware\Fresh(45, false)];
    }

    public function handle(Analyst $llm): void
    {
        Activity::start('llm', 'Writing '.str_replace('_', ' ', $this->kind), null);
        $__summary = null;
        try {
            [$system, $context] = match ($this->kind) {
                'world_brief' => $this->world(),
                'space_brief' => $this->space(),
                'locations_brief' => $this->locations(),
            };
            if (trim($context) === '') {
                return;
            }
            $hash = hash('sha256', $context);
            if (! $this->force && Summary::latestOf($this->kind)?->input_hash === $hash) {
                $__summary = 'skipped: nothing changed';

                return;   // same inputs as last time: keep the existing summary
            }
            $r = $llm->ask("summary.{$this->kind}", $system, $context);
            $__summary = 'written';
            Summary::create([
                'kind' => $this->kind, 'content' => $r['content'], 'model' => $r['model'], 'input_hash' => $hash,
                'seconds' => $r['seconds'], 'tokens_in' => $r['tokens_in'], 'tokens_out' => $r['tokens_out'],
            ]);
        } finally {
            Activity::finish('llm', $__summary);
        }
    }

    // --- context builders: keep them SHORT — the model reads ~60 tokens/sec -------

    /**
     * Hourly world brief. Reads every kind of input, each in its own labelled section so the
     * model knows what it is looking at: news, official statements, local, cyber, data facts,
     * and attention (beliefs/curiosity, not facts). ~2–3k tokens, well inside the 8k context.
     */
    private function world(): array
    {
        $since = now()->subHours(3);
        $titles = fn (string $category, int $n, int $perSource = 99) => Headline::where('published_at', '>=', $since)
            ->whereIn('source_key', \App\Services\DashboardData::sourcesIn($category))->orderByDesc('published_at')->limit(300)->get()
            ->groupBy('source_key')->flatMap(fn ($g) => $g->take($perSource))->sortByDesc('published_at')
            ->map(fn ($h) => $h->englishTitle())
            ->reject(fn ($t) => $category === 'local' && array_diff(\App\Support\Gazetteer::countries($t), ['Mexico']))   // local = about Mexico
            ->unique()->take($n)->map(fn ($t) => '- '.$t)->implode("\n") ?: '- none';

        // stories first: each is one event, already grouped across outlets and summarised from its own coverage,
        // so facts from different events can't blend
        $stories = \App\Services\Stories::top(10, 0.5)->reject(fn ($x) => \App\Support\Kinds::leftOut($x->kind))
            ->map(fn ($x) => sprintf('- %s (%d outlets, %s%s)%s', $x->title, $x->sources, $x->status,
                $x->happened_on ? ', happened '.$x->happened_on->format('D M j') : '',
                $x->known ? "\n  ".implode("\n  ", array_map(fn ($k) => '· '.$k, array_slice($x->known, 0, 3))) : ''))->implode("\n") ?: '- none yet';

        $threads = collect(\App\Services\Stories::threads(3))->reject(fn ($t) => $t['country'] === 'Mexico')
            ->map(fn ($t) => "- {$t['country']} ({$t['headlines']} headlines today):\n".collect($t['sample'])->take(6)->map(fn ($x) => "  · {$x['title']}")->implode("\n"))->implode("\n");
        $stories .= $threads ? "\n\nONGOING SITUATIONS (many separate angles on one country; summarise each as one situation):\n".$threads : '';

        return [
            'You write a short situation brief for a personal world-monitoring dashboard in '.\App\Support\Home::about().'. You get several '
            .'labelled sections: STORIES (the top events, each grouped from many outlets, with what is known; treat each story '
            .'separately and never move a fact from one story to another), NEWS (the latest headlines from outlets), OFFICIAL (what governments, the UN and WHO say: statements), '
            .mb_strtoupper(\App\Support\Home::local()).' (local news), CYBER, DATA (measured facts: hazards, warnings, markets, outages) and ATTENTION (what people '
            .'bet on or look up: beliefs and curiosity, NOT facts). Read ALL sections, then write 5-7 bullet points, one sentence '
            .'each, in this order of priority: (1) the biggest world events of consequence — wars and attacks, disasters, major '
            .'policy, sanctions — 3 to 4 bullets; (2) at most ONE bullet for '.\App\Support\Home::local().'/home (local news, warnings or weather that '
            .'affect daily life); (3) at most ONE bullet combining markets, cyber or other data signals; (4) attention only if '
            .'striking, in that same bullet, worded as belief ("bettors give…", "searches spiked for…"). Group related items, '
            .'be neutral and factual, use only what is given, and never stretch one number into a broader claim. No preamble.',
            "STORIES (most widely covered first):\n".$stories
            ."\n\nNEWS (latest headlines, last 3 hours, outlets from every region):\n".$titles('news', 16, 1)
            ."\n\nOFFICIAL (last 3 hours):\n".$titles('official', 8)
            ."\n\n".mb_strtoupper(\App\Support\Home::local())." (last 3 hours, translated):\n".$titles('local', 6)
            ."\n\nCYBER (last 3 hours):\n".$titles('cyber', 8)
            ."\n\nDATA (last 3 hours unless stated):\n".DailyNotes::facts($since)
            ."\n\nATTENTION (not facts):\n".DailyNotes::attention(),
        ];
    }

    private function space(): array
    {
        $h = Snapshot::get('hamqsl', 'current')?->data;
        if (! $h) {
            return ['', ''];
        }
        $bands = collect($h['bands'])->map(fn ($v, $k) => "{$k}: day {$v['day']}, night {$v['night']}")->implode('; ');
        $kp = Metric::where('name', 'kp_index')->where('observed_at', '>=', now()->subDay())
            ->orderBy('observed_at')->pluck('value')->implode(', ');
        $alerts = Event::where('kind', 'space_alert')->where('occurred_at', '>=', now()->subDay())
            ->orderByDesc('occurred_at')->limit(5)->pluck('title')->implode('; ');

        return [
            'You explain space weather to an amateur (ham) radio operator in '.\App\Support\Home::join(\App\Support\Home::region(), \App\Support\Home::country()).'. '
            .'In 3-4 plain sentences: overall HF conditions, which bands look best by day and by night, '
            .'and anything notable (storms, flares, aurora). Only use the data given. No preamble.',
            "Solar flux {$h['solar_flux']}, sunspots {$h['sunspots']}, A-index {$h['a_index']}, K-index {$h['k_index']}, "
            ."X-ray {$h['xray']}, solar wind {$h['solar_wind']} km/s, geomagnetic field {$h['geomag_field']}, noise {$h['signal_noise']}.\n"
            ."HF band ratings: {$bands}.\nKp over the last 24h (3-hourly): {$kp}.\n"
            .'NOAA alerts (24h): '.($alerts ?: 'none'),
        ];
    }

    private function locations(): array
    {
        $lines = [];
        foreach (Location::watched()->get() as $loc) {   // Here + Regulars only
            $w = Snapshot::get('weather', 'loc_'.$loc->id)?->data;
            if (! $w) {
                continue;
            }
            $c = $w['current'];
            $next = collect($w['hourly'])->take(12);
            $line = sprintf('%s%s (%s): now %.0f°C, wind %.0f kt gusting %.0f from %d°; next 12h temp %.0f–%.0f°C, max rain chance %d%%, wind %.0f–%.0f kt.',
                $loc->name, $loc->is_home ? ' [HOME]' : '', Carbon::now($loc->timezone)->format('D H:i'),
                $c['temp'], $c['wind'], $c['gust'], $c['dir'],
                $next->min('temp'), $next->max('temp'), $next->max('rain'), $next->min('wind'), $next->max('wind'));
            $lines[] = $line;
        }

        return [
            'You summarise weather for a dashboard. Give one short line per location (name first). '
            .'Then one line starting "Kite:" for the HOME location, judging kiteboarding: roughly 12-25 kt is rideable, '
            .'gusty or offshore wind is worse; mention the best time window in the next 12 hours if any. '
            .'Use °C, and also °F in brackets. Only use the data given. No preamble.',
            implode("\n", $lines),
        ];
    }
}
