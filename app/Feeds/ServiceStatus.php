<?php

namespace App\Feeds;

use App\Models\Event;
use App\Models\Snapshot;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Status of big internet services, from their official status pages:
 *   - Atlassian "Statuspage" sites (GitHub, Cloudflare, OpenAI, Discord, …): /api/v2/summary.json
 *   - AWS Health Dashboard (RSS), Google Cloud (incidents.json), Azure (RSS), Slack (API)
 *
 * Every active incident becomes an Event of kind "outage" (severity from its impact);
 * incidents that disappear are marked resolved. Snapshot "services" holds one tile per service.
 */
class ServiceStatus extends Fetcher
{
    private const IMPACT = ['none' => 0, 'maintenance' => 0, 'minor' => 1, 'major' => 2, 'critical' => 3];

    private array $services = [];

    private array $active = [];   // external ids of incidents active right now

    public function fetch(): int
    {
        $new = 0;
        $pages = $this->config['statuspage'];
        $responses = Http::pool(fn (Pool $pool) => collect($pages)->map(fn ($host, $name) => $pool->as($name)
            ->withOptions(['force_ip_resolve' => 'v4'])->withUserAgent(config('engine.user_agent'))->timeout(20)
            ->get("https://{$host}/api/v2/summary.json"))->all());

        foreach ($pages as $name => $host) {
            $res = $responses[$name] ?? null;
            if (! $res instanceof \Illuminate\Http\Client\Response || ! $res->ok()) {
                $this->services[] = ['name' => $name, 'indicator' => 'unknown', 'description' => 'status page unreachable', 'incidents' => []];
                continue;
            }
            $incidents = [];
            foreach ($res->json('incidents', []) as $i) {
                $sev = self::IMPACT[$i['impact'] ?? 'minor'] ?? 1;
                $new += $this->outage("sp:{$host}:{$i['id']}", $name, $i['name'], $sev, $i['created_at'], $i['shortlink'] ?? "https://{$host}", [
                    'status' => $i['status'] ?? null, 'impact' => $i['impact'] ?? null,
                    'components' => array_slice(array_column($i['components'] ?? [], 'name'), 0, 6),
                    'update' => mb_substr(trim($i['incident_updates'][0]['body'] ?? ''), 0, 300),
                ]);
                $incidents[] = ['title' => $i['name'], 'impact' => $i['impact'] ?? null, 'status' => $i['status'] ?? null,
                    'url' => $i['shortlink'] ?? null, 'updated' => $i['updated_at'] ?? null];
            }
            $this->services[] = ['name' => $name, 'indicator' => $res->json('status.indicator', 'none'),
                'description' => $res->json('status.description'), 'incidents' => $incidents];
        }

        foreach (['aws', 'gcp', 'azure', 'slack'] as $provider) {
            try {
                $new += $this->$provider();
            } catch (Throwable $e) {
                $this->services[] = ['name' => strtoupper($provider), 'indicator' => 'unknown', 'description' => 'status unreachable', 'incidents' => []];
            }
        }

        // incidents we knew about that are no longer listed have been resolved
        Event::where('kind', 'outage')->where('source_key', $this->key)->where('data->active', true)
            ->whereNotIn('external_id', $this->active)->get()
            ->each(fn ($e) => $e->update(['data' => ['active' => false, 'resolved_at' => now()->toIso8601String()] + $e->data]));

        usort($this->services, fn ($a, $b) => [($b['indicator'] === 'none') ? 0 : 1, $a['name']] <=> [($a['indicator'] === 'none') ? 0 : 1, $b['name']]);
        Snapshot::put($this->key, 'services', $this->services);

        return $new;
    }

    private function outage(string $id, string $provider, string $title, int $severity, string $at, ?string $url, array $data): int
    {
        $this->active[] = $id;

        return $this->upsertEvent($id, [
            'kind' => 'outage', 'title' => "{$provider}: {$title}", 'severity' => $severity,
            'occurred_at' => Carbon::parse($at), 'url' => $url,
            'data' => ['provider' => $provider, 'active' => true] + $data,
        ]) ? 1 : 0;
    }

