<?php

namespace Tests\Feature;

use App\Jobs\ProduceBroadcast;
use App\Jobs\WriteStories;
use App\Models\Advice;
use App\Models\Broadcast;
use App\Models\Headline;
use App\Models\Story;
use App\Models\StoryCheck as Found;
use App\Models\StoryFact;
use App\Models\StoryItem;
use App\Services\Analyst;
use App\Services\ScriptCheck;
use App\Services\StoryCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Piece 3: the narrative (summaries, the broadcast script) written in one house style and checked against the facts. */
class NarrativeCheckTest extends TestCase
{
    use RefreshDatabase;

    private const FACTS = [
        'At least 24 people were killed when the bus fell into a ravine near Mandalay.',
        'Fourteen passengers were injured, seven of them critically.',
        'The bus was carrying students home from a graduation ceremony.',
        'Rescue teams worked through the night to reach the wreckage.',
    ];

    private const TITLE = 'Myanmar school bus crash near Mandalay kills at least 24';

    public array $answers = [];

    public array $asked = [];   // [task, system, user]

    protected function setUp(): void
    {
        parent::setUp();
        config(['engine.analyst.url' => 'http://analyst.test', 'engine.analyst.token' => 'x']);
        Http::fake(function (Request $r) {
            $this->asked[] = [$r['task'], $r['system'], $r['user']];

            return Http::response(['content' => json_encode(array_shift($this->answers)), 'model' => 'qwen9b', 'provider' => 'local', 'seconds' => 1]);
        });
    }

    private function sources(): string
    {
        return "FACTS:\n- ".implode("\n- ", self::FACTS)."\n\nHEADLINES:\n- Myanmar school bus carrying 58 students plunges into ravine near Mandalay (BBC)";
    }

    private function answer(array $known): array
    {
        return ['title' => self::TITLE, 'known' => $known, 'kind' => 'disaster', 'mood' => 'grave', 'places' => ['Myanmar'], 'same' => true];
    }

    // --- A. one house style -------------------------------------------------------------------------------------------

    public function test_the_house_style_is_added_to_every_writing_task_and_only_to_those(): void
    {
        $llm = app(Analyst::class);
        foreach (['stories.write', 'broadcast.write', 'situation.write', 'stories.same', 'ask'] as $task) {
            $this->answers[] = ['ok' => true];
            $llm->ask($task, 'You write.', 'material');
        }
        $with = collect($this->asked)->filter(fn ($a) => str_contains($a[1], 'HOUSE STYLE: lead with the newest fact'))->pluck(0)->all();
        $this->assertSame(['stories.write', 'broadcast.write', 'situation.write'], array_values($with));
        $this->assertStringContainsString('none twice', config('engine.house_style.rules'));
    }

    // --- B. story summaries against the facts -------------------------------------------------------------------------

    public function test_a_summary_that_leaves_out_facts_is_told_which(): void
    {
        $c = new StoryCheck;
        $p = $c->problems($this->answer(['At least 24 people were killed when a school bus crashed near Mandalay.']), $this->sources(), self::FACTS, implode("\n", self::FACTS));
        $this->assertSame([], $p['hard']);
        $miss = collect($p['soft'])->first(fn ($x) => str_contains($x, 'leave out facts'));
        $this->assertNotNull($miss);
        $this->assertStringContainsString('graduation ceremony', $miss);
        $this->assertStringContainsString('Rescue teams', $miss);
        $this->assertStringNotContainsString('At least 24 people', $miss);   // that one is told

        // the same answer without facts: exactly the old checks
        $this->assertEmpty(array_filter($c->problems($this->answer(['At least 24 people were killed when a school bus crashed near Mandalay.']), $this->sources())['soft'],
            fn ($x) => str_contains($x, 'facts')));

        $good = $c->problems($this->answer(['At least 24 people were killed when a school bus crashed near Mandalay.', 'The bus was carrying students home from a graduation ceremony.',
            'Rescue teams worked through the night.']), $this->sources(), self::FACTS, implode("\n", self::FACTS));
        $this->assertSame(['hard' => [], 'soft' => []], $good);
    }

