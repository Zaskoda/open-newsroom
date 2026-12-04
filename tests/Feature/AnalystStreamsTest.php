<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Finding;
use App\Support\Analysts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Earth and Space analysts read the streams they are said to watch: new volcanic activity, NOAA R/S alerts. */
class AnalystStreamsTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_volcanic_activity_and_noaa_radio_and_radiation_alerts_become_findings(): void
    {
        Event::create(['source_key' => 'volcanoes', 'external_id' => 'v1', 'kind' => 'volcano', 'title' => 'Etna: new activity', 'severity' => 2,
            'latitude' => 37.75, 'longitude' => 14.99, 'occurred_at' => now()->subDay(), 'data' => ['status' => 'New Activity']]);
        Event::create(['source_key' => 'volcanoes', 'external_id' => 'v2', 'kind' => 'volcano', 'title' => 'Sakurajima: ongoing activity', 'severity' => 1,
            'latitude' => 31.6, 'longitude' => 130.7, 'occurred_at' => now()->subDay(), 'data' => ['status' => 'Ongoing Activity']]);
        Event::create(['source_key' => 'swpc_alerts', 'external_id' => 's1', 'kind' => 'space_alert', 'title' => 'Alert: X-ray Flux exceeded M5', 'severity' => 2,
            'occurred_at' => now()->subHours(2), 'data' => ['message' => "ALERT: X-ray Flux exceeded M5\nNOAA Scale: R2 - Moderate"]]);
        Event::create(['source_key' => 'swpc_alerts', 'external_id' => 's2', 'kind' => 'space_alert', 'title' => 'Warning: Geomagnetic K-index of 4', 'severity' => 1,
            'occurred_at' => now()->subHours(2), 'data' => ['message' => 'WARNING: Geomagnetic K-index of 4 expected (G1)']]);

        Analysts::scan();

        $this->assertSame(['Etna: new activity'], Finding::where('analyst', 'bruno')->where('stream', 'Volcanoes')->pluck('title')->all());   // ongoing is not news
        $r = Finding::where('analyst', 'luna')->where('stream', 'NOAA space alerts')->get();
        $this->assertCount(1, $r);
        $this->assertSame('R2 radio blackout', $r[0]->title);
        $this->assertStringContainsString('moderate', $r[0]->text);
    }

    public function test_the_cyber_page_data_survives_a_missing_summary(): void
    {
        $this->assertIsArray(app(\App\Services\DashboardData::class)->cyber());
    }

    public function test_one_quake_listed_twice_is_one_finding(): void
    {
        foreach ([['us1', 'M 6.8 - 4 km ESE of Nueva Palestina, Mexico', 16.475, -93.598, 0], ['us2', 'M 6.8 - 8 km SW of Julián Grajales, Mexico', 16.41, -93.66, 2]] as [$id, $t, $la, $lo, $s]) {
            Event::create(['source_key' => 'usgs_quakes', 'external_id' => $id, 'kind' => 'earthquake', 'title' => $t, 'severity' => 2, 'magnitude' => 6.8,
                'latitude' => $la, 'longitude' => $lo, 'occurred_at' => now()->subHours(3)->addSeconds($s)]);
        }
        Analysts::scan();
        $this->assertSame(1, Finding::where('analyst', 'bruno')->where('stream', 'Earthquakes')->count());
    }
}
