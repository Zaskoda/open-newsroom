<?php

namespace App\Feeds;

use App\Models\Snapshot;

/** The Space Devs — Launch Library 2: upcoming orbital launches. Free tier ≈ 15 requests/hour. */
class LaunchLibrary extends Fetcher
{
    public function fetch(): int
    {
        $launches = collect($this->get()->json('results', []))->map(fn ($l) => [
            'id' => $l['id'],
            'name' => $l['name'],
            'net' => $l['net'],                                   // "no earlier than" (UTC)
            'status' => $l['status']['abbrev'] ?? null,
            'status_name' => $l['status']['name'] ?? null,
            'provider' => $l['launch_service_provider']['name'] ?? null,
            'rocket' => $l['rocket']['configuration']['full_name'] ?? null,
            'mission' => $l['mission']['name'] ?? null,
            'mission_description' => $l['mission']['description'] ?? null,
            'orbit' => $l['mission']['orbit']['abbrev'] ?? null,
            'pad' => $l['pad']['name'] ?? null,
            'location' => $l['pad']['location']['name'] ?? null,
            'latitude' => isset($l['pad']['latitude']) ? (float) $l['pad']['latitude'] : null,
            'longitude' => isset($l['pad']['longitude']) ? (float) $l['pad']['longitude'] : null,
            'image' => $l['image']['thumbnail_url'] ?? null,
            'webcast' => $l['vid_urls'][0]['url'] ?? null,
        ])->values()->all();
        $before = collect(Snapshot::get($this->key, 'upcoming')?->data)->pluck('id')->all();
        Snapshot::put($this->key, 'upcoming', $launches);

        return count(array_diff(array_column($launches, 'id'), $before));
    }
}
