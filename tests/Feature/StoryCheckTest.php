<?php

namespace Tests\Feature;

use App\Jobs\WriteStories;
use App\Models\Headline;
use App\Models\Story;
use App\Models\StoryCheck as Found;
use App\Models\StoryItem;
use App\Services\Analyst;
use App\Services\StoryCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** What the analyst writes about a story is checked against what it was shown; a problem earns one retry. */
class StoryCheckTest extends TestCase
{
    use RefreshDatabase;

    private const SOURCES = "- Myanmar bus carrying students crashes into ravine, killing at least 24 (The Hindu, Nov 30 12:56)\n"
        ."- At least 24 dead after Myanmar school bus plunges into ravine (ABC News, Nov 30 07:46)\n"
        .'- A bus crashed near Mandalay on Sunday evening, killing at least 24 people and injuring 14. Seven are in critical condition. [Al Jazeera]';

    private const GOOD = ['title' => 'Myanmar school bus crashes into ravine killing at least 24', 'kind' => 'disaster', 'mood' => 'grave', 'places' => ['Myanmar'], 'same' => true,
        'known' => ['At least 24 people were killed and 14 injured when a school bus crashed into a ravine near Mandalay.', 'Seven of the injured are in critical condition, Al Jazeera reports.']];

    /** @var array<int, array> answers the fake analyst gives, in order */
    public array $answers = [];

    public array $asked = [];

    public ?string $page = null;   // the article a fetch returns

    protected function setUp(): void
    {
        parent::setUp();
        config(['engine.analyst.url' => 'http://analyst.test', 'engine.analyst.token' => 'x']);
        Http::fake(function (Request $r) {
            if (! str_contains($r->url(), 'analyst.test/api/complete')) {
                return $this->page ? Http::response($this->page, 200, ['Content-Type' => 'text/html']) : Http::response([]);
            }
            $this->asked[] = $r['user'];

            return Http::response(['content' => json_encode(array_shift($this->answers)), 'model' => 'qwen9b', 'provider' => 'local', 'seconds' => 1]);
        });
    }

    public function test_a_faithful_summary_passes(): void
    {
        $this->assertSame(['hard' => [], 'soft' => []], (new StoryCheck)->problems(self::GOOD, self::SOURCES));
    }

    public function test_it_catches_what_the_sources_do_not_support(): void
    {
        $c = new StoryCheck;
        $p = $c->problems(['known' => ['At least 31 people were killed when a school bus crashed into a ravine.']] + self::GOOD, self::SOURCES);
        $this->assertStringContainsString('number 31', $p['hard'][0]);

        $p = $c->problems(['kind' => 'tech'] + self::GOOD, self::SOURCES);
        $this->assertStringContainsString('kind "tech" does not fit', $p['hard'][0]);

        $p = $c->problems(['title' => 'Parliament debates new fishing quota rules'] + self::GOOD, self::SOURCES);
        $this->assertStringContainsString('title and the bullets do not match', implode(' ', $p['hard']));

        $p = $c->problems(['known' => ['A school bus crashed, killing at least 24, Upstract reports.', 'Seven are critical.']] + self::GOOD, self::SOURCES);
        $this->assertStringContainsString('Upstract', implode(' ', $p['hard']));

        $p = $c->problems(['known' => ['At least 24 people were killed when a school bus crashed, said minister Aung Kyaw in Naypyidaw.']] + self::GOOD, self::SOURCES);
        $this->assertSame([], $p['hard']);
        $this->assertStringContainsString('Naypyidaw', $p['soft'][0]);          // a name from nowhere: worth a retry

        $this->assertSame([], $c->problems(['known' => ['Seven people are critical and 14 were hurt.', 'At least 24 died in the bus crash.']] + self::GOOD, self::SOURCES)['hard']);   // "Seven" in words
    }

    private function story(array $more = []): Story
    {
        $s = Story::create($more + ['title' => 'Bus crash in Myanmar', 'first_seen_at' => now()->subHours(3), 'last_seen_at' => now()->subHour(), 'confirmed_at' => now(), 'importance' => 9, 'status' => 'developing']);
        foreach (['Myanmar bus carrying students crashes into ravine, killing at least 24', 'At least 24 dead and 14 injured, seven critical, after Myanmar school bus plunges into ravine near Mandalay, Al Jazeera says'] as $i => $t) {
            $h = Headline::create(['source_key' => 'rss_bbc', 'external_id' => "h$i", 'title' => $t, 'published_at' => now()->subHours(2)]);
            StoryItem::create(['story_id' => $s->id, 'item_type' => 'headline', 'item_id' => $h->id]);
        }

        return $s;
    }

    public function test_a_wrong_answer_is_sent_back_once_and_the_corrected_one_is_saved(): void
    {
        $s = $this->story();
        $this->answers = [['kind' => 'tech'] + self::GOOD, self::GOOD];
        (new WriteStories([$s->id]))->handle(app(Analyst::class));

        $this->assertCount(2, $this->asked);
        $this->assertStringContainsString('YOUR ANSWER HAD PROBLEMS', $this->asked[1]);
        $this->assertStringContainsString('kind "tech" does not fit', $this->asked[1]);
        $this->assertSame('disaster', $s->fresh()->kind);
        $this->assertSame('fixed', Found::first()->outcome);
        $this->assertNotEmpty(Found::first()->first['hard']);
    }

