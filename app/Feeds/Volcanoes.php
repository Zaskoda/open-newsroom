<?php

namespace App\Feeds;

use App\Models\Snapshot;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Volcanoes: the Smithsonian/USGS weekly activity report (new eruptions and unrest, with positions) as events, and
 * the US volcanoes at an elevated alert level (USGS HANS) as a snapshot.
 */
class Volcanoes extends Fetcher
{
    public function fetch(): int
    {
        $new = 0;
        $xml = $this->xml($this->get('https://volcano.si.edu/news/WeeklyVolcanoRSS.xml')->body());
        foreach ($xml->channel->item as $item) {
            $point = trim((string) $item->children('http://www.georss.org/georss')->point);
            if (! preg_match('/^(-?[\d.]+)\s+(-?[\d.]+)$/', $point, $m)) {
                continue;
            }
            $title = trim((string) $item->title);
            $status = preg_match('/- (New Activity|New Unrest|Ongoing Activity)/i', $title, $s) ? $s[1] : 'Activity';
            $name = trim(preg_replace('/\s+- Report for.*$/', '', $title));
            $new += $this->upsertEvent((string) $item->guid ?: sha1($title), [
                'kind' => 'volcano', 'title' => "{$name}: ".strtolower($status), 'severity' => str_starts_with($status, 'New') ? 2 : 1,
                'latitude' => (float) $m[1], 'longitude' => (float) $m[2],
                'occurred_at' => Carbon::parse((string) $item->pubDate), 'url' => (string) $item->guid ?: (string) $item->link,
                'data' => ['status' => $status, 'summary' => mb_strimwidth(trim(strip_tags(html_entity_decode((string) $item->description))), 0, 500, '…')],
            ]);
        }
        try {
            Snapshot::put($this->key, 'us_elevated', collect($this->get('https://volcanoes.usgs.gov/hans-public/api/volcano/getElevatedVolcanoes')->json() ?? [])
                ->map(fn ($v) => ['name' => $v['volcano_name'], 'observatory' => $v['obs_fullname'], 'color' => $v['color_code'], 'alert' => $v['alert_level'],
                    'sent' => $v['sent_unixtime'], 'url' => $v['notice_url']])->all());
        } catch (Throwable) {
        }

        return $new;
    }
}
