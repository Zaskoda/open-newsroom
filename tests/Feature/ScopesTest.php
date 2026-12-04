<?php

namespace Tests\Feature;

use App\Models\Advice;
use App\Models\FactCard;
use App\Models\Headline;
use App\Models\Story;
use App\Models\StoryEntity;
use App\Models\StoryFact;
use App\Models\StoryItem;
use App\Models\StoryLink;
use App\Models\StoryScope;
use App\Models\StoryScopeChange;
use App\Services\Analyst;
use App\Services\Scopes;
use App\Services\Stories;
use App\Services\StoryGraph;
use App\Services\StoryLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Scopes (what a story covers), the membership test and its three uses, the story graph and its unreported connections. */
class ScopesTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{task: string, system: string, user: string}> */
    public array $asked = [];

    /** Answers given in turn (the last one repeats). */
    public array $answers = [];

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['engine.analyst.url' => 'http://analyst.test', 'engine.analyst.token' => 'x', 'engine.stories.scope.mode' => 'advise']);
        Http::fake(function (Request $r) {
            $this->asked[] = ['task' => $r['task'] ?? '', 'system' => $r['system'] ?? '', 'user' => $r['user'] ?? ''];
            $a = $this->answers[min(count($this->asked), count($this->answers)) - 1] ?? [];

            return Http::response(['content' => json_encode($a), 'model' => 'qwen9b', 'provider' => 'local', 'seconds' => 1]);
        });
    }

    private function story(string $title, array $headlines = [], array $more = []): Story
    {
        $s = Story::create($more + ['title' => $title, 'first_seen_at' => now()->subHours(6), 'last_seen_at' => now()->subHour(), 'confirmed_at' => now(),
            'importance' => 8, 'status' => 'steady', 'sources' => count($headlines), 'countries' => ['Spain']]);
        foreach ($headlines as $t) {
            $this->headline($t, $s);
        }

        return $s;
    }

    private function headline(string $title, ?Story $s = null, array $more = [], bool $pinned = false): Headline
    {
        $h = Headline::create($more + ['source_key' => 'rss_bbc', 'external_id' => 'h'.(++$this->n), 'title' => $title, 'published_at' => now()->subHours(2)]);
        if ($s) {
            StoryItem::create(['story_id' => $s->id, 'item_type' => 'headline', 'item_id' => $h->id, 'pinned' => $pinned]);
        }

        return $h;
    }

    /** A Spain-election scope, as code and the model would leave it. */
    private function spainScope(Story $s, array $more = []): StoryScope
    {
        return StoryScope::create($more + ['story_id' => $s->id, 'event' => 'Spain\'s conservatives win the general election and Pedro Sánchez concedes.',
            'who' => ['Pedro Sánchez', 'Alberto Núñez Feijóo'], 'where' => ['Spain', 'Madrid'], 'from_date' => now()->subDay()->toDateString(),
            'terms' => ['election', 'socialist', 'conservative'], 'includes' => ['coalition talks'], 'excludes' => ['Catalan independence referendum'],
            'by' => 'qwen9b', 'built_at' => now(), 'asked_at' => now()->subHour()]);
    }

    // --- A. the scope ---------------------------------------------------------------------------------------------------

    public function test_code_builds_who_where_and_dates_from_the_cards_and_facts(): void
    {
        $s = $this->story('Conservatives win Spain election', ['Conservatives win Spain election'], ['places' => ['Madrid']]);
        $card = fn (int $id, string $outlet, array $who, array $where = [], ?string $on = null) => FactCard::create(['story_id' => $s->id, 'source_type' => 'article',
            'source_id' => $id, 'source_name' => $outlet, 'summary' => 'x', 'who' => $who, 'where' => $where, 'happened_on' => $on]);
        $card(1, 'Reuters', ['Alberto Núñez Feijóo (PP leader)', 'Pedro Sánchez'], ['Madrid, Spain'], now()->subDays(2)->toDateString());
        $card(2, 'AP', ['Pedro Sanchez', 'Socialist Party', 'Spanish Prime Minister'], ['Madrid']);
        $card(3, 'El País', ['Alberto Núñez Feijóo', 'Socialist Party', 'Maricarmen Abascal']);   // a voter quoted once
        StoryFact::record($s->id, 'The Socialists lost 30 seats in the vote.', ['claimed_by' => 'Pedro Sánchez']);

        $scope = app(Scopes::class)->refresh($s);

        $this->assertSame('Pedro Sánchez', $scope->who[0]);                       // most cited first; "Sanchez" is the same name
        $this->assertEqualsCanonicalizing(['Pedro Sánchez', 'Alberto Núñez Feijóo', 'Socialist Party'], $scope->who);   // the description in brackets dropped
        $this->assertEqualsCanonicalizing(['Madrid', 'Spain'], $scope->where);
        $this->assertSame(now()->subDays(2)->toDateString(), $scope->from_date->toDateString());
        $this->assertSame('Conservatives win Spain election', $scope->event);      // code's own event until the model writes one
        $this->assertSame('code', $scope->by);
        $this->assertSame('created', StoryScopeChange::where('story_id', $s->id)->value('change'));
        $kinds = StoryEntity::where('story_id', $s->id)->pluck('kind', 'norm');
        $this->assertSame('person', $kinds['pedro sanchez']);
        $this->assertSame('org', $kinds['socialist party']);
        $this->assertSame('place', $kinds['madrid']);
        $this->assertSame(3.0, StoryEntity::where('story_id', $s->id)->where('norm', 'pedro sanchez')->value('weight'));   // Reuters, AP, the fact

        // new evidence: a name two more outlets give joins, and the change is logged
        $card(4, 'BBC', ['Santiago Abascal']);
        $card(5, 'CNA', ['Santiago Abascal (Vox)']);
        app(Scopes::class)->refresh($s);
        $this->assertSame(['who' => ['Santiago Abascal']], StoryScopeChange::where('story_id', $s->id)->where('change', 'grew')->first()->detail);
    }

    /** The fact cards' who/where of the real Spain-election story (719, 2026-11-30): [outlet, who, where]. */
    private const CARDS_719 = [
        ['Wikipedia Current events (citing BBC)', null, null],
        ['France 24 (France)', ['Antonia Kerringan', 'Pedro Sanchez'], ['Madrid', 'Spain']],
        ['Al Jazeera', ['Pedro Sanchez', 'Spanish Prime Minister'], ['Madrid', 'Spain']],
        ['Wikipedia Current events (citing AP, BBC, Razón y Saber)', null, null],
        ['ABC News (Australia)', ['Prime Minister Pedro Sanchez', 'Maricarmen Abascal', 'Beatriz Duro', 'Cristina Gomez', 'People\'s Party', 'Vox party'], ['Spain', 'Madrid', 'Ceuta']],
        ['El País América (Latin America, Spanish)', ['Donald Trump', 'Pedro Sánchez', 'Alberto Núñez Feijóo', 'Santiago Abascal', 'El País América'], ['Spain', 'Washington', 'Ankara', 'Rota', 'Morón']],
        ['The Guardian World', ['People\'s party (PP)', 'Vox', 'Pedro Sánchez'], ['Spain']],
        ['Diario de Prairie', ['Partido Popular (PP)', 'Partido Socialista Obrero Español (PSOE)', 'Pedro Sánchez', 'Alberto Núñez Feijóo', 'Vox'], ['Spain', 'Madrid', 'PP headquarters (calle Génova)']],
        ['CNA (Singapore)', ['Pedro Sanchez', 'Socialist Party', 'People\'s Party (PP)', 'Vox'], ['Spain', 'Madrid']],
        ['El País América (Latin America, Spanish)', ['Pedro Sánchez', 'PSOE'], ['PSOE', 'Spain']],
    ];

    public function test_the_real_spain_scope_keeps_the_names_many_outlets_give_and_only_places(): void
    {
        $s = $this->story('Spain\'s Pedro Sanchez Resigns As Socialist Leader After Election Loss', [], ['first_seen_at' => '2026-11-26 09:00:00']);
        foreach (self::CARDS_719 as $i => [$outlet, $who, $where]) {
            FactCard::create(['story_id' => $s->id, 'source_type' => 'article', 'source_id' => $i + 1, 'source_name' => $outlet, 'summary' => 'x', 'who' => $who, 'where' => $where]);
        }

        $scope = app(Scopes::class)->refresh($s);

        // before: 12 names (a voter, a lawyer, a bare role, three spellings of Sánchez, Vox twice) and ten "places"
        $who = array_map([Scopes::class, 'norm'], $scope->who);
        $this->assertSame('pedro sanchez', $who[0]);
        $this->assertEqualsCanonicalizing(['pedro sanchez', 'people s party', 'vox', 'alberto nunez feijoo', 'psoe', 'socialist party'], $who);
        $this->assertLessThanOrEqual(Scopes::NAMES['who_max'], count($who));
        $this->assertSame(['Spain', 'Madrid'], $scope->where);   // no PSOE, no PP headquarters, no Ankara or Rota
        $w = StoryEntity::where('story_id', $s->id)->pluck('weight', 'norm');
        $this->assertSame(8.0, $w['pedro sanchez']);           // seven outlets and the title
        $this->assertSame(4.0, $w['people s party']);          // People's Party, People's party (PP), Partido Popular (PP)
        $this->assertSame(4.0, $w['vox']);                     // "Vox party" is Vox

        // the membership test is no weaker for it
        $scope->update(['terms' => ['sanchez', 'nunez', 'pedro', 'feijoo', 'franco', 'alberto', 'socialist', 'spanish', 'defeat', 'wing', 'spain', 'psoe']]);
        $old = new StoryScope(['who' => ['Pedro Sanchez', 'People\'s Party', 'Vox', 'Alberto Núñez Feijóo', 'Antonia Kerringan', 'Spanish Prime Minister',
            'Prime Minister Pedro Sanchez', 'Maricarmen Abascal', 'Beatriz Duro', 'Cristina Gomez', 'Vox party', 'Donald Trump'],
            'where' => ['Spain', 'Madrid', 'Ceuta', 'Washington', 'Ankara', 'Rota', 'Morón', 'PP headquarters', 'PSOE', 'United States of America'],
            'from_date' => '2026-11-26', 'terms' => $scope->terms, 'includes' => [], 'excludes' => []]);
        $scopes = app(Scopes::class);
        foreach (['Pedro Sanchez concedes defeat in Spanish election', 'Who Is Alberto Núñez Feijóo, Spain\'s Presumed New Leader?',
            'Spain\'s Pedro Sanchez Resigns As Socialist Leader After Election Loss', 'Vox surges as the People\'s Party wins Spain\'s election',
            'Feijóo vows to form a government in Madrid'] as $t) {
            $this->assertSame('inside', $scopes->fits($scope->fresh(), $t, '2026-11-30')['verdict'], $t);
            $this->assertGreaterThanOrEqual($scopes->fits($old, $t, '2026-11-30')['score'], $scopes->fits($scope->fresh(), $t, '2026-11-30')['score'], $t);
        }
        $this->assertSame('outside', $scopes->fits($scope->fresh(), 'Australia: what\'s the result in your electorate?', '2026-11-30')['verdict']);
    }

    public function test_a_locked_who_or_where_is_never_rebuilt(): void
    {
        $s = $this->story('Conservatives win Spain election');
        $scopes = app(Scopes::class);
        $scopes->edit($s, ['who' => ['Beatriz Duro'], 'where' => ['Ceuta']], 'by hand');
        foreach (['Reuters', 'AP', 'BBC'] as $i => $o) {
            FactCard::create(['story_id' => $s->id, 'source_type' => 'article', 'source_id' => $i + 1, 'source_name' => $o, 'summary' => 'x',
                'who' => ['Pedro Sánchez'], 'where' => ['Madrid']]);
        }
        $scope = $scopes->refresh($s);
        $this->assertSame(['Beatriz Duro'], $scope->who);
        $this->assertSame(['Ceuta'], $scope->where);
    }

    public function test_the_models_scope_is_checked_and_kept_when_good(): void
    {
        $s = $this->story('Conservatives win Spain election', ['Feijoo wins Spain election as Sanchez concedes']);
        StoryFact::record($s->id, 'The People\'s Party won 137 seats in the Spanish general election.');
        $scope = app(Scopes::class)->refresh($s);
        $this->answers = [['event' => 'The People\'s Party won the Spanish general election with 137 seats.', 'includes' => ['coalition talks', 'Sanchez concedes'],
            'excludes' => ['Catalan independence referendum']]];

        $this->assertSame(1, app(Scopes::class)->ask(app(Analyst::class)));

        $scope->refresh();
        $this->assertCount(1, $this->asked);
        $this->assertSame('stories.scope', $this->asked[0]['task']);
        $this->assertStringContainsString('WHO (from the articles)', $this->asked[0]['user']);
        $this->assertSame('The People\'s Party won the Spanish general election with 137 seats.', $scope->event);
        $this->assertSame('qwen9b', $scope->by);
        $this->assertSame(['Catalan independence referendum'], $scope->excludes);
        $this->assertSame(0, app(Scopes::class)->ask(app(Analyst::class)));       // never the same thing twice
        $this->assertCount(1, $this->asked);
    }

    public function test_a_bad_scope_answer_is_retried_once_then_replaced_by_the_title(): void
    {
        $s = $this->story('Conservatives win Spain election', ['Feijoo wins Spain election as Sanchez concedes']);
        StoryFact::record($s->id, 'The People\'s Party won 137 seats in the Spanish general election.');
        $scope = app(Scopes::class)->refresh($s);
        $bad = ['event' => 'Feijoo won 150 seats as Ayuso cheered.', 'includes' => ['what happens next when the new government forms its cabinet and sets a budget', 'coalition talks'], 'excludes' => []];
        $this->answers = [$bad, $bad];

        app(Scopes::class)->ask(app(Analyst::class));

        $this->assertCount(2, $this->asked);                                       // one retry
        $this->assertStringContainsString('The number 150 is not in the material', $this->asked[1]['user']);
        $this->assertStringContainsString('Ayuso', $this->asked[1]['user']);
        $this->assertStringContainsString('not a short phrase', $this->asked[1]['user']);
        $scope->refresh();
        $this->assertSame('Conservatives win Spain election', $scope->event);     // the code-built event
        $this->assertSame('code', $scope->by);
        $this->assertSame(['coalition talks'], $scope->includes);                  // only the valid phrase kept
        $this->assertNotNull($scope->asked_at);
        $this->assertTrue(StoryScopeChange::where('story_id', $s->id)->where('change', 'model')->first()->detail['fallback']);
    }

    public function test_a_field_edited_by_hand_is_never_overwritten(): void
    {
        $s = $this->story('Conservatives win Spain election', ['Feijoo wins Spain election']);
        FactCard::create(['story_id' => $s->id, 'source_type' => 'article', 'source_id' => 1, 'summary' => 'The PP won.', 'who' => ['Pedro Sánchez']]);
        $scopes = app(Scopes::class);
        $scopes->refresh($s);
        $scopes->edit($s, ['event' => 'Spain\'s election of November 29 and the government it produces.', 'who' => ['Alberto Núñez Feijóo']], 'too narrow');

        FactCard::create(['story_id' => $s->id, 'source_type' => 'article', 'source_id' => 2, 'summary' => 'Vox gained.', 'who' => ['Santiago Abascal']]);
        $scopes->refresh($s);
        $this->answers = [['event' => 'The PP won.', 'includes' => ['coalition talks'], 'excludes' => []]];
        $scopes->ask(app(Analyst::class));

        $scope = StoryScope::where('story_id', $s->id)->first();
        $this->assertSame(['Alberto Núñez Feijóo'], $scope->who);
        $this->assertSame('Spain\'s election of November 29 and the government it produces.', $scope->event);
        $this->assertSame('hand', $scope->by);
        $this->assertSame(['coalition talks'], $scope->includes);                   // not locked: the model may write it
        $this->assertSame(['event', 'who'], $scope->locked);
        $this->assertSame('hand', StoryScopeChange::where('story_id', $s->id)->where('change', 'hand')->value('by'));
    }

    public function test_a_merge_widens_the_scope_and_logs_it(): void
    {
        $won = $this->story('Conservatives win Spain election', ['Conservatives win Spain election']);
        $quit = $this->story('Sanchez resigns as Socialist leader', ['Sanchez resigns as Socialist leader'], ['first_seen_at' => now()->subDays(3)]);
        $this->spainScope($won, ['who' => ['Alberto Núñez Feijóo'], 'excludes' => ['Sanchez resigns', 'Catalan independence referendum']]);
        StoryScope::create(['story_id' => $quit->id, 'event' => 'Sánchez resigns.', 'who' => ['Pedro Sánchez'], 'where' => ['Spain'],
            'from_date' => now()->subDays(3)->toDateString(), 'terms' => ['resign'], 'by' => 'code', 'built_at' => now(), 'asked_at' => now()->subHour()]);

        Stories::merge($quit, $won);

        $scope = StoryScope::where('story_id', $won->id)->first();
        $this->assertSame(['Alberto Núñez Feijóo', 'Pedro Sánchez'], $scope->who);
        $this->assertSame(now()->subDays(3)->toDateString(), $scope->from_date->toDateString());
        $this->assertSame(['Catalan independence referendum'], $scope->excludes);  // what it now holds cannot be outside it
        $log = StoryScopeChange::where('story_id', $won->id)->where('change', 'merge')->first();
        $this->assertSame($quit->id, $log->detail['from']);
        $this->assertSame(['Sanchez resigns'], $log->detail['dropped_excludes']);
        $this->assertSame(0, StoryEntity::where('story_id', $quit->id)->count());
        StoryFact::record($won->id, 'The People\'s Party won the election.');
        $this->assertTrue(app(Scopes::class)->due(4)->contains('story_id', $won->id));   // the model writes the event again
    }

    // --- B. the membership test and its uses ----------------------------------------------------------------------------

    public function test_fits_scores_inside_outside_place_outside_dates_and_excludes(): void
    {
        $scope = $this->spainScope($this->story('Conservatives win Spain election'));
        $fits = fn ($text, $date = null) => app(Scopes::class)->fits($scope, $text, $date ?? now());

        $in = $fits('Sánchez resigns as Socialist leader after Spain election defeat');
        $this->assertSame('inside', $in['verdict']);
        $this->assertSame(4.5, $in['score']);
        $this->assertContains('names pedro sanchez', $in['reasons']);

        $place = $fits('Portugal election: socialists win snap vote');
        $this->assertSame('outside', $place['verdict']);
        $this->assertContains('wrong place: Portugal', $place['reasons']);

        $old = $fits('Sánchez calls a snap election in Spain', now()->subDays(20));
        $this->assertSame('outside', $old['verdict']);
        $this->assertStringStartsWith('outside the dates', $old['reasons'][2]);

        $excluded = $fits('Sánchez rejects a Catalan independence referendum in Spain');
        $this->assertSame('outside', $excluded['verdict']);
        $this->assertContains('EXCLUDED "Catalan independence referendum"', $excluded['reasons']);

        $this->assertSame('unsure', $fits('Spain election turnout hits a record')['verdict']);   // words alone never decide
    }

    private function spainStoryForGrouping(): Story
    {
        $s = $this->story('Conservatives win Spain election', ['Conservatives win Spain election, ending Sanchez era', 'Spain election: conservatives win most seats']);
        $this->spainScope($s);

        return $s;
    }

    public function test_advise_mode_records_a_would_attach_and_changes_nothing(): void
    {
        $s = $this->spainStoryForGrouping();
        $h = $this->headline('Feijóo promises budget in Madrid as Spain\'s new leader');

        app(Stories::class)->build();

        $this->assertNull(StoryItem::where('item_type', 'headline')->where('item_id', $h->id)->first());
        $a = Advice::where('piece', 'scopes')->where('action', 'attach')->first();
        $this->assertSame($h->id, $a->subject_id);
        $this->assertSame($s->id, $a->detail['story_id']);
        $this->assertSame('advised', $a->status);
    }

    public function test_act_mode_attaches_a_headline_inside_the_scope_and_pruning_keeps_it(): void
    {
        config(['engine.stories.scope.mode' => 'act']);
        $s = $this->spainStoryForGrouping();
        $h = $this->headline('Feijóo promises budget in Madrid as Spain\'s new leader');
        $other = $this->headline('Portugal votes in a snap election');

        app(Stories::class)->prune();   // build, then the ten-minute repair, as BuildStories runs it

        $item = StoryItem::where('item_type', 'headline')->where('item_id', $h->id)->first();
        $this->assertSame($s->id, $item?->story_id);
        $this->assertSame('scope', $item->linked_by);
        $this->assertNull(StoryItem::where('item_type', 'headline')->where('item_id', $other->id)->first());
        $this->assertSame('done', Advice::where('piece', 'scopes')->where('action', 'attach')->value('status'));
    }

    private function storyWithStrays(): array
    {
        $s = $this->story('Conservatives win Spain election');
        $this->headline('Sánchez concedes defeat in Spain election', $s);
        $this->headline('Feijóo celebrates victory in Madrid', $s);
        $this->headline('Spain election: turnout record', $s);
        $stray = $this->headline('Portugal election: socialists win snap vote', $s);
        $pinned = $this->headline('Brazil election: Lula claims a narrow win', $s, [], true);
        $this->spainScope($s);

        return [$s, $stray, $pinned];
    }

    public function test_advise_mode_records_would_release_and_changes_nothing(): void
    {
        [$s, $stray, $pinned] = $this->storyWithStrays();

        $r = app(Scopes::class)->run();

        $this->assertSame(1, $r['strays']);
        $this->assertSame(0, $r['released']);
        $this->assertSame(5, StoryItem::where('story_id', $s->id)->count());
        $this->assertSame([$stray->id], Advice::where('action', 'release')->pluck('subject_id')->all());   // never the pinned one
    }

    public function test_act_mode_releases_strays_but_never_a_pinned_item(): void
    {
        config(['engine.stories.scope.mode' => 'act']);
        [$s, $stray, $pinned] = $this->storyWithStrays();

        $r = app(Scopes::class)->run();

        $this->assertSame(1, $r['released']);
        $this->assertNull(StoryItem::where('item_type', 'headline')->where('item_id', $stray->id)->first());
        $this->assertSame($s->id, StoryItem::where('item_type', 'headline')->where('item_id', $pinned->id)->value('story_id'));
        $this->assertNull($s->fresh()->written_at);
        $this->assertSame('done', Advice::where('action', 'release')->value('status'));
    }

    public function test_the_pair_question_is_asked_against_the_scopes_in_act_mode(): void
    {
        $won = $this->story('Conservatives win Spain general election', ['Conservatives win Spain general election by wide margin']);
        $quit = $this->story('Socialist leader quits after defeat', ['Socialist leader quits party post after crushing defeat']);
        $this->spainScope($won);
        $this->spainScope($quit, ['event' => 'Pedro Sánchez resigns as Socialist leader.']);
        $this->answers = [['relation' => 'same']];
        $links = app(StoryLinks::class);

        $this->assertCount(0, $links->candidates());                               // advise: worded too differently, only advised
        $this->assertSame('propose_pair', Advice::where('piece', 'scopes')->value('action'));

        config(['engine.stories.scope.mode' => 'act']);
        $this->assertCount(1, $links->candidates());                               // the same people, place and days
        $this->assertSame(1, $links->check(app(Analyst::class)));
        $this->assertStringContainsString('SCOPE:', $this->asked[0]['user']);
        $this->assertStringContainsString('OUTSIDE: Catalan independence referendum', $this->asked[0]['user']);
        $this->assertStringContainsString('does B fall inside A\'s scope', $this->asked[0]['system']);
        $this->assertSame('same', StoryLink::between($won->id, $quit->id)->relation);
    }

    // --- C. the graph -----------------------------------------------------------------------------------------------------

    private function entities(Story $s, array $names): void
    {
        foreach ($names as $kind => $list) {
            foreach ($list as $name) {
                StoryEntity::create(['story_id' => $s->id, 'kind' => $kind, 'name' => $name, 'norm' => Scopes::norm($name)]);
            }
        }
    }

    public function test_clusters_join_on_two_shared_entities_but_never_on_a_common_one(): void
    {
        $a = $this->story('Feijoo forms a government');
        $b = $this->story('Junts weighs support for Feijoo budget');
        $this->entities($a, ['person' => ['Alberto Feijoo'], 'place' => ['Madrid', 'United States']]);
        $this->entities($b, ['person' => ['Alberto Feijoo'], 'place' => ['Madrid']]);
        $c = $this->story('Fed holds interest rates', [], ['countries' => ['United States of America']]);
        $d = $this->story('Hurricane hits Florida coast', [], ['countries' => ['United States of America']]);
        $this->entities($c, ['org' => ['Federal Reserve'], 'place' => ['United States']]);
        $this->entities($d, ['place' => ['Florida', 'United States']]);
        foreach (range(1, 3) as $i) {   // "United States" is in 6 of 8 stories: common
            $this->entities($this->story("Other US story {$i}"), ['place' => ['United States', "Somewhere {$i}"]]);
        }
        $this->story('A story with no entities');

        $clusters = app(StoryGraph::class)->clusters(true);

        $this->assertCount(1, $clusters);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_column($clusters[0]['stories'], 'id'));
        $this->assertStringContainsString('Alberto Feijoo', $clusters[0]['label']);
        $this->assertNull(app(StoryGraph::class)->clusterOf($c->id));
    }

    private function bearsPair(): array
    {
        $a = $this->story('Spain\'s new government unveils budget');
        $b = $this->story('Junts party splits over Catalan demands', [], ['countries' => ['Spain']]);
        foreach ([$a, $b] as $s) {
            StoryScope::create(['story_id' => $s->id, 'event' => $s->title, 'who' => ['Junts'], 'where' => ['Catalonia'], 'by' => 'code', 'built_at' => now(), 'asked_at' => now()]);
        }
        $this->entities($a, ['org' => ['Junts']]);
        $this->entities($b, ['org' => ['Junts']]);
        StoryFact::record($a->id, 'The government\'s budget needs the 7 votes of Junts to pass parliament.');
        StoryFact::record($a->id, 'The budget raises defence spending to 2 percent of GDP.');
        StoryFact::record($b->id, 'Three of the 7 Junts deputies left the party on Sunday.');

        return [$a, $b];
    }

    public function test_an_unreported_connection_with_valid_citations_becomes_a_bears_on_link(): void
    {
        [$a, $b] = $this->bearsPair();
        $this->answers = [['bears' => true, 'how' => 'The budget needs the 7 votes of Junts, and three of those deputies have left the party.', 'fact_a' => 2, 'fact_b' => 1]];
        $graph = app(StoryGraph::class);

        $this->assertSame(1, $graph->bears(app(Analyst::class)));

        $this->assertSame('stories.bears', $this->asked[0]['task']);
        $this->assertStringContainsString('A1. ', $this->asked[0]['user']);         // facts numbered
        $this->assertStringContainsString('SHARED: Junts', $this->asked[0]['user']);
        $link = StoryLink::between($a->id, $b->id);
        $this->assertSame('bears_on', $link->relation);
        $this->assertStringContainsString('7 votes of Junts', $link->note);
        $this->assertStringContainsString('7 votes', $link->evidence['fact_a']['text']);
        $this->assertSame('advised', Advice::where('action', 'bears_on')->value('status'));
        $this->assertSame([], $graph->linksFor($a));                                // advise mode: recorded, not shown

        config(['engine.stories.scope.mode' => 'act']);
        $this->assertFalse($graph->linksFor($a)[0]['reported']);                   // our reading, not reported
        $this->assertSame(0, $graph->bears(app(Analyst::class)));                  // never the same pair twice
        $this->assertCount(1, $this->asked);
    }

    public function test_a_connection_without_a_valid_citation_is_recorded_as_not_connected(): void
    {
        [$a, $b] = $this->bearsPair();
        $graph = app(StoryGraph::class);
        $facts = [StoryFact::where('story_id', $a->id)->get()->all(), StoryFact::where('story_id', $b->id)->get()->all()];

        $this->assertFalse($graph->verify(['bears' => true, 'how' => 'They are linked.', 'fact_a' => 9, 'fact_b' => 1], ...$facts)[0]);
        $this->assertSame('a number not in the cited facts: 40', $graph->verify(['bears' => true, 'how' => 'Junts holds 40 seats.', 'fact_a' => 1, 'fact_b' => 1], ...$facts)[1]);
        $this->assertStringStartsWith('a name not in the cited facts', $graph->verify(['bears' => true, 'how' => 'Junts voted with Puigdemont.', 'fact_a' => 1, 'fact_b' => 1], ...$facts)[1]);

        $this->answers = [['bears' => true, 'how' => 'Junts holds 40 seats.', 'fact_a' => 1, 'fact_b' => 1]];
        $this->assertSame(0, $graph->bears(app(Analyst::class)));
        $link = StoryLink::between($a->id, $b->id);
        $this->assertSame('no_bearing', $link->relation);
        $this->assertNull($link->note);
    }

    // --- D. the story page ---------------------------------------------------------------------------------------------

    public function test_the_story_page_shows_the_scope_entities_links_and_cluster(): void
    {
        config(['engine.stories.scope.mode' => 'act']);
        [$a, $b] = $this->bearsPair();
        StoryLink::record($a->id, $b->id, 'bears_on', 0, 'qwen9b', 'The budget needs the 7 votes of Junts.');

        $p = Stories::present($a->fresh(), true);

        $this->assertSame('Spain\'s new government unveils budget', $p['scope']['event']);
        $this->assertSame(['Junts'], $p['scope']['who']);
        $this->assertSame('code', $p['scope']['by']);
        $this->assertSame([['kind' => 'org', 'name' => 'Junts']], $p['entities']);
        $this->assertSame([['id' => $b->id, 'title' => $b->title, 'status' => 'steady', 'relation' => 'bears_on', 'note' => 'The budget needs the 7 votes of Junts.', 'reported' => false]], $p['links']);
        $this->assertSame('Junts', $p['cluster']['label']);
        $this->assertSame([$b->id], array_column($p['cluster']['stories'], 'id'));
        $this->assertArrayNotHasKey('scope', Stories::present($a->fresh()));       // listings stay light
    }

    public function test_the_command_shows_one_storys_scope_and_scores(): void
    {
        [$s] = $this->storyWithStrays();
        $this->artisan('stories:scopes', ['--story' => $s->id])->expectsOutputToContain('outside')->assertSuccessful();
        $this->artisan('stories:scopes', ['--dry' => true])->assertSuccessful();
        $this->assertSame(0, Advice::count());                                       // dry writes nothing
        $this->artisan('stories:quality')->expectsOutputToContain('Scopes and the graph')->assertSuccessful();
    }
}
