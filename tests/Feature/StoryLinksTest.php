<?php

namespace Tests\Feature;

use App\Models\Headline;
use App\Models\Story;
use App\Models\StoryItem;
use App\Models\StoryLink;
use App\Services\Analyst;
use App\Services\Stories;
use App\Services\StoryLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** One event told as two stories: code proposes the pair, the analyst is asked once, "same" merges them. */
class StoryLinksTest extends TestCase
{
    use RefreshDatabase;

    public array $asked = [];

    public string $relation = 'same';

    public bool $fails = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['engine.analyst.url' => 'http://analyst.test', 'engine.analyst.token' => 'x']);
        Http::fake(function (Request $r) {
            $this->asked[] = $r['user'] ?? '';

            return $this->fails ? Http::response(['error' => 'model not loaded'], 500)
                : Http::response(['content' => json_encode(['relation' => $this->relation]), 'model' => 'qwen9b', 'provider' => 'local', 'seconds' => 1]);
        });
    }

    private int $n = 0;

    private function story(string $title, array $headlines, array $more = []): Story
    {
        $s = Story::create($more + ['title' => $title, 'first_seen_at' => now()->subHours(6), 'last_seen_at' => now()->subHour(), 'confirmed_at' => now(),
            'importance' => 8, 'status' => 'steady', 'sources' => count($headlines), 'countries' => ['Spain']]);
        foreach ($headlines as $t) {
            $h = Headline::create(['source_key' => 'rss_bbc', 'external_id' => 'h'.(++$this->n), 'title' => $t, 'published_at' => now()->subHours(2)]);
            StoryItem::create(['story_id' => $s->id, 'item_type' => 'headline', 'item_id' => $h->id]);
        }

        return $s;
    }

    private function spain(): array
    {
        return [
            $this->story('Spain conservative party wins plurality in snap election', [
                'Conservatives win Spain election but need far right to govern, ending Sanchez era',
                'Feijoo celebrates victory in Spain election as Sanchez concedes defeat', 'Spain election: People\'s Party wins most seats',
            ], ['followed_since' => now()->subDay()]),
            $this->story('Sanchez resigns as Socialist leader after Spain election loss', [
                'Pedro Sanchez quits as Socialist Party leader after Spain election defeat', 'Sanchez resigns following election loss to conservatives in Spain',
            ]),
        ];
    }

    public function test_the_same_event_told_twice_is_merged_into_the_followed_story(): void
    {
        [$won, $quit] = $this->spain();
        $other = $this->story('Volcano erupts in Iceland near Grindavik', ['Lava reaches Grindavik as Iceland volcano erupts'], ['countries' => ['Iceland']]);

        $this->assertSame(1, app(StoryLinks::class)->check(app(Analyst::class)));

        $this->assertCount(1, $this->asked);                                    // only the likely pair, not the volcano
        $this->assertStringContainsString('STORY A', $this->asked[0]);
        $this->assertSame($won->id, $quit->fresh()->merged_into);               // the followed one keeps everything
        $this->assertSame(5, StoryItem::where('story_id', $won->id)->count());
        $this->assertNull($won->fresh()->written_at);                           // to be told again from all the coverage
        $this->assertSame('same', StoryLink::between($won->id, $quit->id)->relation);
        $this->assertNull($other->fresh()->merged_into);
    }

    public function test_related_stories_are_linked_not_merged_and_never_asked_about_twice(): void
    {
        $this->relation = 'related';
        [$won, $quit] = $this->spain();
        $links = app(StoryLinks::class);

        $this->assertSame(0, $links->check(app(Analyst::class)));
        $this->assertNull($quit->fresh()->merged_into);
        $this->assertSame('related', StoryLink::between($quit->id, $won->id)->relation);
        $this->assertTrue(Stories::related($won->fresh())->contains('id', $quit->id));

        $links->check(app(Analyst::class));
        $this->assertCount(1, $this->asked);                                    // judged once
    }

    public function test_stories_about_different_countries_or_with_little_in_common_are_not_proposed(): void
    {
        $this->story('Singer Mike Love dies at 85', ['Beach Boys co-founder Mike Love dies at 85'], ['countries' => ['United States']]);
        $this->story('Guitarist Andy Taylor dies at 65', ['Duran Duran guitarist Andy Taylor dies at 65'], ['countries' => ['United Kingdom']]);
        $this->assertCount(0, app(StoryLinks::class)->candidates());
    }

    public function test_a_failing_analyst_or_the_switch_changes_nothing(): void
    {
        [$won, $quit] = $this->spain();
        $this->fails = true;
        $this->assertSame(0, app(StoryLinks::class)->check(app(Analyst::class)));
        $this->assertNull($quit->fresh()->merged_into);
        $this->assertSame(0, StoryLink::count());                               // asked again next time

        $this->fails = false;
        config(['engine.stories.merge.enabled' => false]);
        $before = count($this->asked);
        $this->assertSame(0, app(StoryLinks::class)->check(app(Analyst::class)));
        $this->assertCount($before, $this->asked);
    }
}
