<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Headline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A feed's "19:45 +0800" is 11:45 UTC, and is stored as that: not as 19:45, eight hours in the future. */
class StoresUtcTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_headline_dated_in_another_time_zone_is_stored_in_utc(): void
    {
        $east = Headline::create(['source_key' => 'rss_cna', 'external_id' => 'a', 'title' => 'East', 'published_at' => Carbon::parse('Mon, 30 Nov 2026 19:45:15 +0800')]);
        $west = Headline::create(['source_key' => 'rss_npr', 'external_id' => 'b', 'title' => 'West', 'published_at' => Carbon::parse('Mon, 30 Nov 2026 07:20:11 -0500')]);
        $utc = Headline::create(['source_key' => 'rss_bbc', 'external_id' => 'c', 'title' => 'UTC', 'published_at' => Carbon::parse('Mon, 30 Nov 2026 12:00:00 GMT')]);

        $this->assertSame('2026-11-30 11:45:15', DB::table('headlines')->where('id', $east->id)->value('published_at'));
        $this->assertSame('2026-11-30 12:20:11', DB::table('headlines')->where('id', $west->id)->value('published_at'));
        $this->assertSame('2026-11-30 12:00:00', DB::table('headlines')->where('id', $utc->id)->value('published_at'));
        $this->assertTrue($east->fresh()->published_at->equalTo(Carbon::parse('2026-11-30 11:45:15 UTC')));
    }

    public function test_an_event_dated_in_another_time_zone_is_stored_in_utc(): void
    {
        $e = Event::create(['source_key' => 'volcanoes', 'external_id' => 'v1', 'kind' => 'volcano', 'title' => 'Ash', 'occurred_at' => Carbon::parse('Thu, 19 Nov 2026 03:26:11 -0500')]);
        $this->assertSame('2026-11-19 08:26:11', DB::table('events')->where('id', $e->id)->value('occurred_at'));
    }
}
