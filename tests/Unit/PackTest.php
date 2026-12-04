<?php

namespace Tests\Unit;

use App\Support\Home;
use App\Support\Kinds;
use App\Support\MarketTalk;
use App\Support\Pack;
use Cron\CronExpression;
use Tests\TestCase;

/** The newsroom pack over the config (Support\Pack): keyed arrays merge, lists replace; the tests run the testing pack. */
class PackTest extends TestCase
{
    public function test_keyed_arrays_merge_and_lists_replace(): void
    {
        $base = ['name' => 'Open Newsroom', 'desks' => ['world' => ['cap' => 4, 'on' => true]], 'markets' => ['^GSPC', 'BTC-USD']];
        $over = ['name' => 'My Newsroom', 'desks' => ['world' => ['cap' => 3]], 'markets' => ['BTC-USD']];

        $this->assertSame(['name' => 'My Newsroom', 'desks' => ['world' => ['cap' => 3, 'on' => true]], 'markets' => ['BTC-USD']], Pack::merge($base, $over));
    }

    public function test_the_pack_names_the_newsroom_and_its_home_time(): void
    {
        $this->assertSame('testing', config('newsroom.pack'));
        $this->assertSame('Test Newsroom', config('newsroom.name'));
        $this->assertSame('America/Regina', config('newsroom.timezone'));
        $this->assertFileExists(Pack::path('pack.php'));
        $this->assertSame('Test Newsroom News', config('shows.shows.news.series'));   // "{newsroom} News", filled in
    }

    public function test_a_pack_may_keep_the_analyst_and_the_engine_calls_the_model_itself_by_default(): void
    {
        $this->assertSame('analyst', config('newsroom.llm.driver'));
        $engine = require base_path('config/newsroom.php');
        $this->assertSame('direct', $engine['llm']['driver'] ?? null);
        $this->assertSame('openai', $engine['llm']['tasks']['default']['provider']);
    }

    public function test_the_pack_brings_its_sources_and_the_engine_ships_none(): void
    {
        $this->assertSame(array_keys(require Pack::path('sources.php')), array_keys(config('engine.sources')));
        $this->assertStringStartsWith('OpenNewsroom/', config('engine.user_agent'));
    }

    public function test_the_cast_is_config_a_pack_can_overlay_one_person_at_a_time(): void
    {
        $this->assertSame('Avery Eyrie', \App\Support\Cast::defs()['avery']['name']);
        config(['cast.people' => Pack::merge(config('cast.people'), ['avery' => ['name' => 'Ada Anchor', 'voice' => 'kokoro-af_bella']])]);
        $avery = \App\Support\Cast::defs()['avery'];
        $this->assertSame(['Ada Anchor', 'kokoro-af_bella', 'eagle'], [$avery['name'], $avery['voice'], $avery['look']['animal']]);
        $this->assertCount(55, \App\Support\Cast::defs());
        $this->assertSame('Anchor', \App\Support\Cast::roleDefs()['anchor']['role']);
    }

    public function test_the_pack_sets_the_house_rules_bitcoin_first_and_no_team_sports(): void
    {
        $this->assertSame('BTC-USD', MarketTalk::order()[0]);
        $this->assertTrue(Kinds::leftOut('sports'));
        $this->assertFalse(Kinds::leftOut('politics'));
        $this->assertSame('Millbrook', collect(config('newsroom.places'))->firstWhere(6, true)[0]);
    }

    public function test_without_a_pack_the_engine_leaves_nothing_out_and_starts_with_sample_places(): void
    {
        $engine = require config_path('newsroom.php');
        $this->assertSame([], $engine['leave_out']);
        $this->assertSame(['London', 'New York', 'Tokyo', 'Sydney', 'Cape Town', 'Mérida'], array_column($engine['places'], 0));
    }

    public function test_every_scheduled_job_has_a_time_zone_php_knows(): void
    {
        foreach (config('engine.schedule') as $key => $s) {
            $zone = Home::zone($s['timezone'] ?? null);
            $this->assertContains($zone, \DateTimeZone::listIdentifiers(), "{$key}: {$zone}");
            (new CronExpression($s['cron']))->getNextRunDate('now', 0, false, $zone);   // what the admin page does
        }
    }
}
