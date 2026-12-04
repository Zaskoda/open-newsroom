<?php

namespace Tests\Feature;

use App\Jobs\ProduceBroadcast;
use App\Jobs\ProducePlaceReports;
use App\Models\Broadcast;
use App\Models\Event;
use App\Models\Headline;
use App\Models\Location;
use App\Models\Metric;
use App\Models\Snapshot;
use App\Models\Story;
use App\Models\StoryItem;
use App\Models\StoryScope;
use App\Services\Analyst;
use App\Services\DashboardData;
use App\Services\Narrator;
use App\Support\Cast;
use App\Support\Vitals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The news edition's running order and words after the 2026-11-30 notes: earth and space weather apart, the desks
 * (science and health, technology, the cyber report), the vitals only when they change, markets said in the card's
 * order, launches, the hand-off with a short title and the running order, breadth, the opening's "prepared", the spots in
 * The Rounds, and the pause control only on the web player. Hand-written editions ($written): no model calls.
 */
class BroadcastScriptTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'America/Regina';

    private Location $home;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::fake();   // the analyst, the voice studio, the notices: nothing leaves the test
        $this->travelTo(now(self::TZ)->setTime(9, 5));   // the morning edition
        $this->home = Location::create(['name' => 'Millbrook', 'latitude' => 21.1, 'longitude' => -89.45, 'timezone' => self::TZ,
            'layer' => 'here', 'is_home' => true, 'is_active' => true, 'country' => 'MX']);
        $t = now(self::TZ)->startOfDay()->getTimestamp();
        Snapshot::put('weather', 'loc_'.$this->home->id, ['current' => ['temp' => 27, 'feels' => 30, 'code' => 1, 'humidity' => 70, 'wind' => 8, 'gust' => 12],
            'daily' => [['t' => $t, 'max' => 32, 'min' => 21, 'rain' => 10, 'code' => 1], ['t' => $t + 86400, 'max' => 31, 'min' => 20, 'rain' => 40, 'code' => 2]]]);
    }

    /** The script of a hand-written edition (no analyst calls), as ProduceBroadcast::script builds it. */
    private function script(array $written = [], string $edition = 'morning'): array
    {
        $job = new ProduceBroadcast($edition, ['model' => 'test'] + $written);
        $r = new \ReflectionClass($job);
        $r->getProperty('cast')->setValue($job, Cast::forEdition($edition));
        $r->getProperty('looks')->setValue($job, []);

        return $r->getMethod('script')->invoke($job, app(Analyst::class), app(DashboardData::class), app(Narrator::class), $edition, now(self::TZ), self::TZ);
    }

    private function story(string $title, string $kind, float $importance, array $more = []): Story
    {
        return Story::create($more + ['title' => $title, 'kind' => $kind, 'known' => ["{$title}, officials said."], 'first_seen_at' => now()->subHours(6),
            'last_seen_at' => now()->subHour(), 'confirmed_at' => now(), 'written_at' => now()->subMinutes(30), 'importance' => $importance, 'status' => 'steady']);
    }

    private function headline(Story $s, string $source, string $title): void
    {
        $h = Headline::create(['source_key' => $source, 'external_id' => 'h'.(++$this->n), 'title' => $title, 'published_at' => now()->subHours(2)]);
        StoryItem::create(['story_id' => $s->id, 'item_type' => 'headline', 'item_id' => $h->id]);
    }

    private function seg(array $segs, string $key): ?array
    {
        return collect($segs)->firstWhere('key', $key);
    }

    private function vitals(string $season = 'SON 2026'): array
    {
        $v = ['enso' => ['oni' => 0.6, 'state' => 'weak El Niño', 'season' => $season], 'co2' => ['ppm' => 427.1, 'change' => 2.4],
            'ice_north' => ['mkm2' => 9.8, 'anomaly' => -0.9], 'coral' => ['level' => 1, 'alert' => 'Watch', 'dhw' => 1.2]];
        Snapshot::put('planet', 'vitals', $v);

        return $v;
    }

    public function test_earth_and_space_weather_then_the_desks_each_with_its_own_presenter(): void
    {
        $w = $this->story('Ceasefire talks resume in Geneva', 'conflict', 9, ['places' => ['Geneva'], 'countries' => ['Switzerland']]);
        $sci = $this->story('New malaria vaccine cuts deaths by half in trial', 'health', 8);
        $tech = $this->story('Chipmaker unveils faster AI processor', 'tech', 7);
        $cyber = $this->story('Hospital network hit by ransomware attack', 'cyber', 6);
        Snapshot::put('hamqsl', 'current', ['sunspots' => 112, 'solar_flux' => 151, 'xray' => 'C1.2']);
        Metric::create(['source_key' => 'swpc', 'name' => 'kp_index', 'value' => 2.33, 'observed_at' => now()->subHour()]);
        Snapshot::put('launches', 'upcoming', [['id' => 'a', 'name' => 'Falcon 9 Block 5 | Starlink Group 10-5', 'net' => now()->addDays(2)->toIso8601String(),
            'status' => 'Go', 'provider' => 'SpaceX', 'rocket' => 'Falcon 9 Block 5', 'mission' => 'Starlink Group 10-5', 'location' => 'Cape Canaveral SFS, FL, USA',
            'latitude' => 28.5, 'longitude' => -80.6]]);
        Event::create(['kind' => 'outage', 'title' => 'GitHub: Degraded performance for Actions', 'severity' => 2, 'occurred_at' => now()->subHours(3),
            'source_key' => 'status', 'external_id' => 'o1', 'data' => ['provider' => 'GitHub', 'active' => true]]);
        $written = [];
        foreach ([$w, $sci, $tech, $cyber] as $s) {
            $written["story-{$s->id}"] = [$s->title.'.', "Report on {$s->title}."];
        }

        $segs = $this->script($written);
        $keys = array_column($segs, 'key');
        $this->assertSame(['open', 'weather', 'space', 'desk-world', 'desk-science', 'desk-tech', 'desk-cyber', 'close'], $keys);

        $cast = Cast::forEdition('morning');
        $this->assertSame('Luna Ringtail', $cast['space']['name']);
        $this->assertSame('Space weather', $cast['space']['role']);
        $this->assertSame('Penny Golin', $cast['cyber']['name']);
        $this->assertSame('Axel Lotl', $cast['tech']['name']);
        $this->assertContains($cast['science']['name'], ['Octavia Inkwell', 'Hedy Hogarth']);

        $speakers = fn (string $k) => array_values(array_unique(array_column($this->seg($segs, $k)['lines'], 'speaker')));
        $this->assertSame(['anchor', 'weather'], $speakers('weather'));
        $this->assertSame(['anchor', 'space'], $speakers('space'));
        $this->assertSame(['anchor', 'science'], $speakers('desk-science'));
        $this->assertSame(['anchor', 'tech'], $speakers('desk-tech'));
        $this->assertSame(['anchor', 'cyber'], $speakers('desk-cyber'));
        $this->assertStringContainsString('Penny Golin', $this->seg($segs, 'desk-cyber')['lines'][0]['text']);
        $this->assertSame('Cyber report', $this->seg($segs, 'desk-cyber')['title']);

        // the sky is not in the weather any more; the Sun, the field and the launches are in space weather
        $weather = implode(' ', array_column($this->seg($segs, 'weather')['lines'], 'text'));
        $this->assertStringNotContainsString('sunspots', $weather);
        $space = $this->seg($segs, 'space')['lines'];
        $this->assertStringContainsString('112 sunspots', $space[1]['text']);
        $launch = collect($space)->firstWhere('chyron', 'Rocket launches');
        $this->assertNotNull($launch);
        $this->assertStringContainsString('Falcon 9', $launch['text']);
        $this->assertStringContainsString('Starlink Group 10-5', $launch['text']);

        // the cyber report: the day's data first (counts and the notable), then the cyber story
        $cy = $this->seg($segs, 'desk-cyber')['lines'];
        $this->assertSame('The day online', $cy[1]['chyron']);
        $this->assertStringContainsString('GitHub', $cy[1]['text']);
        $this->assertSame('tiles', $cy[1]['visuals'][0]['type']);
        $this->assertSame($cyber->id, $cy[2]['story_id']);
    }

    public function test_a_quiet_day_online_is_one_line_and_no_data_at_all_is_nothing(): void
    {
        $segs = $this->script();
        $this->assertNull($this->seg($segs, 'desk-cyber'));
        Event::create(['kind' => 'kev', 'title' => 'Actively exploited: Old Product (CVE-2020-1)', 'severity' => 1, 'occurred_at' => now()->subDays(30),
            'source_key' => 'cisa_kev', 'external_id' => 'k1']);
        $cy = $this->seg($this->script(), 'desk-cyber');
        $this->assertCount(2, $cy['lines']);
        $this->assertStringStartsWith('A quiet day online', $cy['lines'][1]['text']);
    }

    public function test_the_vitals_air_once_then_only_when_one_changes_or_a_week_has_passed(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-16 09:05', self::TZ));   // a Monday: "three days later" must stay a weekday
        $said = fn (array $segs) => collect($this->seg($segs, 'weather')['lines'] ?? [])->contains(fn ($l) => ($l['chyron'] ?? '') === 'Earth and systems');
        $v = $this->vitals();
        $this->assertTrue($said($this->script()));
        Vitals::markAired($v);   // what handle() does once the edition is ready
        $this->assertFalse($said($this->script()), 'nothing changed: not again');

        $this->travel(3)->days();
        $v['co2']['ppm'] = 427.6;   // half a ppm: not a change worth saying
        Snapshot::put('planet', 'vitals', $v);
        $this->assertFalse($said($this->script()));

        $v = $this->vitals('OND 2026');   // a new monthly El Niño reading
        $this->assertTrue($said($this->script()));
        Vitals::markAired($v);
        $this->assertFalse($said($this->script()));

        $this->travel(7)->days();   // a weekday a week later: still nothing
        $this->assertFalse($said($this->script()), 'the weekly telling waits for the weekend');
        $this->travelTo(now('America/Regina')->next(\Carbon\CarbonInterface::SATURDAY)->setTime(9, 0));
        $this->assertTrue($said($this->script()), 'once a week, on the first weekend edition');
        Vitals::markAired($v);
        $this->travelTo(now('America/Regina')->next(\Carbon\CarbonInterface::SUNDAY)->setTime(17, 30));
        $this->assertFalse($said($this->script()), 'not again on the Sunday');
    }

    public function test_weekend_editions_have_the_weekend_crew_and_weekdays_never_do(): void
    {
        $sat = now('America/Regina')->next(\Carbon\CarbonInterface::SATURDAY)->setTime(9, 0);
        $mon = $sat->copy()->addDays(2);
        $weekendPeople = collect(Cast::people())->where('shift', 'weekend')->keys()->all();
        $this->assertCount(5, $weekendPeople);
        mt_srand(1);
        $seen = [];
        foreach (range(1, 40) as $i) {
            foreach (Cast::forEdition('morning', $mon) as $role => $p) {
                $this->assertNotContains($p['id'], $weekendPeople, "weekday {$role}");
            }
            foreach (Cast::forEdition('evening', $sat) as $role => $p) {
                $seen[$p['id']] = true;
            }
        }
        $this->assertEmpty(array_diff($weekendPeople, array_keys($seen)), 'every weekend reporter works weekends');
    }

    public function test_the_markets_are_said_in_the_order_of_their_card_bitcoin_first(): void
    {
        config(['newsroom.markets' => ['BTC-USD', '^GSPC', '^IXIC', '^MXX', 'CL=F', 'GC=F', 'MXN=X']]);   // the card's order: the pack's
        $at = now()->subMinutes(20)->getTimestamp();
        $q = fn ($sym, $name, $price, $pct, $tz = 'America/New_York') => ['symbol' => $sym, 'name' => $name, 'price' => $price, 'change_pct' => $pct, 'at' => $at, 'exchange_tz' => $tz];
        Snapshot::put('markets', 'quotes', [$q('MXN=X', 'USD/MXN', 18.2, 0.1), $q('GC=F', 'Gold', 3650, -0.6), $q('^IXIC', 'Nasdaq', 24000, 1.3),
            $q('CL=F', 'Oil (WTI)', 70, 2.1), $q('^MXX', 'IPC Mexico', 60000, 0.5, 'America/Mexico_City'), $q('^GSPC', 'S&P 500', 7000, 0.4), $q('BTC-USD', 'Bitcoin', 91000, -1.2, 'UTC')]);
        $m = $this->seg($this->script(), 'markets');
        $card = array_column(collect($m['lines'])->firstWhere('speaker', 'business')['visuals'][0]['quotes'], 'symbol');
        $this->assertSame(['BTC-USD', '^GSPC', '^IXIC', '^MXX', 'CL=F', 'GC=F', 'MXN=X'], $card);
        $text = collect($m['lines'])->firstWhere('speaker', 'business')['text'];
        $said = ['BTC-USD' => 'Bitcoin', '^GSPC' => 'S&P 500', '^IXIC' => 'Nasdaq', '^MXX' => 'IPC', 'CL=F' => 'oil', 'GC=F' => 'gold', 'MXN=X' => 'peso'];
        $at = array_map(fn ($sym) => mb_stripos($text, $said[$sym]), $card);
        $this->assertNotContains(false, $at, $text);
        $sorted = $at;
        sort($sorted);
        $this->assertSame($sorted, $at, "spoken order differs from the card: {$text}");
        $this->assertSame(0, $at[0]);
    }

    /** A followed story with news since it was last on air, with its field reporter. */
    private function followed(string $title, string $kind, float $importance, string $reporter, array $more = []): Story
    {
        return $this->story($title, $kind, $importance, $more + ['last_aired_at' => now()->subHours(8), 'developed_at' => now()->subHour(),
            'reporter' => $reporter, 'followed_since' => now()->subDay(), 'aired' => [['broadcast' => 1, 'edition' => 'evening', 'at' => now()->subHours(8)->toIso8601String(), 'speaker' => 'x', 'text' => "{$title}, earlier."]]]);
    }

    /** Every line about a story, across the edition: story id => [segment key, speaker]… */
    private function toldWhere(array $segs): array
    {
        $out = [];
        foreach ($segs as $sg) {
            foreach ($sg['lines'] as $l) {
                if (! empty($l['story_id'])) {
                    $out[$l['story_id']][] = [$sg['key'], $l['speaker']];
                }
            }
        }

        return $out;
    }

    public function test_a_followed_story_is_told_at_the_end_of_its_desk_by_its_field_reporter_over_the_desks_running_order(): void
    {
        $own = $this->story('Telescope finds water on a distant planet', 'science', 9);
        // "launches" is a verb: the short title does not read after "about", so the hand-off is always the plain form
        $f = $this->followed('SpaceX launches more Starlink satellites', 'science', 8, 'jag');
        $segs = $this->script(["story-{$own->id}" => ['A.', 'Water was found.'], "update-{$f->id}" => ['An update on Starlink.', 'Another batch went up.']]);

        $this->assertNull($this->seg($segs, 'following'), 'no separate following segment any more');
        $sci = $this->seg($segs, 'desk-science')['lines'];
        $this->assertSame(['anchor', 'science', 'anchor', 'field:jag'], array_column($sci, 'speaker'));
        $this->assertSame($own->id, $sci[1]['story_id']);
        $this->assertSame($f->id, $sci[3]['story_id']);
        $this->assertStringEndsWith("And an update on a story we're following: here's Jag Wire with SpaceX launches more Starlink satellites.", $sci[2]['text']);
        $this->assertStringStartsWith('Thanks, ', $sci[2]['text']);
        $this->assertStringStartsWith('Following · day 2 · update 2', $sci[3]['kicker']);
        $this->assertContains('field', $sci[3]['tags']);
        // the running order: own, then followed (marked), on the desk's toss and again on the hand-off
        $this->assertSame(['type' => 'rundown', 'heading' => 'Science & health', 'items' => ['Telescope finds water on a distant planet', 'SpaceX launches more Starlink satellites'],
            'at' => 0, 'marks' => [null, 'following']], $sci[0]['visuals'][0]);
        $this->assertSame(1, $sci[2]['visuals'][0]['at']);
        $this->assertSame('rundown', $sci[2]['visuals'][0]['type']);
    }

    public function test_a_followed_economy_story_is_told_after_the_market_prices(): void
    {
        $at = now()->subMinutes(20)->getTimestamp();
        Snapshot::put('markets', 'quotes', [['symbol' => 'BTC-USD', 'name' => 'Bitcoin', 'price' => 91000, 'change_pct' => -1.2, 'at' => $at, 'exchange_tz' => 'UTC'],
            ['symbol' => '^GSPC', 'name' => 'S&P 500', 'price' => 7000, 'change_pct' => 0.4, 'at' => $at, 'exchange_tz' => 'America/New_York']]);
        $own = $this->story('Oil exporters agree to raise output', 'economy', 9);
        $f = $this->followed('Mexico central bank cuts its rate again', 'economy', 8, 'buff');
        $segs = $this->script(["story-{$own->id}" => ['A.', 'Output goes up.'], "update-{$f->id}" => ['An update.', 'The rate was cut.']]);

        $m = $this->seg($segs, 'markets')['lines'];
        $this->assertSame(['anchor', 'business', 'business', 'anchor', 'field:buff'], array_column($m, 'speaker'));
        $this->assertStringStartsWith('Bitcoin is at', $m[1]['text'], 'the prices first, Bitcoin first');
        $this->assertSame($own->id, $m[2]['story_id']);
        $this->assertSame($f->id, $m[4]['story_id']);
        $this->assertStringContainsString("an update on a story we're following", $m[3]['text']);
        $this->assertSame([null, 'following'], $m[0]['visuals'][0]['marks']);
        $this->assertNull(collect($segs)->first(fn ($sg) => str_starts_with($sg['key'], 'desk-') && collect($sg['lines'])->contains('story_id', $f->id)));
    }

    public function test_a_followed_world_story_closes_the_world_desk_and_a_culture_one_goes_to_in_other_news(): void
    {
        $w = $this->story('Floods force thousands from homes in Bangladesh', 'disaster', 9, ['places' => ['Dhaka'], 'countries' => ['Bangladesh']]);
        $fw = $this->followed('Ceasefire talks resume in Geneva', 'conflict', 8, 'boris', ['countries' => ['Switzerland']]);
        $c = $this->story('A lost Vermeer goes on show in Delft', 'culture', 7);
        $fc = $this->followed('The Louvre heist', 'other', 6, 'flora', ['countries' => ['France']]);
        $segs = $this->script(["story-{$w->id}" => ['A.', 'Floods.'], "update-{$fw->id}" => ['An update.', 'Talks went on.'],
            "story-{$c->id}" => ['B.', 'A Vermeer is shown.'], "update-{$fc->id}" => ['An update.', 'Two arrests.']]);

        $world = $this->seg($segs, 'desk-world')['lines'];
        $last = collect($world)->last();
        $this->assertSame('field:boris', $last['speaker']);
        $this->assertSame($fw->id, $last['story_id']);
        $handOff = $world[count($world) - 2];
        $this->assertSame('anchor', $handOff['speaker']);
        $this->assertTrue(str_contains($handOff['text'], 'Boris Bristle with') || str_contains($handOff['text'], 'Boris, '), $handOff['text']);

        $keys = array_column($segs, 'key');
        $other = $this->seg($segs, 'other');
        $this->assertNotNull($other);
        $this->assertSame('In other news', $other['title']);
        $this->assertSame(['anchor', 'anchor', 'anchor', 'field:flora'], array_column($other['lines'], 'speaker'));
        $this->assertSame($c->id, $other['lines'][1]['story_id'], 'the anchor reads it');
        $this->assertSame($fc->id, $other['lines'][3]['story_id']);
        $this->assertSame(['A lost Vermeer goes on show in Delft', 'The Louvre heist'], $other['lines'][0]['visuals'][0]['items']);
        $this->assertLessThan(array_search('close', $keys, true), array_search('other', $keys, true));
        $this->assertGreaterThan(array_search('desk-world', $keys, true), array_search('other', $keys, true));
    }

    public function test_every_followed_story_with_news_is_told_exactly_once_and_still_following_is_unchanged(): void
    {
        $written = [];
        $fs = [];
        foreach ([['Ceasefire talks resume in Geneva', 'conflict', 'boris'], ['Telescope finds water on a distant planet', 'science', 'jag'],
            ['Mexico central bank cuts its rate again', 'economy', 'buff'], ['The Louvre heist', 'other', 'flora'], ['Chipmaker unveils faster AI processor', 'tech', 'otto']] as $k => [$t, $kind, $who]) {
            $fs[] = $s = $this->followed($t, $kind, 9 - $k, $who);
            $written["update-{$s->id}"] = ['An update.', "News on {$t}."];
        }
        $quiet = $this->story('Old strike at the port ends', 'society', 5, ['last_aired_at' => now()->subHours(8), 'written_at' => now()->subHours(9),
            'reporter' => 'kai', 'followed_since' => now()->subDay(), 'aired' => [['broadcast' => 1, 'edition' => 'evening', 'at' => now()->toIso8601String(), 'speaker' => 'x', 'text' => 'Old strike at the port ends, officials said.']]]);
        $segs = $this->script($written);

        $where = $this->toldWhere($segs);
        foreach ($fs as $s) {
            $this->assertCount(1, $where[$s->id] ?? [], "{$s->title} told once");
            $this->assertSame('field:'.$s->reporter, $where[$s->id][0][1]);
        }
        $this->assertSame('markets', $where[$fs[2]->id][0][0]);
        $this->assertSame('other', $where[$fs[3]->id][0][0]);
        $still = $this->seg($segs, 'still');
        $this->assertNotNull($still);
        $this->assertSame(['Old strike at the port ends'], $still['lines'][0]['visuals'][0]['items']);
        $this->assertStringContainsString('the stories we are still following, with no new updates', $still['lines'][0]['text']);
        $this->assertArrayNotHasKey($quiet->id, $where);
    }

    public function test_a_desk_at_its_cap_still_tells_its_followed_story_and_its_own_give_way(): void
    {
        $written = [];
        $own = [];
        foreach (['Floods in Bangladesh', 'Quake shakes Turkey', 'Wildfire in Greece', 'Strike shuts ports in France', 'Riots in Kenya'] as $k => $t) {
            $own[] = $s = $this->story($t, 'disaster', 9 - $k * 0.5, ['countries' => ['Bangladesh']]);
            $written["story-{$s->id}"] = ['A.', "Report on {$t}."];
        }
        $f = $this->followed('Ceasefire talks resume in Geneva', 'conflict', 3, 'boris', ['countries' => ['Switzerland']]);
        $written["update-{$f->id}"] = ['An update.', 'Talks went on.'];
        $segs = $this->script($written);

        $where = $this->toldWhere($segs);
        $this->assertSame([['desk-world', 'field:boris']], $where[$f->id]);
        $toldOwn = array_values(array_filter($own, fn ($s) => isset($where[$s->id])));
        $this->assertCount(3, $toldOwn, 'the cap is four, the followed story counts');
        $this->assertSame(array_slice(array_map(fn ($s) => $s->id, $own), 0, 3), array_map(fn ($s) => $s->id, $toldOwn), 'the least important give way');
        $this->assertSame($f->id, collect($this->seg($segs, 'desk-world')['lines'])->last()['story_id'], 'followed after the own stories');
    }

    public function test_the_desks_table_places_every_kind(): void
    {
        $expect = ['conflict' => 'world', 'politics' => 'politics', 'disaster' => 'world', 'economy' => 'markets', 'climate' => 'world', 'health' => 'science',
            'science' => 'science', 'tech' => 'tech', 'cyber' => 'cyber', 'crime' => 'world', 'society' => 'world', 'culture' => 'other', 'sports' => 'other',
            'local' => 'americas', 'other' => 'other'];
        $this->assertSame(\App\Jobs\WriteStories::KINDS, array_keys($expect), 'every kind is covered');
        foreach ($expect as $kind => $desk) {
            $this->assertSame($desk, ProduceBroadcast::deskFor(new Story(['title' => 'Something happened', 'kind' => $kind, 'countries' => ['Germany']]))[0], $kind);
        }
        $mx = fn ($kind, $c = ['Mexico'], $title = 'Something happened') => ProduceBroadcast::deskFor(new Story(['title' => $title, 'kind' => $kind, 'countries' => $c]));
        $this->assertSame(['americas', 'americas'], $mx('crime'));
        $this->assertSame(['politics', 'politics_world'], $mx('politics'));
        $this->assertSame(['politics', 'politics_us'], $mx('politics', ['United States of America']));
        $this->assertSame('science', $mx('climate', ['Germany'], 'Study finds glaciers melting faster than models showed')[0], 'climate research');
        $this->assertSame('world', $mx('climate', ['Germany'], 'Heatwave study: record temperatures across Europe')[0], 'climate as weather');
        $this->assertSame('americas', $mx('climate', ['Brazil'], 'Drought dries the Amazon')[0]);
        $this->assertSame(['americas', 'americas'], ProduceBroadcast::deskFor(new Story(['title' => 'Water cut in Riverton', 'kind' => 'local', 'countries' => ['Spain']])), 'local: wherever it is');
        $this->assertSame('world', $mx('conflict', ['Ukraine'])[0]);
        $this->assertSame('americas', ProduceBroadcast::deskFor(new Story(['title' => 'Storm hits Texas', 'kind' => 'disaster', 'places' => ['Houston, Texas']]))[0], 'by its places when it names no country');
    }

    public function test_the_desks_are_configuration_a_desk_can_be_added_or_taken_away(): void
    {
        $p = $this->story('Germany holds a snap election', 'politics', 9, ['countries' => ['Germany']]);
        $c = $this->story('A lost Vermeer goes on show in Delft', 'culture', 8, ['countries' => ['Netherlands']]);
        $w = ["story-{$p->id}" => ['A.', 'Germans vote.'], "story-{$c->id}" => ['B.', 'A Vermeer.']];
        $where = $this->toldWhere($this->script($w));
        $this->assertSame([['desk-politics', 'politics_world']], $where[$p->id]);
        $this->assertSame([['other', 'anchor']], $where[$c->id]);

        // without the politics row, politics goes back to the world desk; a culture desk read by the trends reporter takes culture
        $desks = config('engine.broadcast.desks');
        unset($desks['politics']);
        $desks = ['culture' => ['kinds' => ['culture'], 'title' => 'Culture', 'cap' => 3, 'parts' => [
            ['presenter' => 'trends', 'toss' => "In culture, here's {name}.", 'opener' => 'In culture.']]]] + $desks;
        config(['engine.broadcast.desks' => $desks]);
        $segs = $this->script($w);
        $where = $this->toldWhere($segs);
        $this->assertSame([['desk-world', 'world']], $where[$p->id]);
        $this->assertSame([['desk-culture', 'trends']], $where[$c->id]);
        $this->assertSame('Culture', $this->seg($segs, 'desk-culture')['title']);
        $this->assertNull($this->seg($segs, 'other'));
    }

    public function test_politics_has_its_own_segment_the_world_first_then_washington(): void
    {
        $uk = $this->story('Britain calls a general election', 'politics', 9, ['countries' => ['United Kingdom']]);
        $us = $this->story('Senate passes the budget bill', 'politics', 8, ['countries' => ['United States of America']]);
        $mx = $this->story('Mexico congress approves judicial reform', 'politics', 7, ['countries' => ['Mexico']]);
        $war = $this->story('Ceasefire talks resume in Geneva', 'conflict', 6, ['countries' => ['Switzerland']]);
        $fus = $this->followed('The shutdown fight in Congress', 'politics', 5, 'scoop', ['countries' => ['United States of America']]);
        $w = ["story-{$uk->id}" => ['A.', 'Britain votes.'], "story-{$us->id}" => ['B.', 'The bill passed.'], "story-{$mx->id}" => ['C.', 'Reform approved.'],
            "story-{$war->id}" => ['D.', 'Talks.'], "update-{$fus->id}" => ['An update.', 'Still shut.']];
        $segs = $this->script($w);
        $keys = array_column($segs, 'key');
        $this->assertSame(array_search('desk-world', $keys, true) + 1, array_search('desk-politics', $keys, true), 'after the world desk');
        $this->assertNull($this->seg($segs, 'desk-americas'), 'Mexican politics is in Politics, not the Americas');

        $pol = $this->seg($segs, 'desk-politics');
        $this->assertSame('Politics', $pol['title']);
        $this->assertSame(['anchor', 'politics_world', 'politics_world', 'anchor', 'politics_us', 'anchor', 'field:scoop'], array_column($pol['lines'], 'speaker'));
        $this->assertSame([$uk->id, $mx->id], [$pol['lines'][1]['story_id'], $pol['lines'][2]['story_id']]);
        $this->assertSame($us->id, $pol['lines'][4]['story_id']);
        $this->assertSame($fus->id, $pol['lines'][6]['story_id']);
        $cast = Cast::forEdition('morning');
        $this->assertStringContainsString("In politics, here's {$cast['politics_world']['name']}.", $pol['lines'][0]['text']);
        $this->assertStringEndsWith("And in Washington, {$cast['politics_us']['name']}.", $pol['lines'][3]['text']);
        // one card for the whole segment, each correspondent's part lit in turn
        $this->assertSame(4, count($pol['lines'][0]['visuals'][0]['items']));
        $this->assertSame([null, null, null, 'following'], $pol['lines'][0]['visuals'][0]['marks']);
        $this->assertSame(2, $pol['lines'][3]['visuals'][0]['at']);
        $this->assertSame(3, $pol['lines'][5]['visuals'][0]['at']);
        $this->assertArrayNotHasKey($war->id, array_flip(array_filter(array_column($pol['lines'], 'story_id'))));

        // only Washington: the world correspondent is skipped; nothing political: no segment
        $only = $this->script(["story-{$us->id}" => ['B.', 'The bill passed.']]);
        $this->assertSame(['anchor', 'politics_us'], array_column($this->seg($only, 'desk-politics')['lines'], 'speaker'));
        $this->assertStringContainsString('And in Washington', $this->seg($only, 'desk-politics')['lines'][0]['text']);
        $none = $this->script(["story-{$war->id}" => ['D.', 'Talks.']]);
        $this->assertNull($this->seg($none, 'desk-politics'));
    }

    public function test_the_two_political_correspondents_are_in_the_cast_with_their_own_animals_and_voices(): void
    {
        $people = collect(Cast::people());
        $geneva = $people['geneva'];
        $phil = $people['phil'];
        $this->assertSame(['World politics', 'politics_world'], [$geneva['role'], $geneva['slot']]);
        $this->assertSame(['US politics', 'politics_us'], [$phil['role'], $phil['slot']]);
        $animals = $people->map(fn ($p) => ($p['avatars'][0]['animal'] ?? '').'/'.($p['avatars'][0]['variant'] ?? ''));
        $this->assertSame('giraffe/', $animals['geneva']);
        $this->assertSame('dog/brown', $animals['phil']);
        $species = $people->map(fn ($p) => $p['avatars'][0]['animal'] ?? null)->filter();
        $this->assertCount(1, $species->filter(fn ($a) => $a === 'giraffe'));
        $this->assertCount(1, $species->filter(fn ($a) => $a === 'dog'));
        $kit = file_get_contents(resource_path('js/components/reporter/animals/familiar.js')).file_get_contents(resource_path('js/components/reporter/animals/bold.js'));
        $this->assertMatchesRegularExpression('/^\s+dog: \{/m', $kit);
        $this->assertMatchesRegularExpression('/^\s+giraffe: \{/m', $kit);
        $voices = $people->map(fn ($p) => Cast::voiceKey($p['voice'], $p['speaker'] ?? null));
        $this->assertSame($voices->count(), $voices->unique()->count(), 'one voice each');
        // one person to the role: on every edition, like technology
        foreach (['morning', 'evening'] as $ed) {
            $cast = Cast::forEdition($ed, now()->next(\Carbon\CarbonInterface::SATURDAY));
            $this->assertSame('Geneva Conway', $cast['politics_world']['name']);
            $this->assertSame('Phil A. Buster', $cast['politics_us']['name']);
        }
    }

    public function test_the_anchor_hands_over_with_the_plain_form_or_a_direct_question(): void
    {
        $seed = '2026-12-01|evening';
        $forms = [];
        $last = null;
        foreach (range(1, 40) as $id) {
            [$text, $v] = ProduceBroadcast::handOff($seed, $id, "And an update on a story we're following", 'Jag Wire', 'The Louvre heist', 'evening', $last);
            $this->assertSame([$text, $v], ProduceBroadcast::handOff($seed, $id, "And an update on a story we're following", 'Jag Wire', 'The Louvre heist', 'evening', $last), 'deterministic');
            if ($v === null) {
                $this->assertSame("And an update on a story we're following: here's Jag Wire with the Louvre heist.", $text);
            } else {
                $this->assertStringStartsWith("And an update on a story we're following. Jag, ", $text);
                $this->assertStringContainsString('the Louvre heist', $text);
                $this->assertStringEndsWith('?', $text);
                $this->assertNotSame($last, $v, 'never the same question twice in a row');
                $last = $v;
            }
            $forms[$v === null ? 'plain' : 'direct'] = true;
        }
        $this->assertCount(2, $forms, 'both forms occur');
        // a short title that does not read after "about" (a headline with a verb) is always handed over plainly
        foreach (range(1, 20) as $id) {
            $this->assertNull(ProduceBroadcast::handOff($seed, $id, 'And', 'Flora Mingo', 'Flamingo numbers fall at the lagoon', 'evening', null)[1]);
        }
        $this->assertTrue(ProduceBroadcast::addressable("Spain's general election"));
        $this->assertFalse(ProduceBroadcast::addressable('The army retakes the city'));
    }

    public function test_a_desk_with_two_stories_hands_over_over_its_running_order(): void
    {
        $x = $this->story('Ceasefire talks resume in Geneva', 'conflict', 9, ['places' => ['Geneva']]);
        $y = $this->story('Floods force thousands from homes in Bangladesh', 'disaster', 8, ['places' => ['Dhaka']]);
        $segs = $this->script(["story-{$x->id}" => ['A.', 'Talks.'], "story-{$y->id}" => ['B.', 'Floods.']]);
        $toss = $this->seg($segs, 'desk-world')['lines'][0];
        $this->assertSame('rundown', $toss['visuals'][0]['type']);
        $this->assertSame(['Ceasefire talks resume in Geneva', 'Floods force thousands from homes in Bangladesh'], $toss['visuals'][0]['items']);   // a whole clause a little over six words is kept
        $this->assertSame(0, $toss['visuals'][0]['at']);
    }

    public function test_breadth_is_shown_and_said_sparingly_and_upstract_is_never_named(): void
    {
        $wide = $this->story('Ceasefire talks resume in Geneva', 'conflict', 9, ['places' => ['Geneva']]);
        foreach (['rss_bbc', 'rss_aljazeera', 'rss_npr', 'rss_dw', 'rss_france24', 'rss_cna'] as $k => $src) {
            $this->headline($wide, $src, "Talks resume in Geneva ({$k})");
        }
        foreach (range(1, 4) as $k) {
            $this->headline($wide, 'rss_upstract', "Geneva talks {$k}");
        }
        $narrow = $this->story('Floods force thousands from homes in Bangladesh', 'disaster', 8, ['places' => ['Dhaka']]);
        $this->headline($narrow, 'rss_bbc', 'Bangladesh floods');
        $this->assertSame(['outlets' => 6, 'echo' => 4], ['outlets' => $wide->breadth()['count'], 'echo' => $wide->breadth()['echo']]);

        $segs = $this->script(["story-{$wide->id}" => ['A.', 'Talks resumed.'], "story-{$narrow->id}" => ['B.', 'Floods.']]);
        $lines = collect($this->seg($segs, 'desk-world')['lines'])->keyBy(fn ($l) => $l['story_id'] ?? 'toss');
        $this->assertStringEndsWith('6 outlets', $lines[$wide->id]['kicker']);
        $this->assertStringEndsWith('Five other outlets are reporting it too, and it is being picked up widely.', $lines[$wide->id]['text']);
        $this->assertStringNotContainsString('outlets', $lines[$narrow->id]['text']);
        $this->assertStringNotContainsString('outlets', $lines[$narrow->id]['kicker'] ?? '');
        $this->assertStringNotContainsStringIgnoringCase('upstract', json_encode($segs));
    }

    public function test_the_opening_card_carries_the_date_and_when_it_was_prepared(): void
    {
        $open = $this->script()[0]['lines'][0];
        $v = $open['visuals'][0];
        $this->assertSame('opening', $v['type']);
        $this->assertSame(now(self::TZ)->format('l, F j'), $v['date']);
        $this->assertSame('09:05', $v['time']);
        $this->assertSame('morning', $v['part']);
        $this->assertSame('Prepared '.now(self::TZ)->format('l j F').', 09:05', $v['prepared_label']);
        $this->assertStringContainsString(now(self::TZ)->format('l'), $open['text']);   // the date is said too
    }

    public function test_two_editions_a_day(): void
    {
        $this->assertSame(['morning', 'evening'], array_keys(Broadcast::EDITIONS));
        $this->travelTo(now(self::TZ)->setTime(18, 30));
        [$name] = Broadcast::next(self::TZ);
        $this->assertSame('morning', $name);
        $close = collect($this->script([], 'evening'))->last()['lines'][0]['text'];
        $this->assertStringContainsString('The morning edition is at nine fifteen tomorrow.', $close);
    }

    public function test_the_spots_are_in_the_rounds_not_in_the_news(): void
    {
        $surfside = Location::create(['name' => 'Surfside', 'latitude' => 20.87, 'longitude' => -105.44, 'timezone' => 'America/Mexico_City', 'layer' => 'regular', 'is_active' => true]);
        Snapshot::put('spots', 'loc_'.$surfside->id, ['name' => 'Surfside', 'id' => $surfside->id, 'lat' => 20.87, 'lon' => -105.44, 'tz' => 'America/Mexico_City',
            'sports' => ['surf'], 'at' => time(), 'sea' => ['swell_wave_height' => 1.4, 'swell_wave_period' => 12, 'wave_height' => 1.5], 'wind' => []]);
        Snapshot::put('spots', 'loc_999', ['name' => 'Tarifa', 'id' => 999, 'lat' => 21.5, 'lon' => -87.4, 'tz' => self::TZ,
            'sports' => ['dive'], 'at' => time(), 'sea' => ['wave_height' => 0.4, 'sea_surface_temperature' => 27], 'wind' => []]);

        $segs = $this->script();
        $this->assertNull($this->seg($segs, 'conditions'));
        $this->assertStringNotContainsStringIgnoringCase('conditions at the spots', json_encode($segs));

        $news = Broadcast::create(['show' => 'news', 'edition' => 'morning', 'date' => now()->toDateString(), 'status' => 'ready', 'segments' => $segs]);
        $this->mock(Narrator::class, fn ($m) => $m->shouldReceive('speak')->andThrow(new \RuntimeException('no voices in tests')));   // no voices
        $tmp = sys_get_temp_dir().'/ww-rounds-'.getmypid();
        $this->app->useStoragePath($tmp);   // the audio folder is made even with no voices: never in the real storage
        (new ProducePlaceReports($news->id))->handle(app(DashboardData::class), app(Narrator::class));
        $rounds = Broadcast::where('show', 'places')->firstOrFail();
        $this->assertSame('ready', $rounds->status);
        $place = collect($rounds->segments)->firstWhere('key', 'place-'.$surfside->id);
        $this->assertNotNull($place);
        $this->assertStringContainsString('Surfside has a 1.4 metre swell', collect($place['lines'])->last()['text']);   // after its own report, by its host
        $this->assertSame($place['lines'][0]['speaker'], collect($place['lines'])->last()['speaker']);
        $rest = collect($rounds->segments)->firstWhere('key', 'spots');   // Tarifa has no report of its own
        $this->assertNotNull($rest);
        $this->assertStringContainsString("Tarifa's sea is calm", $rest['lines'][0]['text']);
        $this->assertSame('places-close', collect($rounds->segments)->last()['key']);
        \Illuminate\Support\Facades\File::deleteDirectory($tmp);
    }

    public function test_the_pause_control_is_only_on_the_web_player(): void
    {
        $b = Broadcast::create(['show' => 'news', 'edition' => 'morning', 'date' => now()->toDateString(), 'status' => 'ready', 'seconds' => 10,
            'segments' => [['key' => 'open', 'title' => 'The morning edition', 'visual' => ['type' => 'opening'], 'lines' => [
                ['speaker' => 'anchor', 'name' => 'Avery Eyrie', 'role' => 'Anchor', 'text' => 'Good morning.', 'audio' => null, 'seconds' => 2]]]]]);
        $pausable = fn (string $url) => $this->get($url)->assertOk()->viewData('page')['props']['pausable'];
        $this->assertTrue($pausable("/shows/{$b->id}/watch"));
        $this->assertFalse($pausable("/shows/{$b->id}/watch?record=1"));
        $this->assertFalse($pausable("/shows/{$b->id}/watch?kiosk=1"));
        $this->assertFalse($pausable('/kiosk/broadcast?id='.$b->id.'&record=1'));
        $this->assertFalse($pausable('/kiosk/broadcast'));
        $this->assertFalse($pausable('/screens/broadcast'));
        $this->assertTrue($pausable('/screens/broadcast?pause=1'));
        $this->assertFalse($pausable('/kiosk/broadcast?pause=1&record=1'));
    }

    /** The day's subject highlights, faked (Services\Interests). */
    private function subjects(array $items): void
    {
        app()->instance(\App\Services\Interests::class, new class($items) extends \App\Services\Interests
        {
            public function __construct(private array $hl) {}

            public function streams(int $days = 7): array
            {
                return ['highlights' => $this->hl, 'groups' => []];
            }
        });
    }

    private function storm(string $name, string $class, int $kt, int $dir = 280, int $mph = 9): array
    {
        return ['id' => 'al'.$name, 'name' => $name, 'classification' => $class, 'intensity' => (string) $kt, 'pressure' => '1000', 'movementDir' => $dir,
            'movementSpeed' => $mph, 'latitudeNumeric' => 16.2, 'longitudeNumeric' => -84.1, 'lastUpdate' => now()->toIso8601String()];
    }

    public function test_the_weather_mentions_at_most_two_hazards_below_the_thresholds_that_no_story_covers(): void
    {
        $hazards = fn (array $segs) => collect($this->seg($segs, 'weather')['lines'])->firstWhere('chyron', 'Hazards to know about');
        $this->assertNull($hazards($this->script()), 'nothing active: nothing said');

        Snapshot::put('nhc_storms', 'active', [$this->storm('Sara', 'TS', 45)]);
        Event::create(['kind' => 'gdacs', 'source_key' => 'gdacs', 'external_id' => 'g1', 'title' => 'Orange flood alert in Myanmar', 'severity' => 2,
            'latitude' => 19.7, 'longitude' => 96.1, 'occurred_at' => now()->subHours(10), 'data' => ['type' => 'FL', 'type_name' => 'Flood', 'alert_level' => 'orange', 'country' => 'Myanmar']]);
        Event::create(['kind' => 'gdacs', 'source_key' => 'gdacs', 'external_id' => 'g2', 'title' => 'Green earthquake alert', 'severity' => 0,
            'occurred_at' => now()->subHours(3), 'data' => ['type' => 'EQ', 'type_name' => 'Earthquake', 'alert_level' => 'green', 'country' => 'Chile']]);
        Event::create(['kind' => 'volcano', 'source_key' => 'volcanoes', 'external_id' => 'v1', 'title' => 'Etna (Italy): new activity', 'severity' => 2,
            'latitude' => 37.75, 'longitude' => 14.99, 'occurred_at' => now()->subDay(), 'data' => ['status' => 'New Activity']]);

        $h = $hazards($this->script());
        $this->assertNotNull($h);
        $this->assertSame('weather', $h['speaker']);
        $this->assertSame('Also on the hazards map: Tropical Storm Sara has winds of 83 kilometres an hour and is moving west at 14 kilometres an hour. '
            .'And the disaster alert system GDACS has an orange alert for a flood in Myanmar.', $h['text']);
        $this->assertSame(['Tropical Storm Sara · 45 kt · moving west', 'GDACS orange: Flood · Myanmar'], $h['visuals'][0]['items']);
        $this->assertSame(['Sara', 'Myanmar'], array_column($h['visuals'][1]['pins'], 'name'));
        $this->assertStringNotContainsString('Chile', $h['text']);

        // a storm a story already tells is not repeated: the next hazard takes its place
        $s = $this->story('Tropical Storm Sara drenches Honduras', 'disaster', 9, ['places' => ['Honduras']]);
        $h = $hazards($this->script(["story-{$s->id}" => ['Sara.', 'Sara brings floods to Honduras.']]));
        $this->assertStringNotContainsString('Sara', $h['text']);
        $this->assertStringContainsString('the volcano Etna, in Italy, shows new activity', $h['text']);
    }

    public function test_space_weather_adds_at_most_two_notable_extras(): void
    {
        Snapshot::put('hamqsl', 'current', ['sunspots' => 112, 'solar_flux' => 151, 'xray' => 'M1.2',
            'bands' => ['80m-40m' => ['day' => 'Fair', 'night' => 'Good'], '30m-20m' => ['day' => 'Good', 'night' => 'Good'],
                '17m-15m' => ['day' => 'Good', 'night' => 'Fair'], '12m-10m' => ['day' => 'Good', 'night' => 'Poor']]]);
        Metric::create(['source_key' => 'swpc', 'name' => 'kp_index', 'value' => 3, 'observed_at' => now()->subHour()]);
        $sun = fn () => collect($this->seg($this->script(), 'space')['lines'])->firstWhere('chyron', 'The Sun and the magnetic field');

        // an ordinary day but open high bands: the bands, one sentence
        $l = $sun();
        $this->assertStringContainsString('the high shortwave bands, twelve and ten metres, are good by day', $l['text']);
        $this->assertStringNotContainsString('NOAA has warned', $l['text']);

        // an R2 alert and a CME on its way: those two, and the bands wait
        Event::create(['kind' => 'space_alert', 'source_key' => 'swpc_alerts', 'external_id' => 'a1', 'title' => 'Alert: X-ray Flux exceeded M5', 'severity' => 2,
            'occurred_at' => now()->subHours(3), 'data' => ['type' => 'ALERT', 'message' => "ALERT: X-ray Flux exceeded M5\nNOAA Scale: R2 - Moderate"]]);
        Event::create(['kind' => 'space_alert', 'source_key' => 'swpc_alerts', 'external_id' => 'a0', 'title' => 'Alert: Proton event', 'severity' => 2,
            'occurred_at' => now()->subHours(20), 'data' => ['type' => 'ALERT', 'message' => "ALERT: Proton Event 10MeV\nNOAA Scale: S2 - Moderate"]]);
        $arrives = now(self::TZ)->addDay()->setTime(15, 0);
        Snapshot::put('donki', 'cmes', ['cmes' => [], 'arrivals' => [['arrival' => $arrives->getTimestamp()]]]);
        $l = $sun();
        $this->assertStringContainsString('In the last twelve hours, NOAA has warned of a radio blackout at R2, which is moderate.', $l['text']);
        $this->assertStringNotContainsString('radiation storm', $l['text'], 'the S2 is older than 12 hours');
        $this->assertStringContainsString('forecast to reach Earth tomorrow, at around three o\'clock in the afternoon our time.', $l['text']);
        $this->assertStringNotContainsString('shortwave', $l['text']);
        $tiles = array_column($l['visuals'][0]['tiles'], 'label');
        $this->assertLessThanOrEqual(6, count($tiles));
        $this->assertContains('Radio blackout', $tiles);
        $this->assertContains('CME arrival', $tiles);

        // an R1 (a minor flare) alone is not said
        $this->assertNull(ProduceBroadcast::radioAlerts([['at' => now()->toIso8601String(), 'title' => 'Alert', 'message' => 'NOAA Scale: R1 - Minor']]));
        $this->assertNull(ProduceBroadcast::bandsSaid(['80m-40m' => ['day' => 'Good'], '12m-10m' => ['day' => 'Fair']]));
    }

    public function test_the_markets_add_fear_and_greed_and_bitcoin_fees_after_bitcoin_only_when_notable(): void
    {
        $at = now()->subMinutes(20)->getTimestamp();
        $q = fn ($sym, $name, $price, $pct, $tz = 'America/New_York') => ['symbol' => $sym, 'name' => $name, 'price' => $price, 'change_pct' => $pct, 'at' => $at, 'exchange_tz' => $tz];
        Snapshot::put('markets', 'quotes', [$q('^GSPC', 'S&P 500', 7000, 0.4), $q('GC=F', 'Gold', 3650, -0.6), $q('BTC-USD', 'Bitcoin', 91000, -1.2, 'UTC')]);
        Snapshot::put('fear_greed', 'current', ['value' => 50, 'label' => 'Neutral', 'yesterday' => 52]);
        Snapshot::put('mempool', 'current', ['fees' => ['fastestFee' => 7], 'height' => 925301]);
        \App\Models\Baseline::create(['name' => 'btc_fee_fast', 'location_id' => null, 'hour' => null, 'mean' => 6, 'sd' => 4, 'p10' => 2, 'p90' => 12, 'n' => 500, 'computed_at' => now()]);
        $biz = fn () => collect($this->seg($this->script(), 'markets')['lines'])->firstWhere('speaker', 'business');

        $l = $biz();
        $this->assertStringNotContainsString('fear and greed', $l['text'], 'neutral and unmoved: not said');
        $this->assertStringNotContainsString('Fees', $l['text'], 'usual fees: not said');
        $this->assertArrayNotHasKey('notes', $l['visuals'][0]['quotes'][0]);

        Snapshot::put('fear_greed', 'current', ['value' => 18, 'label' => 'Extreme Fear', 'yesterday' => 30]);
        Snapshot::put('mempool', 'current', ['fees' => ['fastestFee' => 48], 'height' => 925301]);
        $l = $biz();
        $card = $l['visuals'][0]['quotes'];
        $this->assertSame(['BTC-USD', '^GSPC', 'GC=F'], array_column($card, 'symbol'));
        $this->assertSame(['Fear & greed 18 · extreme fear', 'Fees 48 sat/vB · high'], $card[0]['notes']);
        $text = $l['text'];
        $this->assertStringStartsWith('Bitcoin is at 91,000 dollars', $text);
        $fg = mb_strpos($text, 'The crypto fear and greed index has moved from fear to extreme fear, at 18.');
        $fees = mb_strpos($text, 'Fees on the Bitcoin network are unusually high, at 48 satoshis per virtual byte for the next block.');
        $this->assertNotFalse($fg, $text);
        $this->assertNotFalse($fees, $text);
        $this->assertLessThan(mb_strpos($text, 'S&P 500'), $fees, 'said with Bitcoin, before the indexes: as on the card');
        $this->assertLessThan($fees, $fg);

        // extreme and unmoved: one phrase; unusually low fees
        $this->assertSame('The crypto fear and greed index stands at 82, which is extreme greed.',
            \App\Support\MarketTalk::bitcoinNotes(['value' => 82, 'yesterday' => 80], null, null)[0]['said']);
        $this->assertSame('Fees 1 sat/vB · low', \App\Support\MarketTalk::bitcoinNotes(null, ['fees' => ['fastestFee' => 1]], -1.6)[0]['card']);
        $this->assertSame([], \App\Support\MarketTalk::bitcoinNotes(null, ['fees' => ['fastestFee' => 90]], null), 'no baseline yet: nothing said');
    }

    public function test_a_travel_advisory_changed_in_the_last_two_days_is_told_at_its_desk(): void
    {
        Snapshot::put('travel_advisories', 'changes', [
            ['country' => 'Peru', 'from' => 2, 'to' => 3, 'label' => 'Reconsider Travel', 'url' => '', 'at' => now()->subDay()->toIso8601String()],
            ['country' => 'France', 'from' => 2, 'to' => 1, 'label' => 'Exercise Normal Precautions', 'url' => '', 'at' => now()->subDays(5)->toIso8601String()],
        ]);
        $segs = $this->script();
        $this->assertNull($this->seg($segs, 'desk-world'), 'the change in France is too old');
        $am = collect($this->seg($segs, 'desk-americas')['lines'])->firstWhere('chyron', 'US travel advisories');
        $this->assertSame('americas', $am['speaker']);
        $this->assertSame('For travellers: the US State Department has raised its travel advisory for Peru to level three, reconsider travel.', $am['text']);
        $this->assertSame(['Peru: level 2 → 3 · Reconsider travel'], $am['visuals'][0]['items']);

        Snapshot::put('travel_advisories', 'changes', [['country' => 'Niger', 'from' => 4, 'to' => 3, 'label' => 'Reconsider Travel', 'url' => '', 'at' => now()->subHours(5)->toIso8601String()]]);
        $w = collect($this->seg($this->script(), 'desk-world')['lines'])->firstWhere('chyron', 'US travel advisories');
        $this->assertStringContainsString('lowered its travel advisory for Niger to level three', $w['text']);
    }

    public function test_the_science_desk_fills_from_its_sources_and_leaves_the_technology_desk_its_two(): void
    {
        $item = fn ($t, $topic, $src, $key) => ['title' => $t, 'source' => $src, 'source_key' => $key, 'topics' => [$topic], 'score' => 4];
        $this->subjects([$item('FDA approves a first pill for peanut allergy', 'medicine', 'FDA', 'rss_fda'),
            $item('Gut bacteria linked to slower ageing in a cohort of 4,000 adults', 'medicine', 'medRxiv', 'rss_medrxiv'),
            $item('Ollama v0.12.3', 'ai', 'GitHub', 'rss_ollama'), $item('Apple unveils a new chip for AI servers', 'tech', 'The Verge', 'rss_verge'),
            $item('NASA picks a lander for the Moon\'s south pole', 'space', 'NASA', 'rss_nasa'),
            $item('Semaglutide cuts heart attacks in a phase 3 trial', 'medicine', 'ClinicalTrials.gov', 'clinical_trials')]);
        Headline::create(['source_key' => 'who_outbreaks', 'external_id' => 'who1', 'title' => 'Marburg virus disease - Ethiopia', 'published_at' => now()->subHours(20)]);
        $segs = $this->script(['tech' => 'Apple has a new chip for AI servers, and NASA has picked a Moon lander.']);

        $sci = $this->seg($segs, 'desk-science');
        $this->assertNotNull($sci);
        $line = $sci['lines'][1];
        $this->assertSame('science', $line['speaker']);
        $this->assertSame('The World Health Organization reports an outbreak: Marburg virus disease - Ethiopia. From the US Food and Drug Administration: '
            .'FDA approves a first pill for peanut allergy. A new preprint on medRxiv, not yet peer-reviewed: Gut bacteria linked to slower ageing in a cohort of 4,000 adults.', $line['text']);
        $this->assertCount(3, $line['visuals'][0]['items'], 'three items at most');
        $this->assertStringContainsString('not peer-reviewed', $line['visuals'][0]['items'][2]);
        // NASA stays with the technology desk, which needs two
        $tech = json_encode($this->seg($segs, 'desk-tech'), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('NASA picks', $tech);
        $this->assertStringNotContainsString('NASA', json_encode($sci));

        // a desk with two stories of its own is not filled
        $a = $this->story('New malaria vaccine cuts deaths by half in trial', 'health', 8);
        $b = $this->story('Telescope finds water on a distant planet', 'science', 7);
        $sci = $this->seg($this->script(["story-{$a->id}" => ['A.', 'Malaria.'], "story-{$b->id}" => ['B.', 'Water.']]), 'desk-science');
        $this->assertStringNotContainsString('World Health Organization', json_encode($sci));
        $this->assertCount(3, $sci['lines']);
    }

    public function test_the_technology_desk_reads_tech_news_not_release_notes_or_other_subjects(): void
    {
        $item = fn ($t, $topic, $src = 'The Verge') => ['title' => $t, 'source' => $src, 'topics' => [$topic], 'score' => 4];
        app()->instance(\App\Services\Interests::class, new class([$item('Polkadot SDK version polkadot-stable4455-rc1 is now available', 'polkadot', 'GitHub'),
            $item('Cutting the Laravel Cloud bill in half', 'php', 'Laravel News'), $item('Ollama v0.12.3', 'ai', 'GitHub'),
            $item('Apple unveils a new chip for AI servers', 'tech'), $item('NASA picks a lander for the Moon\'s south pole', 'space', 'NASA')]) extends \App\Services\Interests {
            public function __construct(private array $hl) {}

            public function streams(int $days = 7): array
            {
                return ['highlights' => $this->hl, 'groups' => []];
            }
        });
        $segs = $this->script(['tech' => 'Apple has a new chip for AI servers, and NASA has picked a Moon lander.']);
        $tech = $this->seg($segs, 'desk-tech');
        $this->assertNotNull($tech);
        $list = collect($tech['lines'])->flatMap(fn ($l) => collect($l['visuals'] ?? [])->merge($l['cards'] ?? []))->firstWhere('type', 'list');
        $said = json_encode($tech, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Apple unveils', $said);
        $this->assertStringContainsString('NASA picks', $said);
        foreach (['polkadot-stable', 'Laravel Cloud', 'Ollama v0.12.3'] as $not) {
            $this->assertStringNotContainsString($not, $said);
        }
        $this->assertTrue(ProduceBroadcast::releaseNote('Laravel 13.4 released'));
        $this->assertFalse(ProduceBroadcast::releaseNote('OpenAI releases a new model that reasons for hours'));
    }
}
