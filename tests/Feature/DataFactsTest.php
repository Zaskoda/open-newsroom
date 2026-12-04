<?php

namespace Tests\Feature;

use App\Jobs\WriteStories;
use App\Models\Advice;
use App\Models\Event;
use App\Models\Headline;
use App\Models\Location;
use App\Models\Story;
use App\Models\StoryEvent;
use App\Models\StoryFact;
use App\Models\StoryItem;
use App\Services\Analyst;
use App\Services\DataFacts;
use App\Services\Stories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Data as facts: measured events scored by exposure, attached to their stories as facts, or starting a story. */
class DataFactsTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['engine.data_facts.mode' => 'act']);
        Location::create(['name' => 'Millbrook', 'latitude' => 21.10678, 'longitude' => -89.45286, 'timezone' => 'America/Regina', 'is_home' => true, 'is_active' => true]);
    }

    private function quake(float $mag, float $lat, float $lon, string $place, array $data = [], ?\DateTimeInterface $at = null): Event
    {
        return Event::create(['source_key' => 'usgs_quakes', 'external_id' => 'q'.(++$this->n), 'kind' => 'earthquake', 'title' => "M {$mag} - {$place}",
            'severity' => $mag >= 6 ? 2 : 1, 'magnitude' => $mag, 'latitude' => $lat, 'longitude' => $lon, 'occurred_at' => $at ?? now()->subHour(),
            'url' => 'https://earthquake.usgs.gov/q'.$this->n, 'data' => $data + ['place' => $place, 'depth_km' => 10.0, 'tsunami' => false, 'felt' => null]]);
    }

    private function la(): Event
    {
        return $this->quake(5.0, 34.05, -118.25, '2 km NW of Los Angeles, CA', ['felt' => 600, 'depth_km' => 12.4]);
    }

    private function story(string $title, array $headlines, array $more = []): Story
    {
        $s = Story::create($more + ['title' => $title, 'first_seen_at' => now()->subMinutes(30), 'last_seen_at' => now()->subMinutes(10), 'confirmed_at' => now(),
            'importance' => 6, 'status' => 'developing', 'sources' => count($headlines), 'written_at' => now()->subMinutes(5), 'model' => 'qwen9b', 'known' => ['Shaking was reported.']]);
        foreach ($headlines as $t) {
            $h = Headline::create(['source_key' => 'rss_bbc', 'external_id' => 'h'.(++$this->n), 'title' => $t, 'published_at' => now()->subMinutes(20)]);
            StoryItem::create(['story_id' => $s->id, 'item_type' => 'headline', 'item_id' => $h->id]);
        }

        return $s;
    }

    private function go(): array
    {
        return app(DataFacts::class)->run();
    }

    public function test_a_felt_quake_under_a_city_outranks_a_bigger_one_in_open_ocean(): void
    {
        $d = app(DataFacts::class);
        $la = $d->significance($this->la());
        $ocean = $d->significance($this->quake(6.0, 0.5, -30.0, 'central Mid-Atlantic Ridge', ['felt' => 0]));

        $this->assertGreaterThan($ocean, $la);
        $this->assertGreaterThanOrEqual(config('engine.data_facts.attach'), $la);       // significant
        $this->assertLessThan(config('engine.data_facts.attach'), $ocean);              // not
        // PAGER and closeness to home count too: the same 5.0 in Prairie, near home, scores more than in the ocean
        $this->assertGreaterThan($d->significance($this->quake(5.0, 0.5, -30.0, 'ocean')), $d->significance($this->quake(5.0, 21.2, -89.6, 'near Riverton, Mexico')));
        $this->assertGreaterThan($la, $d->significance($this->quake(5.0, 34.05, -118.25, 'Los Angeles, CA', ['felt' => 600, 'pager_alert' => 'orange'])));
    }

    public function test_two_solutions_of_one_quake_are_one_event_and_the_larger_is_kept(): void
    {
        $at = now()->subHours(2);
        $a = $this->quake(7.4, 52.10, 178.50, 'Rat Islands, Aleutian Islands, Alaska', ['tsunami' => true], $at);
        $b = $this->quake(7.5, 52.20, 178.60, 'Rat Islands, Aleutian Islands, Alaska', ['tsunami' => true], $at->copy()->addSeconds(4));
        $other = $this->quake(7.0, -20.0, -70.0, '50 km W of Iquique, Chile', [], $at->copy()->addSeconds(30));   // same minute, elsewhere

        $sig = app(DataFacts::class)->significant();
        $this->assertCount(2, $sig);
        $bering = $sig->first(fn ($x) => $x['event']->latitude > 50);
        $this->assertSame($b->id, $bering['event']->id);
        $this->assertSame([$a->id], $bering['dupes']);
        $this->assertSame([], $sig->first(fn ($x) => $x['event']->id === $other->id)['dupes']);
    }

    public function test_the_event_attaches_to_the_story_about_it_not_another_place_or_kind(): void
    {
        $e = $this->la();
        $right = $this->story('Earthquake shakes Los Angeles', ['Magnitude 5 earthquake jolts Los Angeles', 'Southern California quake rattles residents']);
        $japan = $this->story('Earthquake strikes northern Japan', ['Strong quake hits Hokkaido, no tsunami warning'], ['countries' => ['Japan']]);
        $alaska = $this->story('Earthquake rocks Alaska', ['Quake felt across Anchorage, Alaska']);
        $fire = $this->story('Los Angeles wildfire forces evacuations', ['Wildfire spreads near Los Angeles homes', 'Thousands evacuate as blaze grows in California']);

        $r = $this->go();

        $this->assertSame(1, $r['attach']);
        $this->assertSame([$right->id], StoryEvent::where('event_id', $e->id)->pluck('story_id')->all());
        $facts = StoryFact::where('story_id', $right->id)->get();
        $this->assertTrue($facts->every(fn ($f) => $f->tier === 'data' && $f->source_name === 'USGS' && $f->event_id === $e->id));
        $texts = $facts->pluck('text')->implode(' | ');
        $this->assertStringContainsString('USGS measured the earthquake at magnitude 5.0.', $texts);
        $this->assertStringContainsString('2 km northwest of Los Angeles, California', $texts);
        $this->assertStringContainsString('600 people reported to USGS that they felt it.', $texts);
        $this->assertStringContainsString('It was 12 km deep.', $texts);
        $this->assertStringContainsString('[measured by USGS]', $facts->first()->line());
        $this->assertNull($right->fresh()->written_at);                                     // to be told again with the measurement
        foreach ([$japan, $alaska, $fire] as $s) {
            $this->assertSame(0, StoryFact::where('story_id', $s->id)->count());
        }
    }

    public function test_data_facts_are_written_once_and_replaced_when_revised(): void
    {
        $e = $this->la();
        $s = $this->story('Earthquake shakes Los Angeles', ['Earthquake jolts Los Angeles']);
        $this->go();
        $n = StoryFact::where('story_id', $s->id)->count();
        $this->go();
        $this->assertSame($n, StoryFact::where('story_id', $s->id)->count());               // the same run again adds nothing

        $e->update(['magnitude' => 5.2]);                                                   // USGS revises it
        $this->go();
        $texts = StoryFact::where('story_id', $s->id)->pluck('text');
        $this->assertSame($n, $texts->count());
        $this->assertFalse($texts->contains(fn ($t) => str_contains($t, 'magnitude 5.0')));
        $this->assertTrue($texts->contains('USGS measured the earthquake at magnitude 5.2.'));
    }

    public function test_a_significant_quake_no_story_is_about_starts_one_and_folds_into_the_news_later(): void
    {
        $young = $this->quake(6.7, 53.0, 160.5, '120 km E of Petropavlovsk-Kamchatsky, Russia', ['tsunami' => true, 'felt' => 3], now()->subMinutes(5));
        $this->assertSame(0, $this->go()['start']);                                        // news gets a grace period first
        $young->update(['occurred_at' => now()->subMinutes(40)]);

        $r = $this->go();
        $this->assertSame(1, $r['start']);
        $s = Story::where('model', 'data')->sole();
        $this->assertSame('Magnitude 6.7 earthquake near Petropavlovsk-Kamchatsky, Russia', $s->title);
        $this->assertSame('USGS measured the earthquake at magnitude 6.7.', $s->known[0]);
        $this->assertSame('disaster', $s->kind);
        $this->assertNotNull($s->confirmed_at);
        $this->assertGreaterThan(1, $s->fresh()->importance);
        app(Stories::class)->refresh();                                                     // the ten-minute refresh keeps it ranked
        $this->assertGreaterThan(1, $s->fresh()->importance);
        $this->assertTrue(Stories::top(12, 1)->contains('id', $s->id));
        $this->assertSame(1, $this->go()['update']);                                       // the next run only keeps it current
        $this->assertSame(1, Story::count());

        // the news arrives and forms its own story: the data story folds into it, facts and link along
        $news = $this->story('Powerful earthquake strikes off Kamchatka', ['Strong quake hits Russia\'s Kamchatka peninsula, tsunami warning issued'], ['countries' => ['Russia']]);
        $r = $this->go();
        $this->assertSame([1, 1], [$r['attach'], $r['merge']]);
        $this->assertSame($news->id, $s->fresh()->merged_into);
        $this->assertSame([$news->id], StoryEvent::where('event_id', $young->id)->pluck('story_id')->all());
        $this->assertTrue(StoryFact::where('story_id', $news->id)->where('text', 'USGS measured the earthquake at magnitude 6.7.')->exists());
        $this->assertSame(0, StoryFact::where('story_id', $s->id)->count());
    }

    public function test_aftershocks_count_for_the_mainshock_and_a_larger_later_quake_takes_over(): void
    {
        $s = $this->story('Earthquake shakes Los Angeles', ['Earthquake jolts Los Angeles', 'Southern California quake rattles residents']);
        $first = $this->quake(5.0, 34.05, -118.25, '2 km NW of Los Angeles, CA', ['felt' => 600], now()->subHours(3));
        $after = $this->quake(4.6, 34.10, -118.30, '5 km N of Los Angeles, CA', ['felt' => 9000], now()->subHours(2));   // felt widely, but an aftershock
        $this->go();
        $this->assertSame([$first->id], StoryEvent::pluck('event_id')->all());
        $this->assertTrue(StoryFact::where('story_id', $s->id)->where('text', 'One aftershock has been recorded so far, of magnitude 4.6.')->exists());
        $this->assertSame(0, StoryFact::where('event_id', $after->id)->count());

        // a larger quake nearby: the 5.0 was a foreshock; the 6.1 takes its place on the story, the others count in its facts
        $main = $this->quake(6.1, 34.00, -118.20, '4 km S of Los Angeles, CA', ['felt' => 20000], now()->subMinutes(50));
        $this->go();
        $this->assertSame([$main->id], StoryEvent::pluck('event_id')->all());
        $texts = StoryFact::where('story_id', $s->id)->pluck('text');
        $this->assertTrue($texts->contains('USGS measured the earthquake at magnitude 6.1.'));
        $this->assertFalse($texts->contains('USGS measured the earthquake at magnitude 5.0.'));
        $this->assertSame(0, Story::where('model', 'data')->count());
    }

    public function test_the_writer_is_never_asked_to_write_a_story_with_only_measurements(): void
    {
        config(['engine.analyst.url' => 'http://analyst.test', 'engine.analyst.token' => 'x']);
        Http::fake(fn () => Http::response(['content' => '{}', 'model' => 'qwen9b', 'provider' => 'local', 'seconds' => 1]));
        $this->quake(6.7, 53.0, 160.5, '120 km E of Petropavlovsk-Kamchatsky, Russia', ['tsunami' => true], now()->subMinutes(40));
        $this->go();
        $s = Story::where('model', 'data')->sole();

        (new WriteStories([$s->id]))->handle(app(Analyst::class));

        Http::assertNothingSent();
        $this->assertSame('data', $s->fresh()->model);
        $this->assertNotEmpty($s->fresh()->known);
    }

    public function test_advise_mode_changes_nothing_and_records_what_it_would_do(): void
    {
        config(['engine.data_facts.mode' => 'advise']);
        $this->la();
        $s = $this->story('Earthquake shakes Los Angeles', ['Earthquake jolts Los Angeles']);
        $this->quake(6.7, 53.0, 160.5, '120 km E of Petropavlovsk-Kamchatsky, Russia', ['tsunami' => true], now()->subMinutes(40));

        $dry = app(DataFacts::class)->run(null, null, true);                                 // --dry: nothing written at all
        $this->assertSame([1, 1], [$dry['attach'], $dry['start']]);
        $this->assertSame(0, Advice::count());

        $this->go();
        $this->go();                                                                       // the same advice twice is one row
        $this->assertSame(0, StoryEvent::count());
        $this->assertSame(0, StoryFact::count());
        $this->assertSame(1, Story::count());
        $this->assertNotNull($s->fresh()->written_at);
        $this->assertSame(['attach', 'start'], Advice::orderBy('action')->pluck('action')->all());
        $this->assertTrue(Advice::all()->every(fn ($a) => $a->status === 'advised' && $a->piece === 'data_facts' && $a->subject_type === 'event'));
        $this->assertSame($s->id, Advice::where('action', 'attach')->sole()->detail['story_id']);
        $this->assertSame('Magnitude 6.7 earthquake near Petropavlovsk-Kamchatsky, Russia', Advice::where('action', 'start')->sole()->detail['title']);
    }
}
