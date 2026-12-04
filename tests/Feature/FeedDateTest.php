<?php

namespace Tests\Feature;

use App\Support\FeedDate;
use Tests\TestCase;

/** A bare feed date is read in the source's own zone; a date that names its zone is exact whatever the source says. */
class FeedDateTest extends TestCase
{
    public function test_dates_with_a_zone_are_exact_and_bare_ones_use_the_sources_zone(): void
    {
        $this->assertSame('2026-11-30 11:45:15', FeedDate::parse('Mon, 30 Nov 2026 19:45:15 +0800', 'America/Regina')->utc()->toDateTimeString());
        $this->assertSame('2026-11-30 12:00:00', FeedDate::parse('Mon, 30 Nov 2026 12:00:00 GMT', 'America/Regina')->utc()->toDateTimeString());
        $this->assertSame('2026-11-30 13:00:00', FeedDate::parse('2026-11-30T13:00:00Z', 'America/Regina')->utc()->toDateTimeString());
        $this->assertSame('2026-11-30 15:30:00', FeedDate::parse('2026-11-30 09:30:00', 'America/Regina')->utc()->toDateTimeString());   // Riverton is UTC-6
        $this->assertSame('2026-11-30 09:30:00', FeedDate::parse('2026-11-30 09:30:00')->utc()->toDateTimeString());                      // no zone known: UTC
        $this->assertSame('2026-11-30 06:00:00', FeedDate::parse('2026-11-30', 'America/Regina')->utc()->toDateTimeString());
        $this->assertNull(FeedDate::parse(''));
        $this->assertSame('America/Regina', FeedDate::zoneOf(config('engine.sources.rss_riverton_herald')));
    }
}
