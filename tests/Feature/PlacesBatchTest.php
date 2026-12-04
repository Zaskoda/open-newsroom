<?php

namespace Tests\Feature;

use App\Feeds\PlaceNews;
use App\Feeds\WikidataEvents;
use App\Feeds\Wikivoyage;
use App\Models\Headline;
use App\Models\Location;
use App\Models\PlaceEvent;
use App\Models\Snapshot;
use App\Models\WikiEvent;
use App\Services\DashboardData;
use App\Services\Lookup;
use App\Support\Happenings;
use App\Support\LongWay;
use App\Support\PlaceReports;
use App\Support\Sources;
use App\Support\Trip;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * The places batch (docs/SHOWS.md "The route" and "What a place report contains"; docs/SOURCES.md "Per place"):
 * the trip order, the per-place sources (Google News, Wikidata, Wikivoyage) with all HTTP faked, what a place report
 * says of them and within what limits, and the place page and the lookup carrying them.
 */
class PlacesBatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-11-30 18:00:00', 'UTC'));
        config(['engine.places.events.pause_ms' => 0]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function place(string $name, string $layer, float $lat, float $lon, string $cc, string $region, array $o = []): Location
    {
        return Location::create(['name' => $name, 'layer' => $layer, 'latitude' => $lat, 'longitude' => $lon, 'country' => $cc, 'region' => $region,
            'timezone' => $o['timezone'] ?? ($cc === 'MX' ? 'America/Regina' : 'America/Denver'), 'is_home' => $layer === 'here', 'is_active' => true] + $o);
    }

    // --- the route --------------------------------------------------------------------------------------------------

    public function test_the_trip_is_nearest_neighbour_improved_by_two_opt_from_the_start(): void
    {
        // nearest neighbour goes H C D B E A (down to B, out to E, all the way back to A); 2-opt swaps B and E
        $pts = array_map(fn ($k, $p) => ['key' => $k, 'lon' => $p[0], 'lat' => $p[1]], ['H', 'A', 'B', 'C', 'D', 'E'],
            [[0, 3], [0, 0], [1.5, 0], [0.5, 2], [1, 2], [2.5, 0.5]]);
        $order = Trip::order($pts, 'H');
        $nn = array_map(fn ($k) => $pts[array_search($k, ['H', 'A', 'B', 'C', 'D', 'E'])], ['H', 'C', 'D', 'B', 'E', 'A']);
        $this->assertSame(['H', 'C', 'D', 'E', 'B', 'A'], array_column($order, 'key'));
        $this->assertLessThan(Trip::length($nn), Trip::length($order));
        $this->assertSame(array_column($order, 'key'), array_column(Trip::order($pts, 'H'), 'key'));   // deterministic
        // another start: it comes first
        $this->assertSame('E', Trip::order($pts, 'E')[0]['key']);
    }

    public function test_places_of_one_region_stay_together(): void
    {
        // by distance alone the trip would go R1 R2 R1 R2; regions kept together it never goes back to a region it left
        $pts = [['key' => 'H', 'lat' => 0, 'lon' => 0, 'group' => 'home'], ['key' => 'a1', 'lat' => 0, 'lon' => 1, 'group' => 'A'],
            ['key' => 'b1', 'lat' => 0.2, 'lon' => 1.3, 'group' => 'B'], ['key' => 'a2', 'lat' => 0, 'lon' => 1.6, 'group' => 'A'],
            ['key' => 'b2', 'lat' => 0.2, 'lon' => 1.9, 'group' => 'B']];
        $groups = array_column(Trip::order($pts, 'H'), 'group');
        $this->assertSame('home', $groups[0]);
        $this->assertSame(array_values(array_unique($groups)), array_values(array_filter($groups, fn ($g, $i) => $i === 0 || $groups[$i - 1] !== $g, ARRAY_FILTER_USE_BOTH)));
    }

    public function test_the_rounds_start_at_home_and_travel_as_a_trip(): void
    {
        $this->place('Millbrook', 'here', 21.1068, -89.4529, 'MX', 'Prairie');
        $this->place('Riverton', 'regular', 20.9670, -89.6237, 'MX', 'Prairie');   // folded into Here
        $this->place('Phoenix', 'regular', 33.4484, -112.0740, 'US', 'Arizona');
        $this->place('Denver', 'regular', 39.7392, -104.9903, 'US', 'Colorado');
        $this->place('Austin', 'regular', 30.2672, -97.7431, 'US', 'Texas');
        $this->place('Lakeside', 'regular', 18.6770, -88.3920, 'MX', 'Quintana Roo');
        $this->place('Boulder', 'regular', 40.0150, -105.2705, 'US', 'Colorado');
        $this->place('Dallas', 'regular', 32.7767, -96.7970, 'US', 'Texas');
        $this->assertSame(['Millbrook', 'Lakeside', 'Austin', 'Dallas', 'Denver', 'Boulder', 'Phoenix'], array_map(fn ($l) => $l->name, PlaceReports::places()));
        $this->assertSame(['Riverton'], array_map(fn ($l) => $l->name, PlaceReports::folded()));
    }

    public function test_the_long_way_legs_are_trips_from_their_western_end(): void
    {
        $p = fn (int $id, string $name, float $lat, float $lon, string $group) => ['id' => $id, 'name' => $name, 'lat' => $lat, 'lon' => $lon,
            'sports' => ['snow'], 'group' => $group];
        $legs = LongWay::legs([$p(1, 'Breckenridge', 39.48, -106.04, 'US|Colorado'), $p(2, 'Stevens Pass', 47.74, -121.09, 'US|Washington'),
            $p(3, 'Keystone', 39.6, -105.95, 'US|Colorado'), $p(4, 'Whistler', 50.11, -122.95, 'CA|British Columbia'),
            $p(5, 'Crystal Mountain', 46.93, -121.47, 'US|Washington'), $p(6, 'Wolf Creek', 37.47, -106.79, 'US|Colorado')]);
        // Washington's two together, then Colorado's three (not Breckenridge, Wolf Creek, Keystone by longitude)
        $this->assertSame(['Whistler', 'Stevens Pass', 'Crystal Mountain', 'Keystone', 'Breckenridge', 'Wolf Creek'], array_column($legs['mountains'], 'name'));
    }

    // --- Google News per place --------------------------------------------------------------------------------------

    public function test_google_news_has_one_search_per_place_in_the_configured_layers(): void
    {
        $home = $this->place('Millbrook', 'here', 21.1, -89.45, 'MX', 'Prairie');
        $this->place('Denver', 'regular', 39.74, -104.99, 'US', 'Colorado');
        $ski = $this->place('Stevens Pass', 'favorite', 47.74, -121.09, 'US', 'Washington');
        $this->place('London', 'noticed', 51.5, -0.12, 'GB', 'England');
        $this->assertSame(['Millbrook', 'Denver', 'Stevens Pass'], PlaceNews::places()->pluck('name')->all());

        [$url, $lang] = PlaceNews::url($home);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame(['"Millbrook" Prairie when:7d', 'es-419', 'MX', 'MX:es-419', 'es'], [$q['q'], $q['hl'], $q['gl'], $q['ceid'], $lang]);
        [$url, $lang] = PlaceNews::url($ski);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame(['"Stevens Pass" Washington when:7d', 'en-US', 'US:en', 'en'], [$q['q'], $q['hl'], $q['ceid'], $lang]);
        $ski->update(['profile' => ['news_query' => '"Stevens Pass" ski']]);
        $this->assertSame('"Stevens Pass" ski', PlaceNews::query($ski->fresh()));

        config(['engine.places.news.layers' => ['here', 'regular', 'favorite', 'noticed']]);
        $this->assertSame(['Millbrook', 'Denver', 'Stevens Pass', 'London'], PlaceNews::places()->pluck('name')->all());
    }

    public function test_google_news_searches_a_few_places_a_run_and_keeps_the_outlet(): void
    {
        $this->place('Millbrook', 'here', 21.1, -89.45, 'MX', 'Prairie');
        $denver = $this->place('Denver', 'regular', 39.74, -104.99, 'US', 'Colorado');
        $this->place('Stevens Pass', 'favorite', 47.74, -121.09, 'US', 'Washington');
        $rss = '<?xml version="1.0"?><rss version="2.0"><channel><title>x</title>'
            .'<item><title>Snow closes I-70 near Denver - The Denver Post</title><link>https://news.google.com/rss/articles/1</link><guid>g1</guid>'
            .'<pubDate>Mon, 30 Nov 2026 15:00:00 GMT</pubDate><source url="https://www.denverpost.com">The Denver Post</source></item>'
            .'<item><title>Another story - KDVR</title><link>https://news.google.com/rss/articles/2</link><guid>g2</guid><pubDate>Mon, 30 Nov 2026 14:00:00 GMT</pubDate></item>'
            .'</channel></rss>';
        Http::fake(['news.google.com/*' => Http::response($rss, 200, ['Content-Type' => 'application/rss+xml'])]);
        $f = new PlaceNews('place_news', config('engine.sources.place_news'));

        $this->assertSame(4, $f->fetch());                 // two places this run (per_run), two items each
        Http::assertSentCount(2);
        $this->assertSame(2, $f->fetch());                 // the third place
        $this->assertSame(0, $f->fetch());                 // nobody due for two hours
        Http::assertSentCount(3);
        $h = Headline::where('location_id', $denver->id)->orderByDesc('published_at')->first();
        $this->assertSame(['Snow closes I-70 near Denver', 'The Denver Post', 'place_news', 'en'], [$h->title, $h->summary, $h->source_key, $h->language]);
        $this->assertSame('places', config('engine.sources.place_news.category'));
        $this->assertSame('aggregator', Sources::role('place_news'));
        $this->assertNotContains('place_news', DashboardData::sourcesIn('news'));
        $this->assertNotContains('place_news', DashboardData::sourcesIn('local'));
    }

    // --- Wikidata ------------------------------------------------------------------------------------------------------

    private function sparql(): array
    {
        $b = fn (string $q, string $label, string $class, array $o = []) => ['e' => ['type' => 'uri', 'value' => "http://www.wikidata.org/entity/{$q}"],
            'eLabel' => ['value' => $label], 'class' => ['value' => $class]] + array_map(fn ($v) => ['value' => $v], $o);

        return ['head' => ['vars' => []], 'results' => ['bindings' => [
            $b('Q1', 'Ski Fest', 'festival', ['start' => '2026-12-12T00:00:00Z', 'article' => 'https://en.wikipedia.org/wiki/Ski_Fest']),
            $b('Q2', 'Lights Parade', 'parade', ['day' => 'December 24']),
            $b('Q3', 'Summer Fair', 'fair', ['month' => '7']),
            $b('Q4', 'Film Festival', 'film festival', ['start' => '1987-01-01T00:00:00Z', 'last' => '2026-03-12T00:00:00Z']),
            $b('Q5', 'Old Conference', 'convention', ['start' => '2014-10-08T00:00:00Z']),          // a one-off, past
            $b('Q6', 'Pro Golf Open', 'golf tournament', ['month' => '6']),                          // sport
            $b('Q7', 'History Online', 'online exhibition'),                                          // not an event there
            $b('Q8', 'Q8', 'festival'),                                                               // no label
            $b('Q9', 'Town Marathon', 'annual event'),                                               // kept, undated
        ]]];
    }

    public function test_wikidata_events_are_parsed_with_their_next_date(): void
    {
        $ev = collect(WikidataEvents::parse($this->sparql(), now('America/Denver')))->keyBy('name');
        $this->assertSame(['Ski Fest', 'Lights Parade', 'Summer Fair', 'Film Festival', 'Town Marathon'], $ev->keys()->all());
        $this->assertSame(['2026-12-12', null, 'date'], [$ev['Ski Fest']['starts_on'], $ev['Ski Fest']['month'], $ev['Ski Fest']['data']['how']]);
        $this->assertSame('2026-12-24', $ev['Lights Parade']['starts_on']);
        $this->assertSame([null, 7, 'month'], [$ev['Summer Fair']['starts_on'], $ev['Summer Fair']['month'], $ev['Summer Fair']['data']['how']]);
        $this->assertSame([null, 3, 'editions'], [$ev['Film Festival']['starts_on'], $ev['Film Festival']['month'], $ev['Film Festival']['data']['how']]);
        $this->assertSame('https://www.wikidata.org/wiki/Q9', $ev['Town Marathon']['url']);
    }

    public function test_the_wikidata_fetcher_resolves_the_place_once_stores_events_and_tolerates_errors(): void
    {
        $ski = $this->place('Stevens Pass', 'favorite', 47.74, -121.09, 'US', 'Washington');
        $search = ['query' => ['search' => [['title' => 'Q3494853', 'snippet' => 'mountain pass in Washington State'], ['title' => 'Q7615484', 'snippet' => 'ski area in Washington, United States']]]];
        Http::fakeSequence('www.wikidata.org/*')->push($search);
        Http::fakeSequence('query.wikidata.org/*')->push($this->sparql())->push('slow down', 429, ['Retry-After' => '1000'])->push('broken', 500);
        $f = new WikidataEvents('place_events', config('engine.sources.place_events'));

        $this->assertSame(5, $f->fetch());
        $this->assertSame('Q7615484', $ski->fresh()->wikidata);    // the ski area, not the mountain pass
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'query.wikidata.org') && str_contains(urldecode($r->url()), 'wd:Q7615484'));
        $this->assertSame(5, PlaceEvent::where('location_id', $ski->id)->where('source', 'wikidata')->count());

        // a week later: the endpoint says slow down; nothing breaks, the events stay, the source waits
        Carbon::setTestNow(now()->addDays(8));
        $this->assertSame(0, $f->fetch());
        $this->assertSame(5, PlaceEvent::where('location_id', $ski->id)->count());
        $this->assertGreaterThan(time() + 900, Snapshot::get('place_events', 'state')->data['until']);
        $this->assertSame(0, $f->fetch());               // still waiting: no request
        Http::assertSentCount(3);
        // after the wait, a real error is reported (the source counts a failure) and the events still stay
        Carbon::setTestNow(now()->addHours(2));
        try {
            $f->fetch();
            $this->fail('an error should be reported');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Stevens Pass', $e->getMessage());
        }
        $this->assertSame(5, PlaceEvent::where('location_id', $ski->id)->count());
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($x) => str_contains($x[0]->url(), 'w/api.php'))->count());   // resolved once
    }

    // --- Wikivoyage ----------------------------------------------------------------------------------------------------

    public function test_wikivoyage_takes_the_events_section_and_its_listings(): void
    {
        $extract = "Intro text.\n\n== Understand ==\nA city.\n\n== Do ==\nLots to do.\n\n=== Tours ===\n Some Tour. Daily. Fun.\n\n=== Events ===\n"
            ."Festivals arranged by month. The mammoth South by Southwest festivals are in March. The Austin City Limits Festival is in October. And more.\n\n"
            ." ABC Kite Festival. March. The oldest kite festival.\n Lunar New Year Festival. February.\n Not a listing at all\n\n== Eat ==\nFood.";
        $s = Wikivoyage::section($extract, 3);
        $this->assertSame('Events', $s['heading']);
        $this->assertSame('Festivals arranged by month. The mammoth South by Southwest festivals are in March. The Austin City Limits Festival is in October.', $s['text']);
        $this->assertSame([['ABC Kite Festival', 3], ['Lunar New Year Festival', 2]], array_map(fn ($l) => [$l['name'], $l['month']], $s['listings']));
        // no events section: "Do"
        $this->assertSame(['Do', 'Lots to do.'], array_values(array_intersect_key(Wikivoyage::section("== Do ==\nLots to do.\n== Eat ==\nx"), ['heading' => 1, 'text' => 1])));
        $this->assertNull(Wikivoyage::section('No headings here.'));
    }

    public function test_wikivoyage_is_fetched_for_big_places_only(): void
    {
        $austin = $this->place('Austin', 'regular', 30.27, -97.74, 'US', 'Texas', ['timezone' => 'America/Chicago']);
        $this->place('Breckenridge', 'favorite', 39.48, -106.04, 'US', 'Colorado');   // a ski area: no guide
        $this->assertSame(['Austin'], Wikivoyage::places()->pluck('name')->all());
        $extract = str_repeat('Filler. ', 250)."\n== Do ==\n=== Events ===\nThe big festival is in March.\n Kite Day. March. Kites.\n== Eat ==\nx";
        Http::fake(['en.wikivoyage.org/*' => Http::response(['query' => ['pages' => [['title' => 'Austin', 'extract' => $extract]]]])]);
        (new Wikivoyage('place_guide', config('engine.sources.place_guide')))->fetch();
        $g = Snapshot::get('place_guide', 'loc_'.$austin->id)->data;
        $this->assertSame(['The big festival is in March.', 'From the Wikivoyage travel guide'], [$g['text'], $g['label']]);
        $this->assertSame(['Kite Day', 3], [PlaceEvent::where('source', 'wikivoyage')->value('name'), PlaceEvent::where('source', 'wikivoyage')->value('month')]);
    }

    // --- the place report ------------------------------------------------------------------------------------------------

    /** A place's facts as PlaceReports::facts gives them (quiet weather) with what is going on there. */
    private function facts(int $id, string $name, array $h): array
    {
        return ['id' => $id, 'name' => $name, 'label' => $name, 'here' => false, 'tz' => 'America/Denver', 'temp' => 5.0, 'code' => 0, 'humidity' => 50,
            'wind' => 3, 'today' => ['max' => 8, 'min' => -2], 'tomorrow' => ['max' => 9, 'min' => -1], 'wet_by' => null, 'frost' => false,
            'warnings' => [], 'notes' => [], 'happenings' => $h + ['news' => null, 'event' => null, 'holiday' => null]];
    }

    public function test_a_place_report_says_its_news_and_what_is_coming_within_its_limits(): void
    {
        $news = ['title' => 'Breckenridge opens its terrain park early after a week of snow storms across the high country of Summit County', 'outlet' => 'Summit Daily'];
        $event = ['name' => 'Breckenridge Festival of Film', 'when' => 'on December 12', 'when_short' => 'Dec 12', 'in_days' => 12];
        $holiday = ['name' => 'Christmas Day', 'date' => '2026-12-25', 'country' => 'US', 'country_name' => 'the United States'];
        $hol2 = ['name' => 'Founders Day', 'date' => '2026-12-01', 'country' => 'US', 'country_name' => 'the United States'];
        $plan = PlaceReports::plan([
            $this->facts(1, 'Breckenridge', ['news' => $news, 'event' => $event, 'holiday' => $holiday]),
            $this->facts(2, 'Keystone', ['holiday' => $hol2]),
            $this->facts(3, 'Vail', ['holiday' => $hol2]),
            $this->facts(4, 'Aspen', []),
        ], 'Monday', 'morning', false);
        $places = collect($plan)->whereIn('kind', ['place', 'quiet'])->values();
        $breck = $places[0];
        $this->assertSame('Summit Daily reports: Breckenridge opens its terrain park early. Coming up on December 12: Breckenridge Festival of Film.', $breck['local']);
        $this->assertCount(2, $breck['local_items']);                                      // two sentences at most: the holiday waits
        $this->assertSame('Tomorrow is Founders Day, a public holiday in the United States.', $places[1]['local']);
        // said once per country: Vail does not repeat it, and joins Aspen as quiet
        $this->assertSame('quiet', $places[2]['kind']);
        $this->assertSame([3, 4], $places[2]['ids']);
        foreach ($plan as $e) {
            $this->assertDoesNotMatchRegularExpression('/upstract|google news/i', $e['text'].' '.($e['local'] ?? ''));
            foreach (preg_split('/(?<=\.)\s+/', (string) ($e['local'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $sentence) {
                $this->assertLessThanOrEqual(24, str_word_count($sentence));
            }
        }
    }

    public function test_happenings_pick_named_news_from_a_real_outlet_events_and_holidays(): void
    {
        $breck = $this->place('Breckenridge', 'favorite', 39.48, -106.04, 'US', 'Colorado');
        $this->place('Keystone', 'favorite', 39.6, -105.95, 'US', 'Colorado');
        $mk = fn (string $title, string $outlet, int $hoursAgo, string $lang = 'en') => Headline::create(['source_key' => 'place_news', 'external_id' => sha1($title),
            'title' => $title, 'language' => $lang, 'summary' => $outlet, 'url' => 'https://news.google.com/x', 'published_at' => now()->subHours($hoursAgo), 'location_id' => $breck->id]);
        $mk('Ski season starts across the Rockies', 'Denver7', 1);                                         // does not name it
        $mk('Breckenridge town council votes on parking', 'Upstract', 2);                                  // an aggregator
        $mk('Breckenridge celebra la temporada', 'El Sol', 3, 'es');                                       // not in English yet
        $mk('Breckenridge town council approves new gondola parking', 'Summit Daily', 5);
        $mk('Breckenridge brewery wins award', 'Old Paper', 80);                                          // too old to say
        WikiEvent::create(['date' => now()->toDateString(), 'text' => 'An avalanche near Colorado ski resorts buries two people.', 'hash' => 'w1',
            'links' => ['Colorado'], 'sources' => [['name' => 'Reuters', 'url' => 'https://reuters.com/x']]]);   // region shared: not Breckenridge's
        PlaceEvent::create(['location_id' => $breck->id, 'name' => 'Ullr Fest', 'month' => 1, 'source' => 'wikidata']);
        PlaceEvent::create(['location_id' => $breck->id, 'name' => 'Festival of Film', 'starts_on' => '2026-12-12', 'source' => 'wikidata']);
        PlaceEvent::create(['location_id' => $breck->id, 'name' => 'Old Fair', 'starts_on' => '2026-10-01', 'source' => 'wikidata']);
        Snapshot::put('place_holidays', 'US-2026', [['date' => '2026-12-05', 'name' => 'A County Day', 'global' => false],
            ['date' => '2026-12-08', 'name' => 'Feast Day', 'localName' => 'Feast Day', 'global' => true],
            ['date' => '2026-12-25', 'name' => 'Christmas Day', 'localName' => 'Christmas Day', 'global' => true]]);

        $h = Happenings::gather($breck);
        $this->assertSame(['Breckenridge town council approves new gondola parking', 'Summit Daily'], [$h['news']['title'], $h['news']['outlet']]);
        $this->assertSame(['Festival of Film', 'Ullr Fest'], array_column($h['events'], 'name'));
        $this->assertSame('Festival of Film', $h['event']['name']);
        $this->assertSame('in January', $h['events'][1]['when']);
        $this->assertSame('Feast Day', $h['holiday']['name']);                           // national, within 14 days (Christmas is 25 days out)
        $this->assertNotContains('Upstract', array_column($h['headlines'], 'outlet'));
    }

    public function test_the_long_way_round_adds_one_sentence_a_place_and_no_more_than_its_cap(): void
    {
        config(['engine.places.long_way_max' => 1]);
        $p = fn (int $id, string $name, float $lon) => ['id' => $id, 'name' => $name, 'lat' => 0.0, 'lon' => $lon, 'tz' => 'UTC', 'sports' => [], 'temp' => 10.0,
            'code' => 0, 'warning' => ['event' => 'Wind Advisory', 'until' => null], 'snow' => null, 'surf' => null, 'wind' => null, 'dive' => null,
            'normal' => null, 'aqi' => null, 'swing' => null, 'wet_by' => null,
            'happenings' => ['news' => ['title' => "Big news from {$name} today about the harbour", 'outlet' => 'The Paper'], 'event' => null, 'holiday' => null]];
        $lines = collect(LongWay::script([$p(1, 'Lisbon', -9), $p(2, 'Berlin', 13)]))->where('kind', 'place')->values();
        $this->assertSame('Lisbon: a wind advisory; 10 degrees. The Paper reports: Big news from Lisbon today about the harbour.', $lines[0]['text']);
        $this->assertSame('Berlin: a wind advisory; 10 degrees.', $lines[1]['text']);
    }

    // --- the page and the lookup -----------------------------------------------------------------------------------------

    public function test_the_place_page_and_the_lookup_carry_coming_up_and_local_news(): void
    {
        Http::fake();
        $breck = $this->place('Breckenridge', 'favorite', 39.48, -106.04, 'US', 'Colorado');
        Headline::create(['source_key' => 'place_news', 'external_id' => 'x1', 'title' => 'Breckenridge approves gondola parking', 'language' => 'en',
            'summary' => 'Summit Daily', 'published_at' => now()->subHours(3), 'location_id' => $breck->id]);
        PlaceEvent::create(['location_id' => $breck->id, 'name' => 'Festival of Film', 'starts_on' => '2026-12-12', 'source' => 'wikidata']);
        Snapshot::put('place_guide', 'loc_'.$breck->id, ['text' => 'Ullr Fest in January is the big one.', 'heading' => 'Events', 'title' => 'Breckenridge',
            'url' => 'https://en.wikivoyage.org/wiki/Breckenridge', 'label' => 'From the Wikivoyage travel guide']);

        $this->get("/locations/{$breck->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Location')
            ->where('data.happenings.events.0.name', 'Festival of Film')
            ->where('data.happenings.headlines.0.outlet', 'Summit Daily')
            ->where('data.happenings.guide.label', 'From the Wikivoyage travel guide'));

        $text = app(Lookup::class)->run(['places' => [$breck->id]], 'what is on in Breckenridge?', 'full');
        $this->assertStringContainsString('Coming up (recurring events from Wikidata and the Wikivoyage guide', $text);
        $this->assertStringContainsString('Festival of Film (12 Dec)', $text);
        $this->assertStringContainsString('Breckenridge approves gondola parking (Summit Daily', $text);
        $this->assertStringContainsString('a guide\'s description, not news', $text);
        $this->assertStringNotContainsString('Coming up', app(Lookup::class)->run(['places' => [$breck->id]], 'x', 'public'));
    }
}
