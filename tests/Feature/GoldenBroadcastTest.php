<?php

namespace Tests\Feature;

use App\Jobs\ProduceBroadcast;
use App\Models\Baseline;
use App\Models\Event;
use App\Models\Headline;
use App\Models\Location;
use App\Models\Metric;
use App\Models\Snapshot;
use App\Models\Story;
use App\Models\StoryItem;
use App\Services\Analyst;
use App\Services\DashboardData;
use App\Services\Narrator;
use App\Support\Cast;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The golden script (Open Newsroom plan, Phase 1 step 1): one full edition built from a fixed world (a fixed clock, fixed
 * data, the random numbers seeded, the model answering by rule) and compared, line by line, with a stored copy. It also
 * keeps every prompt sent to the model. Moving code into packs and segment classes must not change a word of either.
 *
 * When a change is MEANT to alter the show: run with GOLDEN_UPDATE=1 to rewrite the stored copies, then read the diff
 * of tests/golden/ before committing.
 */
class GoldenBroadcastTest extends TestCase
{
    use RefreshDatabase;

    private int $storyId = 0;

    private const TZ = 'America/Regina';

    private int $n = 0;

    /** @var list<array{task: string, system: string, user: string}> */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::fake(function (Request $r) {
            if (! str_ends_with($r->url(), '/api/complete')) {
                return Http::response([], 200);   // the voice studio, the notices, anything else: nothing leaves the test
            }
            $this->asked[] = ['task' => $r['task'], 'system' => $r['system'], 'user' => $r['user']];

            return Http::response(['content' => json_encode(self::answer($r['user'])), 'model' => 'golden', 'provider' => 'test', 'seconds' => 0.0]);
        });
    }

    /** The model, by rule: every writing task gets an answer built from the first line of what it was given. */
    private static function answer(string $user): array
    {
        $first = trim(strtok($user, "\n"));
        $subject = preg_replace('/^[A-Z ]+:\s*/', '', $first);

        return ['headline' => "{$subject}.", 'report' => "Report on {$subject}. Second sentence.", 'has_update' => true,
            'text' => "Said about {$subject}.", 'line' => "Said about {$subject}.", 'summary' => "Summary of {$subject}.", 'items' => []];
    }

    /** The world on a given day: every desk, followed stories, markets, weather, space, the planet, the cyber data. */
    private function world(bool $quiet = false): void
    {
        $home = Location::create(['name' => 'Millbrook', 'latitude' => 21.1, 'longitude' => -89.45, 'timezone' => self::TZ,
            'layer' => 'here', 'is_home' => true, 'is_active' => true, 'country' => 'MX']);
        $t = now(self::TZ)->startOfDay()->getTimestamp();
        Snapshot::put('weather', 'loc_'.$home->id, ['current' => ['temp' => 27, 'feels' => 30, 'code' => 1, 'humidity' => 70, 'wind' => 8, 'gust' => 12],
            'daily' => [['t' => $t, 'max' => 32, 'min' => 21, 'rain' => 10, 'code' => 1], ['t' => $t + 86400, 'max' => 31, 'min' => 20, 'rain' => 40, 'code' => 2]]]);

        if ($quiet) {   // a slow news day: the smaller desks and the leftovers get their turn
            $this->story('New malaria vaccine cuts deaths by half in trial', 'health', 8, [], ['bbc_science', 'nature_news']);
            $this->story('Chipmaker unveils faster AI processor', 'tech', 7, [], ['ars_technica']);
            $this->story('Hospital network hit by ransomware attack', 'cyber', 6.5, [], ['bleepingcomputer']);
            $this->story('Museum returns looted bronzes to Nigeria', 'other', 5.5, ['countries' => ['Nigeria']], ['guardian_world']);
            $this->story('Chef wins top prize for street food', 'culture', 5, ['countries' => ['Thailand']], ['guardian_world']);
            $this->followed('The Louvre heist', 'other', 6, 'flora', ['countries' => ['France']]);
        } else {
            $this->story('Ceasefire talks resume in Geneva', 'conflict', 9.5, ['places' => ['Geneva'], 'countries' => ['Switzerland']], ['bbc_world', 'aljazeera']);
            $this->story('Britain calls a general election', 'politics', 9, ['countries' => ['United Kingdom']], ['bbc_world']);
            $this->story('Senate passes the budget bill', 'politics', 8.5, ['countries' => ['United States of America']], ['npr_news']);
            $this->story('Floods displace thousands in southern Brazil', 'disaster', 8, ['countries' => ['Brazil']], ['reuters_world']);
            $this->story('New malaria vaccine cuts deaths by half in trial', 'health', 8, [], ['bbc_science']);
            $this->story('Chipmaker unveils faster AI processor', 'tech', 7, [], ['ars_technica']);
            $this->story('Hospital network hit by ransomware attack', 'cyber', 6.5, [], ['bleepingcomputer']);
            $this->story('Museum returns looted bronzes to Nigeria', 'other', 5.5, ['countries' => ['Nigeria']], ['guardian_world']);
            $this->followed('SpaceX launches more Starlink satellites', 'science', 7.5, 'jag');
            $this->followed('Mexico central bank cuts its rate again', 'economy', 7, 'buff', ['countries' => ['Mexico']]);
            $this->story('Old strike at the port ends', 'society', 5, ['last_aired_at' => now()->subHours(8), 'written_at' => now()->subHours(9),
                'reporter' => 'kai', 'followed_since' => now()->subDay(), 'aired' => [['broadcast' => 1, 'edition' => 'evening', 'at' => now()->toIso8601String(),
                    'speaker' => 'x', 'text' => 'Old strike at the port ends, officials said.']]]);
        }

        $at = now()->subMinutes(20)->getTimestamp();
        $q = fn ($sym, $name, $price, $pct, $tz = 'America/New_York') => ['symbol' => $sym, 'name' => $name, 'price' => $price, 'change_pct' => $pct, 'at' => $at, 'exchange_tz' => $tz];
        Snapshot::put('markets', 'quotes', [$q('MXN=X', 'USD/MXN', 18.2, 0.1), $q('GC=F', 'Gold', 3650, -0.6), $q('^IXIC', 'Nasdaq', 24000, 1.3),
            $q('CL=F', 'Oil (WTI)', 70, 2.1), $q('^MXX', 'IPC Mexico', 60000, 0.5, 'America/Mexico_City'), $q('^GSPC', 'S&P 500', 7000, 0.4), $q('BTC-USD', 'Bitcoin', 91000, -1.2, 'UTC')]);
        Snapshot::put('fear_greed', 'current', ['value' => 18, 'label' => 'Extreme Fear', 'yesterday' => 30]);
        Snapshot::put('mempool', 'current', ['fees' => ['fastestFee' => 48], 'height' => 925301]);
        Baseline::create(['name' => 'btc_fee_fast', 'location_id' => null, 'hour' => null, 'mean' => 6, 'sd' => 4, 'p10' => 2, 'p90' => 12, 'n' => 500, 'computed_at' => now()]);

        Snapshot::put('hamqsl', 'current', ['sunspots' => 112, 'solar_flux' => 151, 'xray' => 'C1.2']);
        Metric::create(['source_key' => 'swpc', 'name' => 'kp_index', 'value' => 2.33, 'observed_at' => now()->subHour()]);
        Snapshot::put('launches', 'upcoming', [['id' => 'a', 'name' => 'Falcon 9 Block 5 | Starlink Group 10-5', 'net' => now()->addDays(2)->toIso8601String(),
            'status' => 'Go', 'provider' => 'SpaceX', 'rocket' => 'Falcon 9 Block 5', 'mission' => 'Starlink Group 10-5', 'location' => 'Cape Canaveral SFS, FL, USA',
            'latitude' => 28.5, 'longitude' => -80.6]]);
        Snapshot::put('planet', 'vitals', ['enso' => ['oni' => 0.6, 'state' => 'weak El Niño', 'season' => 'SON 2026'], 'co2' => ['ppm' => 427.1, 'change' => 2.4],
            'ice_north' => ['mkm2' => 9.8, 'anomaly' => -0.9], 'coral' => ['level' => 1, 'alert' => 'Watch', 'dhw' => 1.2]]);

        Event::create(['kind' => 'outage', 'title' => 'GitHub: Degraded performance for Actions', 'severity' => 2, 'occurred_at' => now()->subHours(3),
            'source_key' => 'status', 'external_id' => 'o1', 'data' => ['provider' => 'GitHub', 'active' => true]]);
        Event::create(['kind' => 'quake', 'title' => 'M 5.9 - 120 km SW of Tonga', 'severity' => 2, 'occurred_at' => now()->subHours(5),
            'source_key' => 'usgs', 'external_id' => 'q1', 'latitude' => -21.9, 'longitude' => -175.9, 'data' => ['mag' => 5.9, 'place' => '120 km SW of Tonga']]);
    }

    private function story(string $title, string $kind, float $importance, array $more = [], array $sources = ['bbc_world']): Story
    {
        // ids given, not counted: PostgreSQL and MySQL do not reset their counters when a test's transaction rolls back,
        // and a story's id seeds how its hand-off is phrased
        $s = Story::create($more + ['id' => ++$this->storyId, 'title' => $title, 'kind' => $kind, 'known' => ["{$title}, officials said.", 'A second fact about it.'],
            'first_seen_at' => now()->subHours(6), 'last_seen_at' => now()->subHour(), 'confirmed_at' => now(), 'written_at' => now()->subMinutes(30),
            'importance' => $importance, 'status' => 'steady']);
        foreach ($sources as $src) {
            $h = Headline::create(['source_key' => $src, 'external_id' => 'h'.(++$this->n), 'title' => "{$title} ({$src})", 'published_at' => now()->subHours(2)]);
            StoryItem::create(['story_id' => $s->id, 'item_type' => 'headline', 'item_id' => $h->id]);
        }

        return $s;
    }

    private function followed(string $title, string $kind, float $importance, string $reporter, array $more = []): Story
    {
        return $this->story($title, $kind, $importance, $more + ['last_aired_at' => now()->subHours(8), 'developed_at' => now()->subHour(),
            'reporter' => $reporter, 'followed_since' => now()->subDay(), 'aired' => [['broadcast' => 1, 'edition' => 'evening',
                'at' => now()->subHours(8)->toIso8601String(), 'speaker' => 'x', 'text' => "{$title}, earlier."]]]);
    }

    /** The script as ProduceBroadcast::script builds it, with the model path (not a hand-written edition). */
    private function script(string $edition): array
    {
        mt_srand(20261203);
        $job = new ProduceBroadcast($edition);
        $r = new \ReflectionClass($job);
        $r->getProperty('cast')->setValue($job, Cast::forEdition($edition));
        $r->getProperty('looks')->setValue($job, []);

        return $r->getMethod('script')->invoke($job, app(Analyst::class), app(DashboardData::class), app(Narrator::class), $edition, now(self::TZ), self::TZ);
    }

    private function golden(string $name, array $segments): void
    {
        $dir = base_path('tests/golden');
        $out = ['segments' => $segments, 'prompts' => $this->asked];
        $json = json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
        $file = "{$dir}/{$name}.json";
        if (getenv('GOLDEN_UPDATE') || ! is_file($file)) {
            @mkdir($dir, 0775, true);
            file_put_contents($file, $json);
            $this->markTestIncomplete("golden copy written: tests/golden/{$name}.json (read it, then commit)");
        }
        if (file_get_contents($file) !== $json) {
            file_put_contents("{$dir}/{$name}.actual.json", $json);
            $this->fail("the {$name} script or its prompts changed: diff tests/golden/{$name}.json tests/golden/{$name}.actual.json "
                .'(if the change is meant, run with GOLDEN_UPDATE=1)');
        }
        @unlink("{$dir}/{$name}.actual.json");
        $this->assertTrue(true);
    }

    public function test_a_weekday_morning_edition_is_word_for_word_the_golden_copy(): void
    {
        $this->travelTo(Carbon::parse('2026-11-18 09:05', self::TZ));   // a Wednesday
        $this->world();
        $this->golden('broadcast-weekday-morning', $this->script('morning'));
    }

    public function test_a_quiet_weekday_evening_edition_is_word_for_word_the_golden_copy(): void
    {
        $this->travelTo(Carbon::parse('2026-11-19 17:35', self::TZ));   // a Thursday
        $this->world(quiet: true);
        $this->golden('broadcast-quiet-evening', $this->script('evening'));
    }

    public function test_a_weekend_evening_edition_is_word_for_word_the_golden_copy(): void
    {
        $this->travelTo(Carbon::parse('2026-11-21 17:35', self::TZ));   // a Saturday: the weekend crew, the weekly vitals
        $this->world();
        $this->golden('broadcast-weekend-evening', $this->script('evening'));
    }
}
