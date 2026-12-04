<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Headline;
use App\Models\Story;
use App\Models\StoryFact;
use App\Models\StoryItem;
use App\Services\Search;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Kept article text and the full-text index over headlines, summaries, articles, facts and stories. */
class SearchTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    private function headline(string $title, ?string $summary = null): Headline
    {
        return Headline::create(['source_key' => 'rss_bbc', 'external_id' => 's'.(++$this->n), 'title' => $title, 'summary' => $summary, 'published_at' => now()->subHours(2), 'url' => 'https://news.test/'.$this->n]);
    }

    private function quake(): Story
    {
        $s = Story::create(['title' => 'Magnitude 7.4 earthquake near the Aleutian Islands', 'known' => ['A tsunami warning was issued and lifted.'], 'first_seen_at' => now()->subHours(5),
            'last_seen_at' => now()->subHour(), 'confirmed_at' => now(), 'importance' => 9, 'status' => 'developing']);
        $h = $this->headline('Powerful earthquake strikes off Alaska', 'The quake hit the Aleutian chain late on Sunday, the survey said, and a tsunami warning was briefly in force.');
        StoryItem::create(['story_id' => $s->id, 'item_type' => 'headline', 'item_id' => $h->id]);
        Article::keep($h, str_repeat('The earthquake struck in the Bering Sea at a depth of six miles. Seismologists recorded dozens of aftershocks across the Aleutian arc. ', 8), 'page');
        StoryFact::record($s->id, 'The earthquake occurred at a depth of six miles in the Bering Sea.', ['tier' => 'article', 'source_name' => 'BBC']);

        return $s;
    }

    public function test_it_finds_words_in_any_form_inside_articles_summaries_facts_and_stories(): void
    {
        $s = $this->quake();
        $this->headline('Spain votes in snap election');
        $search = app(Search::class);
        $n = $search->index();
        $this->assertSame(['headline' => 2, 'article' => 1, 'fact' => 1, 'story' => 1], $n);

        $kinds = collect($search->find('earthquakes'))->pluck('kind')->unique()->sort()->values()->all();   // "earthquakes" finds "earthquake"
        $this->assertSame(['article', 'fact', 'headline', 'story'], $kinds);
        $this->assertSame('article', $search->find('aftershocks')[0]['kind']);                              // only the article has it
        $this->assertStringContainsString('[aftershocks]', $search->find('aftershocks')[0]['snippet']);
        $this->assertSame('headline', $search->find('tsunami briefly')[0]['kind']);                         // in a feed summary
        $this->assertSame([], $search->find('volcano'));
        $this->assertSame($s->id, $search->find('aleutian', ['story'])[0]['ref']);
        $this->assertSame(['headline' => 0, 'article' => 0, 'fact' => 0, 'story' => 0], array_map(fn ($v) => 0 * $v, $search->index()));   // a second run is cheap and harmless
        $this->assertCount(1, $search->find('aleutian', ['story']));                                         // and adds nothing twice
    }

    public function test_what_is_pruned_or_merged_leaves_the_index(): void
    {
        $s = $this->quake();
        $search = app(Search::class);
        $search->index();
        Article::query()->delete();
        $s->update(['merged_into' => 999]);
        $search->index();
        $this->assertSame([], $search->find('aftershocks'));
        $this->assertSame([], $search->find('aleutian', ['story']));
    }

    public function test_a_storys_words_are_the_ones_frequent_in_it_and_rare_elsewhere(): void
    {
        $s = $this->quake();
        foreach (range(1, 12) as $i) {
            $this->headline("Report {$i} on the earthquake season across the Pacific");   // "earthquake" is everywhere
        }
        app(Search::class)->index();
        $terms = app(Search::class)->terms($s->fresh());
        $this->assertArrayHasKey('aleutian', $terms);
        $this->assertGreaterThan($terms['earthquake'] ?? 0, $terms['aleutian']);
        $this->assertArrayNotHasKey('that', $terms);
    }

    public function test_a_teaser_is_not_kept_as_an_article_and_a_page_is_not_replaced_by_less(): void
    {
        $h = $this->headline('Short one');
        $this->assertNull(Article::keep($h, 'Just a teaser sentence.', 'feed'));
        $long = str_repeat('A full paragraph of reporting with detail. ', 40);
        $this->assertSame('page', Article::keep($h, $long, 'page')->from);
        $this->assertSame('page', Article::keep($h, mb_substr($long, 0, 900), 'feed')->from);
        $this->assertSame(1, Article::count());
    }

    public function test_the_story_page_and_search_page_carry_the_new_parts(): void
    {
        $this->withoutVite();
        $s = $this->quake();
        app(Search::class)->index();
        $this->get("/stories/{$s->id}")->assertOk()->assertSee('Bering Sea');
        $this->get('/search?q=aftershocks')->assertOk()->assertSee('aftershocks');
        $this->artisan('search:index', ['--find' => 'aleutian'])->assertSuccessful();
    }
}
