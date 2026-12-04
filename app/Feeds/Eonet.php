<?php

namespace App\Feeds;

use Illuminate\Support\Carbon;

/**
 * NASA EONET: natural events open right now, worldwide: wildfires, severe storms, volcanoes, floods, dust and haze,
 * sea and lake ice, landslides. Each event keeps its latest position. Wildfires go to the fires layer.
 */
class Eonet extends Fetcher
{
    public function fetch(): int
    {
        $new = 0;
        foreach ($this->get(null, ['status' => 'open', 'days' => 20])->json('events', []) as $e) {
            $g = collect($e['geometry'] ?? [])->last();
            if (! $g || ($g['type'] ?? '') !== 'Point') {
                continue;
            }
            $cat = $e['categories'][0]['id'] ?? 'other';
            $mag = $g['magnitudeValue'] ?? null;
            $new += $this->upsertEvent($e['id'], [
                'kind' => $cat === 'wildfires' ? 'fire' : 'eonet', 'title' => $e['title'], 'magnitude' => $mag,
                'severity' => $cat === 'severeStorms' ? 2 : ($cat === 'volcanoes' ? 2 : 1),
                'latitude' => $g['coordinates'][1], 'longitude' => $g['coordinates'][0], 'occurred_at' => Carbon::parse($g['date']),
                'url' => $e['sources'][0]['url'] ?? $e['link'],
                'data' => ['category' => $e['categories'][0]['title'] ?? $cat, 'category_id' => $cat, 'summary' => $e['description'] ?: ($e['categories'][0]['title'] ?? null),
                    'magnitude_unit' => $g['magnitudeUnit'] ?? null, 'sources' => array_column($e['sources'] ?? [], 'id')],
            ]);
        }

        return $new;
    }
}
