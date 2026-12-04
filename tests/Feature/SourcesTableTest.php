<?php

namespace Tests\Feature;

use App\Feeds\Rss;
use App\Models\Source;
use App\Support\Sources;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The sources in force: the pack's list, with the owner's changes from the `sources` table over it (Support\Sources). */
class SourcesTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_with_no_changes_the_sources_are_the_packs_list(): void
    {
        $this->assertSame(config('engine.sources'), Sources::all());
        $this->assertNotEmpty(Sources::all());
    }

    public function test_an_added_feed_joins_the_list_and_can_be_switched_off_and_removed(): void
    {
        $this->artisan('sources', ['action' => 'add', 'key' => 'rss_test_world', 'type' => 'rss', 'url' => 'https://example.org/world.xml',
            '--name' => 'Example World', '--category' => 'news', '--every' => 15])->assertSuccessful();
        $s = Sources::get('rss_test_world');
        $this->assertSame(Rss::class, $s['class']);
        $this->assertSame(['Example World', 'news', 15, 'https://example.org/world.xml'], [$s['name'], $s['category'], $s['poll_minutes'], $s['url']]);
        $this->assertSame('reporting', Sources::role('rss_test_world'));

        $this->artisan('sources', ['action' => 'off', 'key' => 'rss_test_world'])->assertSuccessful();
        $this->assertFalse(Source::where('key', 'rss_test_world')->value('enabled'));
        $this->assertNotNull(Sources::get('rss_test_world'), 'off is not gone');

        $this->artisan('sources', ['action' => 'remove', 'key' => 'rss_test_world'])->assertSuccessful();
        $this->assertNull(Sources::get('rss_test_world'));
        $this->assertNull(Source::where('key', 'rss_test_world')->first());
    }

    public function test_a_pack_source_can_be_replaced_taken_away_and_brought_back(): void
    {
        $key = array_key_first(array_filter(config('engine.sources'), fn ($s) => $s['class'] === Rss::class));
        $this->artisan('sources', ['action' => 'add', 'key' => $key, 'type' => 'rss', 'url' => 'https://example.org/other.xml'])->assertSuccessful();
        $this->assertSame('https://example.org/other.xml', Sources::get($key)['url']);

        $this->artisan('sources', ['action' => 'remove', 'key' => $key])->assertSuccessful();
        $this->assertNull(Sources::get($key));
        $this->assertSame('removed', Source::where('key', $key)->value('origin'));

        $this->artisan('sources', ['action' => 'reset', 'key' => $key])->assertSuccessful();
        $this->assertSame(config("engine.sources.{$key}"), Sources::get($key));
        $this->assertTrue(Source::where('key', $key)->value('enabled'));
    }

    public function test_bad_input_is_refused_with_a_reason(): void
    {
        $this->artisan('sources', ['action' => 'add', 'key' => 'x y', 'type' => 'rss', 'url' => 'https://example.org/a.xml'])->assertFailed();
        $this->artisan('sources', ['action' => 'add', 'key' => 'ok_key', 'type' => 'ftp', 'url' => 'https://example.org/a.xml'])->assertFailed();
        $this->artisan('sources', ['action' => 'add', 'key' => 'ok_key', 'type' => 'rss', 'url' => 'file:///etc/passwd'])->assertFailed();
        $this->artisan('sources', ['action' => 'off', 'key' => 'no_such_source'])->assertFailed();
        $this->assertNull(Sources::get('ok_key'));
    }
}
