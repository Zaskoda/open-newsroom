<?php

namespace App\Feeds;

use Illuminate\Support\Carbon;

/**
 * GDACS — Global Disaster Alert and Coordination System.
 * One feed for earthquakes (EQ), tropical cyclones (TC), floods (FL),
 * volcanoes (VO), droughts (DR) and wildfires (WF), with a green/orange/red alert level.
 */
class Gdacs extends Fetcher
{
    public const TYPES = ['EQ' => 'Earthquake', 'TC' => 'Tropical cyclone', 'FL' => 'Flood',
        'VO' => 'Volcano', 'DR' => 'Drought', 'WF' => 'Wildfire', 'TS' => 'Tsunami'];

    public function fetch(): int
    {
        $xml = $this->xml($this->get()->body());
        $ns = $xml->getDocNamespaces(true);
        $new = 0;
        foreach ($xml->channel->item as $item) {
            $g = $item->children($ns['gdacs']);
            $geo = $item->children($ns['geo'])->Point;
            $type = (string) $g->eventtype;
            $level = strtolower((string) $g->alertlevel);
            $new += $this->upsertEvent((string) $item->guid, [
                'kind' => 'gdacs',
                'title' => trim(preg_replace('/\s+/', ' ', (string) $item->title)),
                'severity' => ['red' => 3, 'orange' => 2][$level] ?? 0,
                'magnitude' => (float) $g->severity->attributes()->value ?: null,
                'latitude' => (float) $geo->lat,
                'longitude' => (float) $geo->long,
                'occurred_at' => Carbon::parse((string) $g->fromdate),
                'url' => (string) $item->link,
                'data' => [
                    'type' => $type,
                    'type_name' => self::TYPES[$type] ?? $type,
                    'alert_level' => $level,
                    'country' => (string) $g->country ?: null,
                    'event_name' => (string) $g->eventname ?: null,
                    'severity_text' => (string) $g->severity,
                    'is_current' => (string) $g->iscurrent === 'true',
                    'to_date' => (string) $g->todate,
                ],
            ]);
        }

        return $new;
    }
}
