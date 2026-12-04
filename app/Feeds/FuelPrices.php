<?php

namespace App\Feeds;

use App\Models\Location;
use App\Models\Snapshot;
use App\Support\Geo;
use App\Support\Series;

/**
 * Mexico's fuel prices, station by station (CRE open data): the average regular, premium and diesel price at the
 * stations within 25 km of each Mexican place (Here and Regulars), in pesos per litre, as daily series.
 */
class FuelPrices extends Fetcher
{
    public function fetch(): int
    {
        $locs = Location::watched()->where('country', 'MX')->get();
        if ($locs->isEmpty()) {
            return 0;
        }
        $near = [];   // place_id => [location ids]
        $places = $this->xml($this->get('https://publicacionexterna.azurewebsites.net/publicaciones/places')->body());
        foreach ($places->place as $p) {
            $lat = (float) $p->location->y;
            $lon = (float) $p->location->x;
            foreach ($locs as $l) {
                if (abs($lat - $l->latitude) < 0.3 && Geo::km($lat, $lon, $l->latitude, $l->longitude) <= 25) {
                    $near[(string) $p['place_id']][] = $l->id;
                }
            }
        }
        unset($places);
        $sum = [];
        $prices = $this->xml($this->get('https://publicacionexterna.azurewebsites.net/publicaciones/prices')->body());
        foreach ($prices->place as $p) {
            foreach ($near[(string) $p['place_id']] ?? [] as $lid) {
                foreach ($p->gas_price as $g) {
                    $sum[$lid][(string) $g['type']][] = (float) $g;
                }
            }
        }
        $out = [];
        foreach ($sum as $lid => $types) {
            foreach ($types as $type => $v) {
                sort($v);
                $median = $v[intdiv(count($v), 2)];   // the median: one odd station can't move it
                Series::record($this->key, "fuel:{$type}", round($median, 2), $lid, now()->startOfDay());
                $out[$lid][$type] = ['median' => round($median, 2), 'min' => $v[0], 'max' => end($v), 'stations' => count($v)];
            }
        }
        Snapshot::put($this->key, 'by_place', $out);

        return count($out);
    }
}
