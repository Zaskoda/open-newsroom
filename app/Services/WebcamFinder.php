<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Finds public traffic/road cameras near a point. Each provider publishes plain
 * JPEG snapshots that browsers can load directly (no player, no API key):
 *
 *   austin    City of Austin open data           cctv.austinmobility.io/image/{id}.jpg
 *   seattle   Seattle DOT                         www.seattle.gov/trafficcams/images/…
 *   colorado  CDOT (COtrip), statewide            cocam.carsprogram.org/…
 *   arizona   ADOT (AZ511), statewide             az511.com/map/Cctv/{imageId}
 *
 * Add a provider: a method returning [[name, image, lat, lon], …] and list it in PROVIDERS.
 */
class WebcamFinder
{
    private const PROVIDERS = ['austin', 'seattle', 'colorado', 'arizona'];

    /** @return list<array{name: string, image: string, source: string, distance_km: float}> */
    public function near(float $lat, float $lon, int $count = 3, float $maxKm = 30): array
    {
        $found = [];
        foreach (self::PROVIDERS as $provider) {
            try {
                foreach ($this->$provider($lat, $lon, $maxKm) as [$name, $image, $clat, $clon]) {
                    $km = $this->km($lat, $lon, $clat, $clon);
                    if ($km <= $maxKm && ! preg_match('/tunnel/i', $name)) {   // tunnel cams are dull
                        $found[] = ['name' => trim($name), 'image' => $image, 'source' => $provider, 'distance_km' => round($km, 1)];
                    }
                }
            } catch (Throwable $e) {
                // a provider being down shouldn't stop the others, but say so in the log
                logger()->warning("webcams: {$provider} failed: ".$e->getMessage());
            }
        }
        usort($found, fn ($a, $b) => $a['distance_km'] <=> $b['distance_km']);

        return array_slice($found, 0, $count);
    }

    private function http()
    {
        return Http::withOptions(['force_ip_resolve' => 'v4'])->withUserAgent('Mozilla/5.0 (compatible; '.str_replace(' ', '', (string) config('newsroom.name')).'/0.1)')->timeout(30);
    }

    private function austin(float $lat, float $lon, float $maxKm): array
    {
        if ($this->km($lat, $lon, 30.27, -97.74) > 80) {
            return [];
        }
        $rows = $this->http()->get('https://data.austintexas.gov/resource/b4k4-adkb.json',
            ['$limit' => 5000, 'camera_status' => 'TURNED_ON'])->throw()->json();

        return array_map(fn ($c) => [$c['location_name'], $c['screenshot_address'], $c['location']['coordinates'][1], $c['location']['coordinates'][0]],
            array_filter($rows, fn ($c) => isset($c['location'], $c['screenshot_address'])));
    }

    private function seattle(float $lat, float $lon, float $maxKm): array
    {
        if ($this->km($lat, $lon, 47.61, -122.33) > 60) {
            return [];
        }
        $out = [];
        foreach ($this->http()->get('https://web.seattle.gov/Travelers/api/Map/Data', ['zoomId' => 13, 'type' => 2])->throw()->json('Features', []) as $f) {
            foreach ($f['Cameras'] as $c) {
                if (($c['Type'] ?? '') === 'sdot') {
                    $out[] = [$c['Description'], 'https://www.seattle.gov/trafficcams/images/'.$c['ImageUrl'], $f['PointCoordinate'][0], $f['PointCoordinate'][1]];
                }
            }
        }

        return $out;
    }

    private function colorado(float $lat, float $lon, float $maxKm): array
    {
        if ($lat < 36.9 || $lat > 41.1 || $lon < -109.1 || $lon > -102) {
            return [];
        }
        $out = [];
        foreach ($this->http()->get('https://cotg.carsprogram.org/cameras_v1/api/cameras')->throw()->json() as $c) {
            if (! ($c['public'] ?? false)) {
                continue;
            }
            foreach ($c['views'] ?? [] as $v) {
                $url = $v['url'] ?? '';
                // still images directly; video streams have a snapshot at a predictable URL
                if (($v['type'] ?? '') === 'STILL_IMAGE') {
                    $image = $url;
                } elseif (preg_match('#/rtplive/([A-Za-z0-9]+)/#', $url, $m)) {
                    $image = "https://cocam.carsprogram.org/Snapshots/{$m[1]}.flv.png";
                } else {
                    continue;
                }
                $out[] = [$c['name'], $image, $c['location']['latitude'], $c['location']['longitude']];
                break;
            }
        }

        return $out;
    }

    private function arizona(float $lat, float $lon, float $maxKm): array
    {
        if ($lat < 31.3 || $lat > 37.1 || $lon < -114.9 || $lon > -109) {
            return [];
        }
        // The map list has positions only; names and image ids come from each camera's tooltip,
        // so only look those up for the nearest few.
        $items = $this->http()->get('https://az511.com/map/mapIcons/Cameras')->throw()->json('item2', []);
        usort($items, fn ($a, $b) => $this->km($lat, $lon, ...$a['location']) <=> $this->km($lat, $lon, ...$b['location']));
        $out = [];
        foreach (array_slice($items, 0, 16) as $i) {
            $html = $this->http()->get("https://az511.com/tooltip/Cameras/{$i['itemId']}", ['lang' => 'en'])->body();
            preg_match('/data-lazy="(\/map\/Cctv\/\d+)"/', $html, $img);
            $text = array_values(array_filter(array_map('trim', preg_split('/\R/', strip_tags($html)))));
            if ($img) {
                $out[] = [$text[1] ?? "AZ511 camera {$i['itemId']}", 'https://az511.com'.$img[1], $i['location'][0], $i['location'][1]];
            }
        }

        return $out;
    }

    private function km(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = fn ($d) => deg2rad($d);
        $a = sin($r($lat2 - $lat1) / 2) ** 2 + cos($r($lat1)) * cos($r($lat2)) * sin($r($lon2 - $lon1) / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
