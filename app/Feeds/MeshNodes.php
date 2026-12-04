<?php

namespace App\Feeds;

use App\Models\Location;
use App\Models\Point;
use App\Support\Geo;
use App\Support\Profiles;
use App\Support\Series;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Public mesh radio nodes near the owner's places: Meshtastic (meshmap.net, 3.6 MB, hourly) and MeshCore
 * (map.meshcore.io, ~57 MB: fetched twice a day to a file and read one node at a time, so memory stays small).
 * Only nodes within each place's mesh range are kept (60 km for Here and Regulars, 25 km elsewhere). Per place,
 * the number heard in the last 24 hours is a series: many going quiet together can mean a local outage.
 */
class MeshNodes extends Fetcher
{
    public function fetch(): int
    {
        $kind = $this->config['mesh'];
        $places = Location::ordered()->get()->map(fn ($l) => [$l, Profiles::for($l)['mesh_km']])->all();
        $keep = [];
        $near = function (float $lat, float $lon) use ($places): bool {
            foreach ($places as [$l, $km]) {
                if (abs($lat - $l->latitude) < 1 && Geo::km($lat, $lon, $l->latitude, $l->longitude) <= $km) {
                    return true;
                }
            }

            return false;
        };
        $save = function (string $id, string $name, float $lat, float $lon, ?Carbon $seen, array $data) use ($kind, &$keep) {
            $keep[] = $id;
            Point::updateOrCreate(['source_key' => $this->key, 'external_id' => $id], ['kind' => "mesh_{$kind}", 'name' => $name ?: $id,
                'latitude' => $lat, 'longitude' => $lon, 'seen_at' => $seen, 'status' => $seen && $seen->gt(now()->subDay()) ? 0 : 2,
                'data' => $data + ['summary' => trim(($data['role'] ?? '').' · '.($seen ? 'heard '.$seen->diffForHumans() : 'never heard'), ' ·')]]);
        };

        if ($kind === 'meshtastic') {
            foreach ($this->get()->json() ?? [] as $id => $n) {
                if (! isset($n['latitude'], $n['longitude'])) {
                    continue;
                }
                $lat = $n['latitude'] / 1e7;
                $lon = $n['longitude'] / 1e7;
                if ($near($lat, $lon)) {
                    $save((string) $id, $n['longName'] ?? $n['shortName'] ?? '', $lat, $lon, isset($n['lastMapReport']) ? Carbon::createFromTimestamp($n['lastMapReport']) : null,
                        ['role' => ucwords(strtolower(str_replace('_', ' ', $n['role'] ?? 'client'))), 'hw' => $n['hwModel'] ?? null, 'preset' => $n['modemPreset'] ?? null]);
                }
            }
        } else {
            $file = storage_path('app/meshcore.json');
            Http::withUserAgent(config('engine.user_agent'))->timeout(300)->withOptions(['sink' => $file, 'allow_redirects' => true])->get($this->config['url'])->throw();
            foreach ($this->objects($file) as $n) {
                if (! isset($n['adv_lat'], $n['adv_lon']) || ($n['adv_lat'] == 0 && $n['adv_lon'] == 0)) {
                    continue;
                }
                if ($near((float) $n['adv_lat'], (float) $n['adv_lon'])) {
                    $save(substr($n['public_key'], 0, 16), $n['adv_name'] ?? '', (float) $n['adv_lat'], (float) $n['adv_lon'],
                        isset($n['last_advert']) ? Carbon::parse($n['last_advert']) : null,
                        ['role' => [1 => 'Companion', 2 => 'Repeater', 3 => 'Room server', 4 => 'Sensor'][$n['type'] ?? 0] ?? 'Node', 'freq' => $n['params']['freq'] ?? null]);
                }
            }
            @unlink($file);
        }
        // nodes no longer near any place, or not heard in 60 days, go
        Point::where('source_key', $this->key)->whereNotIn('external_id', $keep)->delete();
        Point::where('source_key', $this->key)->where('seen_at', '<', now()->subDays(60))->delete();
        // per place: how many were heard in the last day (the series a "going quiet" watch reads)
        foreach ($places as [$l, $km]) {
            if (in_array($l->layer, ['here', 'regular'], true)) {
                $n = Geo::points($l->latitude, $l->longitude, $km, ["mesh_{$kind}"])->filter(fn ($p) => $p->seen_at && $p->seen_at->gt(now()->subDay()))->count();
                Series::record($this->key, "mesh_active:{$kind}", $n, $l->id);
            }
        }

        return count($keep);
    }

    /** The objects of a huge top-level JSON array, one at a time, without loading the file. */
    private function objects(string $file): \Generator
    {
        $h = fopen($file, 'r');
        $buf = '';
        $depth = 0;
        $inStr = false;
        $esc = false;
        $start = null;
        while (! feof($h)) {
            $chunk = fread($h, 1 << 20);
            $base = strlen($buf);
            $buf .= $chunk;
            for ($i = $base, $n = strlen($buf); $i < $n; $i++) {
                $c = $buf[$i];
                if ($inStr) {   // inside a string: braces don't count; a backslash escapes the next character
                    if ($esc) {
                        $esc = false;
                    } elseif ($c === '\\') {
                        $esc = true;
                    } elseif ($c === '"') {
                        $inStr = false;
                    }

                    continue;
                }
                if ($c === '"') {
                    $inStr = true;
                } elseif ($c === '{') {
                    if ($depth++ === 0) {
                        $start = $i;
                    }
                } elseif ($c === '}' && --$depth === 0 && $start !== null) {
                    $o = json_decode(substr($buf, $start, $i - $start + 1), true);
                    if (is_array($o)) {
                        yield $o;
                    }
                    $start = null;
                }
            }
            // keep only an unfinished object
            if ($start !== null) {
                $buf = substr($buf, $start);
                $start = 0;
            } else {
                $buf = '';
            }
        }
        fclose($h);
    }
}