    public function test_the_quality_report_runs_empty_and_with_findings(): void
    {
        $this->artisan('stories:quality')->assertSuccessful();
        $s = $this->story();
        $this->answers = [['kind' => 'tech'] + self::GOOD, self::GOOD];
        (new WriteStories([$s->id]))->handle(app(Analyst::class));
        $this->artisan('stories:quality', ['--hours' => 48])->expectsOutputToContain('the kind does not fit')->assertSuccessful();
    }

    public function test_reading_an_article_records_facts_and_drops_one_whose_number_is_not_in_the_text(): void
    {
        $s = $this->story();
        $this->answers = [['summary' => 'A school bus crashed near Mandalay.', 'where' => ['Mandalay'], 'who' => [], 'numbers' => ['24 killed'], 'says' => [],
            'confidence' => 'reported', 'facts' => [
                ['text' => 'At least 24 people were killed when the bus left the road near Mandalay.'],
                ['text' => 'Seven of the injured are in critical condition.', 'by' => 'hospital officials'],
                ['text' => 'The bus was carrying 58 passengers.'],                               // 58 is nowhere in the article
            ]]];
        $this->page = '<html><body><article>'.implode('', array_map(fn ($n) => "<p>Report {$n}: a school bus left the road near Mandalay on Sunday evening. At least 24 people were killed and 14 injured, hospital officials said; seven are in critical condition.</p>", ['one', 'two', 'three', 'four'])).'</article></body></html>';
        \App\Models\Headline::query()->update(['url' => 'https://news.test/bus']);
        (new \App\Jobs\FactCards)->handle(app(Analyst::class));

        $facts = \App\Models\StoryFact::where('story_id', $s->id)->get();
        $this->assertCount(2, $facts);                                           // the unsupported one is gone
        $this->assertSame('article', $facts[0]->tier);
        $this->assertSame('hospital officials', $facts->firstWhere('claimed_by', '!=', null)->claimed_by);
        $this->assertStringContainsString('ARTICLE:', $this->asked[0]);
        \App\Models\StoryFact::record($s->id, 'at least 24 PEOPLE were killed when the bus left the road near mandalay');   // said again: kept once
        $this->assertSame(2, \App\Models\StoryFact::count());
    }

    public function test_the_writer_is_shown_facts_first_then_summaries_then_headlines(): void
    {
        $s = $this->story();
        \App\Models\StoryFact::record($s->id, 'At least 24 people were killed near Mandalay.', ['tier' => 'article', 'source_name' => 'Al Jazeera']);
        \App\Models\Headline::query()->limit(1)->update(['summary' => 'A bus carrying students from a ceremony left a mountain road near Mandalay on Sunday evening and fell into a ravine.']);
        $this->answers = [self::GOOD];
        (new WriteStories([$s->id]))->handle(app(Analyst::class));
        $u = $this->asked[0];
        $this->assertTrue(strpos($u, 'FACTS (the strongest evidence') < strpos($u, "OUTLETS' OWN SUMMARIES") && strpos($u, "OUTLETS' OWN SUMMARIES") < strpos($u, 'HEADLINES (newest first'));
        $this->assertStringContainsString('[Al Jazeera]', $u);
        $this->assertStringContainsString('fell into a ravine', $u);
    }

    public function test_the_minutes_of_a_time_stamp_are_not_evidence_for_a_number(): void
    {
        $sources = "- Bus crashes near Mandalay, killing at least 24 (The Hindu, Nov 30 18:31)\n- At least 24 dead (ABC News, Nov 30 07:46)";
        $p = (new StoryCheck)->problems(['known' => ['At least 31 people were killed when a school bus crashed into a ravine.']] + self::GOOD, $sources);
        $this->assertStringContainsString('number 31', implode(' ', $p['hard']));
        $ok = (new StoryCheck)->problems(['known' => ['At least 24 people were killed in the crash, reported at 18:31.']] + self::GOOD, $sources);
        $this->assertSame([], $ok['hard']);   // a time the sources give is fine as a time
    }

    public function test_a_good_answer_costs_no_second_call(): void
    {
        $s = $this->story();
        $this->answers = [self::GOOD];
        (new WriteStories([$s->id]))->handle(app(Analyst::class));
        $this->assertCount(1, $this->asked);
        $this->assertSame(0, Found::count());
        $this->assertSame(self::GOOD['title'], $s->fresh()->title);
    }

    public function test_an_answer_still_wrong_does_not_replace_a_text_the_story_already_has(): void
    {
        $s = $this->story(['title' => 'Myanmar bus crash kills at least 24', 'known' => ['At least 24 people were killed.'], 'kind' => 'disaster', 'model' => 'qwen9b']);
        $bad = ['known' => ['At least 31 people were killed when a school bus crashed into a ravine.']] + self::GOOD;
        $this->answers = [$bad, $bad];
        (new WriteStories([$s->id]))->handle(app(Analyst::class));

        $this->assertSame('Myanmar bus crash kills at least 24', $s->fresh()->title);
        $this->assertNotNull($s->fresh()->written_at);                          // not asked again until there is new coverage
        $this->assertSame('kept_old', Found::first()->outcome);
        $this->assertSame($bad['known'], Found::first()->rejected['known']);
    }

    public function test_a_new_story_with_a_still_wrong_answer_is_saved_but_flagged(): void
    {
        $s = $this->story();
        $bad = ['known' => ['At least 31 people were killed when a school bus crashed into a ravine.']] + self::GOOD;
        $this->answers = [$bad, $bad];
        (new WriteStories([$s->id]))->handle(app(Analyst::class));
        $this->assertSame(self::GOOD['title'], $s->fresh()->title);
        $this->assertSame('flagged', Found::first()->outcome);
    }
}
