<?php

namespace Tests\Feature;

use App\Models\Advice;
use App\Models\Event;
use App\Models\FactCard;
use App\Models\Headline;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Story;
use App\Models\StoryCheck;
use App\Models\StoryEvent;
use App\Models\StoryFact;
use App\Models\StoryItem;
use App\Models\StoryLink;
use App\Models\StoryScope;
use App\Services\DataFacts;
use App\Services\Scopes;
use App\Services\ScriptCheck;
use App\Services\Stories;
use App\Services\StoryLinks;
use App\Support\Modes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The review page (/review): modes, advice accepted or rejected, merges undone, scopes edited by hand. */
class ReviewPageTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['engine.analyst.url' => 'http://analyst.test', 'engine.analyst.token' => 'x',
            'engine.stories.scope.mode' => 'advise', 'engine.data_facts.mode' => 'advise', 'engine.broadcast.check' => 'advise']);
        Http::fake(['*' => Http::response([])]);   // the analyst (claims on a story page): nothing
        Location::create(['name' => 'Millbrook', 'latitude' => 21.10678, 'longitude' => -89.45286, 'timezone' => 'America/Regina', 'is_home' => true, 'is_active' => true]);
    }

    // --- fixtures (as in ScopesTest and DataFactsTest) -------------------------------------------------------------------

    private function story(string $title, array $headlines = [], array $more = []): Story
    {
        $s = Story::create($more + ['title' => $title, 'first_seen_at' => now()->subHours(6), 'last_seen_at' => now()->subHour(), 'confirmed_at' => now(),
            'importance' => 8, 'status' => 'steady', 'sources' => count($headlines), 'countries' => ['Spain'], 'written_at' => now()->subMinutes(5), 'known' => ['Something happened.']]);
        foreach ($headlines as $t) {
            $this->headline($t, $s);
        }

        return $s;
    }

    private function headline(string $title, ?Story $s = null, bool $pinned = false, array $more = []): Headline
    {
        $h = Headline::create($more + ['source_key' => 'rss_bbc', 'external_id' => 'h'.(++$this->n), 'title' => $title, 'published_at' => now()->subHours(2)]);
        if ($s) {
            StoryItem::create(['story_id' => $s->id, 'item_type' => 'headline', 'item_id' => $h->id, 'pinned' => $pinned]);
        }

        return $h;
    }

    private function spainScope(Story $s): StoryScope
    {
        return StoryScope::create(['story_id' => $s->id, 'event' => 'Spain\'s conservatives win the general election and Pedro Sánchez concedes.',
            'who' => ['Pedro Sánchez', 'Alberto Núñez Feijóo'], 'where' => ['Spain', 'Madrid'], 'from_date' => now()->subDay()->toDateString(),
            'terms' => ['election', 'socialist', 'conservative'], 'includes' => ['coalition talks'], 'excludes' => ['Catalan independence referendum'],
            'by' => 'qwen9b', 'built_at' => now(), 'asked_at' => now()->subHour()]);
    }

    /** A story with one stray (outside its scope) and one pinned headline: Scopes::run advises releasing the stray. */
    private function storyWithStray(): array
    {
        $s = $this->story('Conservatives win Spain election');
        $this->headline('Sánchez concedes defeat in Spain election', $s);
        $this->headline('Feijóo celebrates victory in Madrid', $s);
        $this->headline('Spain election: turnout record', $s);
        $stray = $this->headline('Portugal election: socialists win snap vote', $s);
        $this->headline('Brazil election: Lula claims a narrow win', $s, true);
        $this->spainScope($s);

        return [$s, $stray];
    }

    /** A Spain story with a scope, and a headline inside the scope worded unlike its headlines: build() advises attaching it. */
    private function attachable(): array
    {
        $s = $this->story('Conservatives win Spain election', ['Conservatives win Spain election, ending Sanchez era', 'Spain election: conservatives win most seats']);
        $this->spainScope($s);
        $h = $this->headline('Feijóo promises budget in Madrid as Spain\'s new leader');

        return [$s, $h];
    }

    private function quake(float $mag, float $lat, float $lon, string $place, array $data = [], ?\DateTimeInterface $at = null): Event
    {
        return Event::create(['source_key' => 'usgs_quakes', 'external_id' => 'q'.(++$this->n), 'kind' => 'earthquake', 'title' => "M {$mag} - {$place}",
            'severity' => $mag >= 6 ? 2 : 1, 'magnitude' => $mag, 'latitude' => $lat, 'longitude' => $lon, 'occurred_at' => $at ?? now()->subHour(),
            'url' => 'https://earthquake.usgs.gov/q'.$this->n, 'data' => $data + ['place' => $place, 'depth_km' => 10.0, 'tsunami' => false, 'felt' => null]]);
    }

    /** The Los Angeles 5.0 and its story (advice: attach) and the Kamchatka 6.7 no story is about (advice: start). */
    private function quakes(): array
    {
        $la = $this->quake(5.0, 34.05, -118.25, '2 km NW of Los Angeles, CA', ['felt' => 600, 'depth_km' => 12.4]);
        $s = Story::create(['title' => 'Earthquake shakes Los Angeles', 'first_seen_at' => now()->subMinutes(30), 'last_seen_at' => now()->subMinutes(10), 'confirmed_at' => now(),
            'importance' => 6, 'status' => 'developing', 'sources' => 1, 'written_at' => now()->subMinutes(5), 'model' => 'qwen9b', 'known' => ['Shaking was reported.']]);
        $h = Headline::create(['source_key' => 'rss_bbc', 'external_id' => 'la', 'title' => 'Earthquake jolts Los Angeles', 'published_at' => now()->subMinutes(20)]);
        StoryItem::create(['story_id' => $s->id, 'item_type' => 'headline', 'item_id' => $h->id]);
        $k = $this->quake(6.7, 53.0, 160.5, '120 km E of Petropavlovsk-Kamchatsky, Russia', ['tsunami' => true], now()->subMinutes(40));

        return [$la, $s, $k];
    }

    // --- the page ------------------------------------------------------------------------------------------------------

    public function test_the_page_renders_empty(): void
    {
        $this->get('/review')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Review')
            ->has('modes', 3)->where('modes.0.mode', 'advise')->where('modes.0.from', 'env')
            ->has('advice', 2)->where('advice.0.groups', [])->where('merges', [])->where('checks', [])->where('broadcast', [])
            ->where('numbers.stories.written', 0));
    }

    public function test_the_page_shows_advice_of_every_piece_and_the_reviews(): void
    {
        [$la, $quakeStory] = $this->quakes();
        app(DataFacts::class)->run();
        $this->storyWithStray();
        app(Scopes::class)->run();
        Advice::note('broadcast_check', 'number', 'story', $quakeStory->id, ['broadcast' => 7, 'edition' => 'evening', 'line' => 'Some 40 people felt it.', 'number' => '40']);
        Advice::note('broadcast_check', 'checked', 'broadcast', 7, ['edition' => 'evening', 'mode' => 'advise', 'lines' => 3, 'problems' => 1, 'repaired' => 0]);
        StoryCheck::create(['story_id' => $quakeStory->id, 'outcome' => 'kept_old', 'first' => ['hard' => ['The number 12 is not in the sources.'], 'soft' => []],
            'second' => ['hard' => ['The number 12 is not in the sources.'], 'soft' => []], 'rejected' => ['title' => 'Quake kills 12', 'known' => ['It killed 12.']], 'model' => 'qwen9b']);

        $this->get('/review')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Review')
            ->where('advice.0.piece', 'data_facts')->has('advice.0.groups', 2)
            ->where('advice.0.groups', fn ($g) => collect($g)->pluck('action')->sort()->values()->all() === ['attach', 'start'])
            ->where('advice.0.groups', fn ($g) => collect($g)->firstWhere('action', 'attach')['rows'][0]['parts'][1]['t'] === $la->title)
            ->where('advice.1.piece', 'scopes')->where('advice.1.groups.0.action', 'release')
            ->where('advice.1.groups.0.rows.0.parts.1.t', '“Portugal election: socialists win snap vote”')
            ->where('broadcast.0.broadcast', 7)->where('broadcast.0.findings.0.number', '40')
            ->where('checks.0.outcome', 'kept_old')->where('checks.0.rejected.title', 'Quake kills 12')->where('checks.0.now.title', 'Earthquake shakes Los Angeles')
            ->where('numbers.data.pending', 2));
    }

    // --- accept and reject -----------------------------------------------------------------------------------------------

    public function test_accepting_a_scope_attach_attaches_the_headline_as_act_mode_would(): void
    {
        [$s, $h] = $this->attachable();
        app(Stories::class)->build();
        $a = Advice::where('piece', 'scopes')->where('action', 'attach')->sole();

        $this->post("/review/advice/{$a->id}/accept")->assertRedirect();

        $item = StoryItem::where('item_type', 'headline')->where('item_id', $h->id)->first();
        $this->assertSame($s->id, $item?->story_id);
        $this->assertSame('scope', $item->linked_by);
        $a->refresh();
        $this->assertSame('done', $a->status);
        $this->assertStringStartsWith('review page', $a->reviewed_by);
        $this->post("/review/advice/{$a->id}/accept")->assertRedirect();                 // twice changes nothing
        $this->assertSame(1, StoryItem::where('item_type', 'headline')->where('item_id', $h->id)->count());
    }

    public function test_accepting_a_release_releases_the_stray_and_the_story_is_written_again(): void
    {
        [$s, $stray] = $this->storyWithStray();
        app(Scopes::class)->run();
        $a = Advice::where('action', 'release')->sole();

        $this->post("/review/advice/{$a->id}/accept")->assertRedirect();

        $this->assertNull(StoryItem::where('item_type', 'headline')->where('item_id', $stray->id)->first());
        $this->assertNull($s->fresh()->written_at);
        $this->assertSame('done', $a->fresh()->status);
        $this->assertContains($s->id, cache('story_excluded')[$stray->id]);           // never rejoins it, as with act mode
    }

    public function test_a_rejected_advice_is_not_recorded_again_nor_done_in_act_mode(): void
    {
        [$s, $stray] = $this->storyWithStray();
        app(Scopes::class)->run();
        $a = Advice::where('action', 'release')->sole();

        $this->post("/review/advice/{$a->id}/reject")->assertRedirect();
        $this->assertSame('rejected', $a->fresh()->status);

        app(Scopes::class)->run();                                                       // advise mode: not advised again
        $this->assertSame(1, Advice::where('action', 'release')->count());
        Advice::note('scopes', 'release', 'headline', $stray->id, ['story_id' => $s->id, 'headline' => 'changed wording', 'score' => 0.1]);
        $this->assertSame(1, Advice::where('action', 'release')->count());

        config(['engine.stories.scope.mode' => 'act']);                             // act mode leaves it alone too
        $r = app(Scopes::class)->run();
        $this->assertSame(0, $r['released']);
        $this->assertSame($s->id, StoryItem::where('item_type', 'headline')->where('item_id', $stray->id)->value('story_id'));
        $this->assertSame(['rejected'], Advice::where('action', 'release')->pluck('status')->all());
    }

    public function test_accepting_a_data_attach_and_a_start_does_what_act_mode_does(): void
    {
        [$la, $s, $k] = $this->quakes();
        app(DataFacts::class)->run();
        $attach = Advice::where('action', 'attach')->sole();
        $start = Advice::where('action', 'start')->sole();
        $this->assertSame(0, StoryEvent::count());

        $this->post("/review/advice/{$attach->id}/accept")->assertRedirect();
        $this->assertSame($s->id, StoryEvent::where('event_id', $la->id)->value('story_id'));
        $this->assertTrue(StoryFact::where('story_id', $s->id)->where('tier', 'data')->where('text', 'like', '%magnitude 5.0%')->exists());
        $this->assertNull($s->fresh()->written_at);                                       // told again with the measurement
        $this->assertSame('done', $attach->fresh()->status);

        $this->post("/review/advice/{$start->id}/accept")->assertRedirect();
        $data = Story::where('model', 'data')->sole();
        $this->assertSame('Magnitude 6.7 earthquake near Petropavlovsk-Kamchatsky, Russia', $data->title);
        $this->assertSame($data->id, StoryEvent::where('event_id', $k->id)->value('story_id'));

        app(DataFacts::class)->run();                                                    // the next advise run: neither is advised again
        $this->assertSame(0, Advice::whereIn('action', ['attach', 'start'])->where('status', 'advised')->count());
        $this->assertSame(['update'], Advice::where('status', 'advised')->pluck('action')->all());   // (the data story it started, as act mode would)
        $this->assertSame(2, Story::count());
    }

    public function test_rejecting_a_data_start_and_bulk_rejecting(): void
    {
        $this->quakes();
        app(DataFacts::class)->run();

        $this->post('/review/advice/bulk', ['piece' => 'data_facts', 'action' => 'start', 'do' => 'reject'])->assertRedirect();
        $this->assertSame('rejected', Advice::where('action', 'start')->value('status'));
        config(['engine.data_facts.mode' => 'act']);
        app(DataFacts::class)->run();
        $this->assertSame(0, Story::where('model', 'data')->count());                   // rejected: not started in act mode either
        $this->assertSame(1, StoryEvent::count());                                        // the attach (not rejected) was done

        $this->post('/review/advice/bulk', ['piece' => 'data_facts', 'action' => 'attach', 'do' => 'accept'])->assertRedirect();   // nothing advised left: no-op
        $this->post('/review/advice/bulk', ['piece' => 'nonsense', 'action' => 'x', 'do' => 'accept'])->assertSessionHasErrors('piece');
    }

    public function test_an_accepted_pair_goes_to_the_merge_check(): void
    {
        $a = $this->story('Spain votes', [], ['countries' => ['Spain']]);
        $b = $this->story('Sanchez steps down', [], ['countries' => ['Spain']]);
        $advice = Advice::note('scopes', 'propose_pair', 'story', $a->id, ['with' => $b->id, 'a' => $a->title, 'b' => $b->title, 'shared' => ['who' => ['pedro sanchez'], 'where' => ['spain']]]);
        $this->assertCount(0, app(StoryLinks::class)->candidates(5));                   // worded too differently to be proposed by words

        $this->post("/review/advice/{$advice->id}/accept")->assertRedirect();

        $pairs = app(StoryLinks::class)->candidates(5);
        $this->assertCount(1, $pairs);
        $this->assertSame([$a->id, $b->id], [$pairs[0]['a']->id, $pairs[0]['b']->id]);
        StoryLink::record($a->id, $b->id, 'related');                                    // once judged, never asked again
        $this->assertCount(0, app(StoryLinks::class)->candidates(5));
    }

    public function test_a_scope_suspect_can_only_be_dismissed_and_broadcast_findings_are_read_only(): void
    {
        $s = $this->story('A story');
        $sus = Advice::note('scopes', 'scope_suspect', 'story', $s->id, ['story' => $s->title, 'event' => 'x', 'headlines' => 5]);
        $bc = Advice::note('broadcast_check', 'number', 'story', $s->id, ['broadcast' => 1, 'edition' => 'morning', 'line' => 'x', 'number' => '4']);

        $this->post("/review/advice/{$sus->id}/accept");
        $this->assertSame('advised', $sus->fresh()->status);
        $this->post("/review/advice/{$sus->id}/reject");
        $this->assertSame('rejected', $sus->fresh()->status);
        $this->post("/review/advice/{$bc->id}/reject");
        $this->assertSame('advised', $bc->fresh()->status);
    }

    // --- modes -----------------------------------------------------------------------------------------------------------

    public function test_a_mode_switch_on_the_page_changes_what_the_service_does_and_is_recorded(): void
    {
        [$la, $s] = $this->quakes();
        $this->assertSame('advise', Modes::get('data_facts'));

        $this->post('/review/mode', ['piece' => 'data_facts', 'mode' => 'act'])->assertRedirect();
        $this->assertSame('act', Modes::get('data_facts'));
        $this->assertSame('advise', config('engine.data_facts.mode'));             // the env default is untouched
        app(DataFacts::class)->run();
        $this->assertSame($s->id, StoryEvent::where('event_id', $la->id)->value('story_id'));

        $this->post('/review/mode', ['piece' => 'scopes', 'mode' => 'act']);
        $this->assertTrue(Scopes::acting());
        $this->post('/review/mode', ['piece' => 'broadcast_check', 'mode' => 'off']);
        $this->assertSame(0, app(ScriptCheck::class)->run([['lines' => [['story_id' => $s->id, 'text' => 'It killed 99 people.']]]], 1, 'morning')['lines']);
        $this->post('/review/mode', ['piece' => 'scopes', 'mode' => 'off'])->assertSessionHasErrors();   // scopes have no off
        $this->assertTrue(Scopes::acting());

        $log = Setting::get('mode_switches');
        $this->assertSame(['data_facts', 'scopes', 'broadcast_check'], array_column($log, 'piece'));
        $this->assertSame(['advise', 'act'], [$log[0]['from'], $log[0]['to']]);
        $this->get('/review')->assertInertia(fn (Assert $p) => $p->where('modes.0.mode', 'act')->where('modes.0.from', 'page')->where('modes.0.default', 'advise')
            ->has('switches', 3));
    }

    // --- merges ----------------------------------------------------------------------------------------------------------

    public function test_merge_and_unmerge_round_trip(): void
    {
        $won = $this->story('Conservatives win the election', [], ['followed_since' => now()->subDay(), 'first_seen_at' => now()->subHours(3),
            'aired' => [['broadcast' => 1, 'edition' => 'morning', 'at' => now()->subHours(8)->toIso8601String(), 'speaker' => 'tom', 'text' => 'They won.']]]);
        $quit = $this->story('The prime minister resigns as party leader', [], ['first_seen_at' => now()->subHours(9),
            'aired' => [['broadcast' => 2, 'edition' => 'evening', 'at' => now()->subHours(4)->toIso8601String(), 'speaker' => 'ann', 'text' => 'He quit.']]]);
        $own = $this->headline('Conservatives win the election in Spain', $won);
        $h1 = $this->headline('Prime minister resigns', $quit);
        $h2 = $this->headline('Sanchez quits as party leader', $quit, true);
        $card = FactCard::create(['story_id' => $quit->id, 'source_type' => 'article', 'source_id' => $h1->id, 'summary' => 'He resigned.']);
        $kept = StoryFact::record($quit->id, 'The prime minister resigned on Monday evening.', ['tier' => 'article']);
        StoryFact::record($won->id, 'Turnout was a record 71 per cent.', ['tier' => 'article']);
        $dup = StoryFact::record($quit->id, 'Turnout was a record 71 per cent.', ['tier' => 'summary', 'source_name' => 'BBC']);
        $ev = $this->quake(4.1, 40.4, -3.7, 'Madrid, Spain');
        $link = StoryEvent::create(['story_id' => $quit->id, 'event_id' => $ev->id, 'score' => 3, 'significance' => 3, 'how' => 'match']);
        $wonBefore = $won->fresh();

        Stories::merge($quit, $won);
        $this->assertSame(3, StoryItem::where('story_id', $won->id)->count());
        $this->assertSame(1, StoryFact::where('story_id', $won->id)->where('fingerprint', $dup->fingerprint)->count());   // the duplicate was dropped
        $this->assertCount(2, $won->fresh()->aired);

        $this->post("/review/merges/{$quit->id}/undo")->assertRedirect();

        $quit->refresh();
        $won->refresh();
        $this->assertNull($quit->merged_into);
        $this->assertNull($quit->merge_record);
        $this->assertEqualsCanonicalizing([$h1->id, $h2->id], StoryItem::where('story_id', $quit->id)->pluck('item_id')->all());
        $this->assertSame([$own->id], StoryItem::where('story_id', $won->id)->pluck('item_id')->all());
        $this->assertTrue((bool) StoryItem::where('item_id', $h2->id)->value('pinned'));   // pinned as before
        $this->assertFalse((bool) StoryItem::where('item_id', $h1->id)->value('pinned'));
        $this->assertFalse((bool) StoryItem::where('item_id', $own->id)->value('pinned'));  // pinned only by the merge
        $this->assertSame($quit->id, $card->fresh()->story_id);
        $this->assertSame($quit->id, $kept->fresh()->story_id);
        $this->assertSame(2, StoryFact::where('story_id', $quit->id)->count());              // the dropped duplicate is back
        $this->assertSame(1, StoryFact::where('story_id', $won->id)->count());
        $this->assertSame($quit->id, $link->fresh()->story_id);
        $this->assertSame($wonBefore->first_seen_at->toIso8601String(), $won->first_seen_at->toIso8601String());
        $this->assertSame(['They won.'], array_column($won->aired, 'text'));
        $this->assertNull($won->written_at);
        $this->assertNull($quit->written_at);
        $this->assertSame('unrelated', StoryLink::between($quit->id, $won->id)->relation);  // never merged again
        $this->assertStringStartsWith('review page', StoryLink::between($quit->id, $won->id)->by);
        $this->post("/review/merges/{$quit->id}/undo")->assertRedirect();                  // idempotent
    }

    public function test_an_older_merge_without_a_record_is_kept_apart_but_not_undone(): void
    {
        $a = $this->story('A');
        $b = $this->story('B', ['B happened']);
        Stories::merge($b, $a);
        $b->update(['merge_record' => null]);                                              // as a merge made before the record existed

        $this->assertNull(Stories::unmerge($b->fresh()));
        $this->get('/review')->assertInertia(fn (Assert $p) => $p->where('merges.0.id', $b->id)->where('merges.0.undo', null));
        $this->post("/review/merges/{$b->id}/apart")->assertRedirect();
        $this->assertSame($a->id, $b->fresh()->merged_into);
        $this->assertSame('unrelated', StoryLink::between($a->id, $b->id)->relation);
    }

    public function test_an_unmerge_follows_a_later_merge_of_the_surviving_story(): void
    {
        $a = $this->story('A', ['a one']);
        $b = $this->story('B', ['b one', 'b two']);
        $c = $this->story('C', ['c one']);
        Stories::merge($b, $a);
        Stories::merge($a->fresh(), $c);                                                   // A (holding B's) folded into C
        $this->assertSame(4, StoryItem::where('story_id', $c->id)->count());

        Stories::unmerge($b->fresh());
        $this->assertSame(2, StoryItem::where('story_id', $b->id)->count());
        $this->assertSame(2, StoryItem::where('story_id', $c->id)->count());
    }

    // --- scopes by hand --------------------------------------------------------------------------------------------------

    public function test_a_scope_edited_on_the_story_page_locks_the_field(): void
    {
        $s = $this->story('Conservatives win Spain election', ['Conservatives win Spain election']);
        $this->spainScope($s);

        $this->post("/stories/{$s->id}/scope", ['who' => 'Pedro Sánchez, Alberto Núñez Feijóo, Santiago Abascal', 'event' => 'Spain\'s conservatives win the general election and Pedro Sánchez concedes.'])
            ->assertRedirect();

        $scope = StoryScope::where('story_id', $s->id)->first();
        $this->assertSame(['Pedro Sánchez', 'Alberto Núñez Feijóo', 'Santiago Abascal'], $scope->who);
        $this->assertSame(['who'], $scope->locked);                                         // only what changed is locked
        app(Scopes::class)->refresh($s);
        $this->assertSame(['Pedro Sánchez', 'Alberto Núñez Feijóo', 'Santiago Abascal'], $scope->fresh()->who);   // code leaves it alone
        $this->get("/stories/{$s->id}")->assertInertia(fn (Assert $p) => $p->where('canEdit', true)->where('story.scope.locked', ['who']));
    }

    // --- protection ------------------------------------------------------------------------------------------------------

    public function test_requests_from_outside_the_allowed_addresses_are_refused(): void
    {
        $s = $this->story('A story');
        $a = Advice::note('scopes', 'scope_suspect', 'story', $s->id, ['story' => 'A story']);
        config(['engine.admin.allow' => ['10.0.0.0/8']]);

        $this->get('/review')->assertForbidden();
        $this->get('/admin')->assertForbidden();                                            // exactly like the admin page
        $this->post("/review/advice/{$a->id}/reject")->assertForbidden();
        $this->post('/review/mode', ['piece' => 'scopes', 'mode' => 'act'])->assertForbidden();
        $this->post("/stories/{$s->id}/scope", ['who' => 'X'])->assertForbidden();
        $this->assertSame('advised', $a->fresh()->status);
        $this->assertSame('advise', Modes::get('scopes'));
        $this->get("/stories/{$s->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('canEdit', false));

        $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])->get('/review')->assertOk();
    }

    public function test_changes_need_a_post_with_the_csrf_token(): void
    {
        $s = $this->story('A story');
        $a = Advice::note('scopes', 'scope_suspect', 'story', $s->id, ['story' => 'A story']);
        $this->get("/review/advice/{$a->id}/reject")->assertStatus(405);

        $this->app['env'] = 'local';                                                       // the token is checked outside unit tests
        $this->post("/review/advice/{$a->id}/reject")->assertStatus(419);
        $this->assertSame('advised', $a->fresh()->status);
    }
}
