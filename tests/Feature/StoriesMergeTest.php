<?php

namespace Tests\Feature;

use App\Models\FactCard;
use App\Models\Story;
use App\Models\StoryItem;
use App\Services\Stories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One event told as two stories can be folded into one by hand; a stray headline can be moved or released. */
class StoriesMergeTest extends TestCase
{
    use RefreshDatabase;

    private function story(string $title, array $more = []): Story
    {
        return Story::create($more + ['title' => $title, 'first_seen_at' => now()->subHours(5), 'last_seen_at' => now()->subHour(), 'confirmed_at' => now(),
            'importance' => 5, 'status' => 'steady']);
    }

    public function test_merge_moves_coverage_and_leaves_a_pointer(): void
    {
        $won = $this->story('Conservatives win the election', ['followed_since' => now()->subDay(),
            'aired' => [['broadcast' => 1, 'edition' => 'morning', 'at' => now()->subHours(8)->toIso8601String(), 'speaker' => 'tom', 'text' => 'They won.']]]);
        $quit = $this->story('The prime minister resigns as party leader', ['first_seen_at' => now()->subHours(9)]);
        StoryItem::create(['story_id' => $won->id, 'item_type' => 'headline', 'item_id' => 1]);
        StoryItem::create(['story_id' => $quit->id, 'item_type' => 'headline', 'item_id' => 2]);
        StoryItem::create(['story_id' => $quit->id, 'item_type' => 'headline', 'item_id' => 3]);
        $card = FactCard::create(['story_id' => $quit->id, 'source_type' => 'article', 'source_id' => 2, 'summary' => 'He resigned.']);

        $this->assertSame(2, Stories::merge($quit, $won));

        $this->assertSame(3, StoryItem::where('story_id', $won->id)->count());
        $this->assertSame($won->id, $card->fresh()->story_id);
        $this->assertSame($won->id, $quit->fresh()->merged_into);
        $this->assertEquals(0, $quit->fresh()->importance);
        $won->refresh();
        $this->assertTrue($won->first_seen_at->lt(now()->subHours(8)));          // the earlier of the two
        $this->assertNotNull($won->followed_since);
        $this->assertCount(1, $won->aired);
        $this->assertSame(0, Story::live()->where('id', $quit->id)->count());    // gone from every listing

        $this->assertSame(0, Stories::merge($quit->fresh(), $won));              // twice does nothing
        $this->assertSame(0, Stories::merge($won, $won));
    }

    public function test_pruning_does_not_undo_a_merge(): void
    {
        $won = $this->story('Conservatives win the election in Spain');
        $quit = $this->story('Sanchez resigns as Socialist leader');
        $n = 0;
        $add = function (Story $s, string $title, string $source) use (&$n) {
            $h = \App\Models\Headline::create(['source_key' => $source, 'external_id' => 'p'.(++$n), 'title' => $title, 'published_at' => now()->subHours(2)]);
            StoryItem::create(['story_id' => $s->id, 'item_type' => 'headline', 'item_id' => $h->id]);
        };
        $add($won, 'Conservatives win election in Spain with record turnout', 'rss_bbc');
        $add($won, 'Spain election: conservatives win as turnout hits record', 'rss_cna');
        $add($won, 'Conservatives win Spain election, record turnout reported', 'rss_bbc');
        $add($quit, 'Sanchez resigns as Socialist party leader after defeat', 'rss_bbc');
        $add($quit, 'Socialist leader Sanchez resigns following defeat', 'rss_cna');

        Stories::merge($quit, $won);
        app(Stories::class)->prune();

        $this->assertSame(5, StoryItem::where('story_id', $won->id)->count());   // the smaller group stays: it was put there

        StoryItem::query()->update(['pinned' => false]);                          // and without the pin it would be released again
        app(Stories::class)->prune();
        $this->assertSame(3, StoryItem::where('story_id', $won->id)->count());
    }

    public function test_a_split_releases_strays_but_not_what_a_merge_put_there(): void
    {
        $s = $this->story('Sanchez resigns as Socialist leader');
        foreach (['Sanchez resigns as Socialist leader after defeat', 'European far right celebrates conservative victory', 'Storm floods the coast of Portugal'] as $i => $t) {
            $h = \App\Models\Headline::create(['source_key' => 'rss_bbc', 'external_id' => "s$i", 'title' => $t, 'published_at' => now()]);
            StoryItem::create(['story_id' => $s->id, 'item_type' => 'headline', 'item_id' => $h->id, 'pinned' => $i === 1]);
        }
        $this->assertSame(1, Stories::split($s));                                // the storm goes; the merged angle stays
        $this->assertSame(2, StoryItem::where('story_id', $s->id)->count());
    }

    public function test_the_command_merges_and_refuses_what_is_not_there(): void
    {
        $a = $this->story('A');
        $b = $this->story('B');
        StoryItem::create(['story_id' => $b->id, 'item_type' => 'headline', 'item_id' => 7]);
        $this->artisan('stories:merge', ['from' => 999, 'into' => $a->id])->assertFailed();
        $this->artisan('stories:merge', ['from' => $b->id, 'into' => $a->id])->assertSuccessful();
        $this->assertSame($a->id, $b->fresh()->merged_into);
    }

    public function test_a_headline_moved_to_another_story_never_rejoins_the_first(): void
    {
        $a = $this->story('A guitarist dies');
        $b = $this->story('A singer dies');
        StoryItem::create(['story_id' => $a->id, 'item_type' => 'headline', 'item_id' => 11]);
        Stories::move(11, $b->id);
        $this->assertSame($b->id, StoryItem::where('item_id', 11)->value('story_id'));
        $this->assertContains($a->id, cache('story_excluded')[11]);
    }
}