    public function test_a_fact_told_twice_is_flagged_with_the_pair(): void
    {
        $p = (new StoryCheck)->problems($this->answer(['At least 24 people were killed when a school bus crashed near Mandalay.', 'The crash near Mandalay killed 24.',
            'The bus was carrying students home from a graduation ceremony.']), $this->sources(), self::FACTS, implode("\n", self::FACTS));
        $twice = collect($p['soft'])->first(fn ($x) => str_contains($x, 'tell the same fact'));
        $this->assertNotNull($twice);
        $this->assertStringContainsString('bullet 1', $twice);
        $this->assertStringContainsString('bullet 2', $twice);
    }

    public function test_a_number_only_a_headline_has_is_flagged(): void
    {
        $p = (new StoryCheck)->problems($this->answer(['At least 24 people were killed when a school bus carrying 58 students crashed near Mandalay.',
            'The bus was carrying students home from a graduation ceremony.', 'Rescue teams worked through the night.']), $this->sources(), self::FACTS, implode("\n", self::FACTS));
        $this->assertSame([], $p['hard']);                                       // 58 is in a source: not invented
        $this->assertStringContainsString('Only a headline says 58', implode(' ', $p['soft']));
    }

    public function test_the_writer_gets_the_missing_facts_back_in_its_one_retry(): void
    {
        $s = Story::create(['title' => 'Bus crash in Myanmar', 'first_seen_at' => now()->subHours(3), 'last_seen_at' => now()->subHour(), 'confirmed_at' => now(), 'importance' => 9, 'status' => 'developing']);
        $h = Headline::create(['source_key' => 'rss_bbc', 'external_id' => 'h1', 'title' => 'Myanmar school bus plunges into ravine near Mandalay, 24 dead', 'published_at' => now()->subHours(2)]);
        StoryItem::create(['story_id' => $s->id, 'item_type' => 'headline', 'item_id' => $h->id]);
        foreach (self::FACTS as $f) {
            StoryFact::record($s->id, $f, ['tier' => 'article', 'source_name' => 'Al Jazeera']);
        }
        $this->answers = [$this->answer(['At least 24 people were killed when a school bus crashed near Mandalay.']),
            $this->answer(['At least 24 people were killed when a school bus crashed near Mandalay.', 'The bus was carrying students home from a graduation ceremony.', 'Rescue teams worked through the night.'])];
        (new WriteStories([$s->id]))->handle(app(Analyst::class));

        $this->assertCount(2, $this->asked);
        $this->assertStringContainsString('HOUSE STYLE', $this->asked[0][1]);
        $this->assertStringContainsString('leave out facts', $this->asked[1][2]);
        $this->assertStringContainsString('Fourteen passengers were injured', $this->asked[1][2]);
        $this->assertSame('fixed', Found::first()->outcome);
        $this->assertCount(3, $s->fresh()->known);
    }

    // --- C. the broadcast script before it is recorded ----------------------------------------------------------------

    private function scriptStory(): Story
    {
        $s = Story::create(['title' => 'Bus crash in Myanmar kills 24', 'known' => ['At least 24 people were killed when a school bus crashed near Mandalay.', 'Seven of the injured are critical.'],
            'first_seen_at' => now()->subHours(3), 'last_seen_at' => now()->subHour(), 'confirmed_at' => now(), 'importance' => 9, 'status' => 'developing']);
        StoryFact::record($s->id, self::FACTS[0], ['tier' => 'article', 'source_name' => 'Al Jazeera']);
        $h = Headline::create(['source_key' => 'rss_bbc', 'external_id' => 'h9', 'title' => 'Bus crash: 58 feared dead', 'published_at' => now()->subHours(2)]);
        StoryItem::create(['story_id' => $s->id, 'item_type' => 'headline', 'item_id' => $h->id]);   // a headline: not evidence once there are facts

        return $s;
    }