    /** AWS Health Dashboard RSS: the latest post per event; "operating normally" means resolved. */
    private function aws(): int
    {
        $xml = $this->xml($this->get('https://status.aws.amazon.com/rss/all.rss')->body());
        $latest = [];
        foreach ($xml->channel->item as $item) {
            $guid = (string) $item->guid;
            $event = preg_replace('/_\d+$/', '', $guid);                  // "#service-region_timestamp" → "#service-region"
            $at = Carbon::parse((string) $item->pubDate);
            if ($at->lt(now()->subDay()) || (isset($latest[$event]) && $latest[$event]['at']->gte($at))) {
                continue;
            }
            $latest[$event] = ['at' => $at, 'title' => trim((string) $item->title), 'desc' => trim(strip_tags((string) $item->description))];
        }
        $new = 0;
        $incidents = [];
        foreach ($latest as $event => $l) {
            if (preg_match('/operating normally|\[RESOLVED\]/i', $l['title'])) {
                continue;
            }
            $where = str_replace('#', '', explode('#', $event)[1] ?? $event);
            $sev = preg_match('/disruption|outage/i', $l['title']) ? 2 : 1;
            $new += $this->outage('aws:'.$event, 'AWS', "{$l['title']} ({$where})", $sev, $l['at'], 'https://health.aws.amazon.com/health/status',
                ['update' => mb_substr($l['desc'], 0, 300)]);
            $incidents[] = ['title' => "{$l['title']} ({$where})", 'impact' => $sev >= 2 ? 'major' : 'minor', 'status' => null, 'url' => null, 'updated' => $l['at']->toIso8601String()];
        }
        $this->services[] = ['name' => 'AWS', 'indicator' => $incidents ? (collect($incidents)->contains('impact', 'major') ? 'major' : 'minor') : 'none',
            'description' => $incidents ? count($incidents).' active event(s)' : 'All services operating normally', 'incidents' => $incidents];

        return $new;
    }

    /** Google Cloud: incidents without an end time are ongoing. */
    private function gcp(): int
    {
        $new = 0;
        $incidents = [];
        foreach ($this->get('https://status.cloud.google.com/incidents.json')->json() as $i) {
            if (! empty($i['end'])) {
                continue;
            }
            $sev = ['high' => 2, 'medium' => 1, 'low' => 1][$i['severity'] ?? 'medium'] ?? 1;
            $title = trim($i['external_desc'] ?? 'Incident');
            $new += $this->outage('gcp:'.$i['id'], 'Google Cloud', $title, $sev, $i['begin'], 'https://status.cloud.google.com/'.($i['uri'] ?? ''),
                ['products' => array_slice(array_column($i['affected_products'] ?? [], 'title'), 0, 6)]);
            $incidents[] = ['title' => $title, 'impact' => $sev >= 2 ? 'major' : 'minor', 'status' => null, 'url' => null, 'updated' => $i['modified'] ?? null];
        }
        $this->services[] = ['name' => 'Google Cloud', 'indicator' => $incidents ? 'minor' : 'none',
            'description' => $incidents ? count($incidents).' ongoing incident(s)' : 'No ongoing incidents', 'incidents' => $incidents];

        return $new;
    }

    /** Azure status RSS lists only current issues. */
    private function azure(): int
    {
        $xml = $this->xml($this->get('https://azure.status.microsoft/en-us/status/feed/')->body());
        $new = 0;
        $incidents = [];
        foreach ($xml->channel->item ?? [] as $item) {
            $title = trim((string) $item->title);
            $new += $this->outage('azure:'.sha1((string) ($item->guid ?: $title)), 'Azure', $title, 2, (string) $item->pubDate ?: 'now',
                'https://azure.status.microsoft/en-us/status', ['update' => mb_substr(trim(strip_tags((string) $item->description)), 0, 300)]);
            $incidents[] = ['title' => $title, 'impact' => 'major', 'status' => null, 'url' => null, 'updated' => null];
        }
        $this->services[] = ['name' => 'Azure', 'indicator' => $incidents ? 'major' : 'none',
            'description' => $incidents ? count($incidents).' active issue(s)' : 'No active issues', 'incidents' => $incidents];

        return $new;
    }

    private function slack(): int
    {
        $r = $this->get('https://slack-status.com/api/v2.0.0/current')->json();
        $new = 0;
        $incidents = [];
        foreach ($r['active_incidents'] ?? [] as $i) {
            $sev = ($i['type'] ?? '') === 'outage' ? 2 : 1;
            $new += $this->outage('slack:'.$i['id'], 'Slack', $i['title'] ?? 'Incident', $sev, $i['date_created'] ?? 'now', $i['url'] ?? 'https://slack-status.com',
                ['services' => $i['services'] ?? []]);
            $incidents[] = ['title' => $i['title'] ?? 'Incident', 'impact' => $sev >= 2 ? 'major' : 'minor', 'status' => $i['status'] ?? null, 'url' => $i['url'] ?? null, 'updated' => $i['date_updated'] ?? null];
        }
        $this->services[] = ['name' => 'Slack', 'indicator' => $incidents ? ($sev >= 2 ? 'major' : 'minor') : 'none',
            'description' => $incidents ? count($incidents).' active incident(s)' : 'All good', 'incidents' => $incidents];

        return $new;
    }
}