    private function script(Story $s): array
    {
        return [
            ['key' => 'open', 'title' => 'The evening edition', 'lines' => [['speaker' => 'anchor', 'text' => 'The headlines. 31 dead in a bus crash.', 'mood' => 'level']]],
            ['key' => 'desk-world', 'title' => 'World', 'lines' => [
                ['speaker' => 'world', 'story_id' => $s->id, 'mood' => 'grave', 'chyron' => $s->title,
                    'text' => 'Also today, a school bus crashed into a ravine near Mandalay in Myanmar. At least 24 people were killed. Officials fear 58 may be dead. Seven of the injured are in critical condition.'],
                ['speaker' => 'world', 'story_id' => $s->id, 'mood' => 'grave', 'text' => 'Upstract says 58 died.'],
            ]],
        ];
    }

    public function test_in_advise_mode_the_script_is_unchanged_and_each_problem_is_recorded(): void
    {
        $s = $this->scriptStory();
        $segs = $this->script($s);
        $r = (new ScriptCheck)->run($segs, 7, 'evening', 'advise');

        $this->assertSame($segs, $r['segments']);
        $this->assertSame([2, 3, 0], [$r['lines'], $r['problems'], $r['repaired']]);
        $n = Advice::where('piece', 'broadcast_check')->where('action', 'number')->get();
        $this->assertCount(2, $n);
        $this->assertSame('58', $n[0]->detail['number']);
        $this->assertSame('evening', $n[0]->detail['edition']);
        $this->assertSame('advised', $n[0]->status);
        $this->assertSame(1, Advice::where('action', 'upstract')->count());
        $this->assertSame(0, Advice::where('action', 'number')->where('detail', 'like', '%31%')->count());   // the anchor's line has no story: not checked
    }

    public function test_in_act_mode_lines_are_repaired_by_code_and_never_left_empty(): void
    {
        $s = $this->scriptStory();
        $r = (new ScriptCheck)->run($this->script($s), 7, 'evening', 'act');
        $lines = $r['segments'][1]['lines'];

        // the sentence with the unsupported number is dropped; the lead-in and the rest stay
        $this->assertSame('Also today, a school bus crashed into a ravine near Mandalay in Myanmar. At least 24 people were killed. Seven of the injured are in critical condition.', $lines[0]['text']);
        // nothing left of substance: told again from what we know
        $this->assertSame('At least 24 people were killed when a school bus crashed near Mandalay. Seven of the injured are critical.', $lines[1]['text']);
        $this->assertNotEmpty($lines[1]['beats']);
        $this->assertSame($s->id, $lines[1]['story_id']);
        $this->assertSame('The headlines. 31 dead in a bus crash.', $r['segments'][0]['lines'][0]['text']);   // no story_id: untouched
        $this->assertSame(2, $r['repaired']);
        $this->assertSame('done', Advice::where('action', 'number')->first()->status);

        $this->artisan('stories:quality')->expectsOutputToContain('story lines checked: 2 · problems: 3 · repaired: 2')->assertSuccessful();
    }

    public function test_a_check_that_fails_never_fails_the_edition(): void
    {
        $this->app->instance(ScriptCheck::class, new class extends ScriptCheck
        {
            public function run(array $segments, ?int $broadcastId, string $edition, ?string $mode = null): array
            {
                throw new \RuntimeException('boom');
            }
        });
        $s = $this->scriptStory();
        $segs = $this->script($s);
        $b = Broadcast::create(['edition' => 'evening', 'date' => now()->toDateString()]);
        $this->assertSame($segs, ProduceBroadcast::checked($segs, $b));
    }

    public function test_off_checks_nothing(): void
    {
        $s = $this->scriptStory();
        $segs = $this->script($s);
        $this->assertSame($segs, (new ScriptCheck)->run($segs, 7, 'evening', 'off')['segments']);
        $this->assertSame(0, Advice::count());
    }
}
